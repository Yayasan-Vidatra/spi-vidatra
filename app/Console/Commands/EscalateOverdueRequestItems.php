<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\DocumentRequestStatus;
use App\Enums\EscalationStatus;
use App\Enums\EscalationType;
use App\Enums\RequestItemStatus;
use App\Models\DocumentRequest;
use App\Models\Escalation;
use App\Models\RequestItem;
use App\Notifications\RequestItemsEscalated;
use App\Services\AuditLogger;
use App\Services\EscalationRecipients;
use App\Services\WorkingCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Eskalasi tenggat Piagam (F-21, KF-12, UC-17): dokumen yang belum Diterima setelah hari kerja ke-10 sesudah
 * tenggatnya berakhir diteruskan ke Dewan Pengawas, dan Kepala SPI diberi tahu. Dokumen Diunggah ikut, dengan
 * keterangan tertahan di SPI. Dokumen yang dibuka lagi memakai tenggat perbaikannya (US-45). Ruang unit yang tidak
 * punya dokumen tertunggak di daftarnya dieskalasi sebagai satu ruang selama belum ditandai selesai (US-47).
 * Permintaan dari penugasan yang sudah ditutup tidak dieskalasi. Yang eskalasinya masih Diteruskan tidak dieskalasi
 * lagi; yang sudah selesai lalu terlambat lagi mendapat eskalasi baru. Hanya berjalan di hari kerja; dijalankan
 * scheduler setiap pagi.
 */
#[Signature('permintaan:eskalasi')]
#[Description('Meneruskan permintaan dokumen yang melewati tenggat Piagam ke Dewan Pengawas')]
class EscalateOverdueRequestItems extends Command
{
    public function __construct(private WorkingCalendar $calendar, private EscalationRecipients $recipients, private AuditLogger $auditLogger)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $today = CarbonImmutable::now(config('app.business_timezone'))->startOfDay();

        if (! $this->calendar->isWorkingDay($today)) {
            $this->info('Hari ini bukan hari kerja; eskalasi tidak dijalankan.');

            return self::SUCCESS;
        }

        // Batas kasar: sepuluh hari kerja selalu lebih dari sepuluh hari kalender. Batas Piagam yang tepat dicek di forward().
        $dueBefore = $today->subDays(DocumentRequest::CharterEscalationWorkingDays)->toDateString();
        $itemCount = 0;
        $roomCount = 0;

        $this->overdueItems($dueBefore)
            ->groupBy(fn (RequestItem $item): string => "{$item->document_request_id} {$item->dueDate()->toDateString()}")
            ->each(function (Collection $items) use ($today, &$itemCount): void {
                $itemCount += $this->forward($items->first()->documentRequest, $items, $items->first()->dueDate(), $today);
            });

        $this->overdueRooms($dueBefore)->each(function (DocumentRequest $documentRequest) use ($today, &$roomCount): void {
            $roomCount += $this->forward($documentRequest, collect(), $documentRequest->lastDueDate(), $today);
        });

        $this->info("{$itemCount} slot diteruskan ke Dewan Pengawas, dan {$roomCount} unit yang belum ditandai selesai.");

        return self::SUCCESS;
    }

    /**
     * Dokumen bertenggat yang belum Diterima, belum tereskalasi, di ruang yang masih terbuka.
     *
     * @return EloquentCollection<int, RequestItem>
     */
    private function overdueItems(string $dueBefore): EloquentCollection
    {
        return RequestItem::query()
            ->withDeadline()
            ->where('status', '!=', RequestItemStatus::Diterima)
            ->dueBefore($dueBefore)
            ->whereDoesntHave('escalations', fn (Builder $escalations) => $escalations->where('status', EscalationStatus::Diteruskan))
            ->whereHas('documentRequest', fn (Builder $query) => $query->where('status', DocumentRequestStatus::Terbuka)->inOpenAssignment())
            ->with(['documentRequest.batch.assignment', 'documentRequest.unit'])
            ->orderBy('document_request_id')
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Ruang yang masih terbuka tanpa dokumen bertenggat yang tertunggak: tidak punya daftar dokumen, atau semua dokumennya
     * sudah Diterima tetapi unitnya belum ditandai selesai.
     *
     * @return EloquentCollection<int, DocumentRequest>
     */
    private function overdueRooms(string $dueBefore): EloquentCollection
    {
        return DocumentRequest::query()
            ->where('status', DocumentRequestStatus::Terbuka)
            ->inOpenAssignment()
            ->whereDate('due_date', '<', $dueBefore)
            ->whereDoesntHave('items', fn (Builder $items) => $items->withDeadline()->where('status', '!=', RequestItemStatus::Diterima))
            ->whereDoesntHave('escalations', fn (Builder $escalations) => $escalations->where('status', EscalationStatus::Diteruskan))
            ->with(['batch.assignment', 'unit', 'items'])
            ->orderBy('id')
            ->get();
    }

    /**
     * Meneruskan dokumen-dokumen itu, atau seluruh ruangnya bila tidak ada, dalam satu pemberitahuan. Mengembalikan jumlah
     * yang dieskalasi.
     *
     * @param  Collection<int, RequestItem>  $items
     */
    private function forward(DocumentRequest $documentRequest, Collection $items, CarbonInterface $dueDate, CarbonImmutable $today): int
    {
        $charterDeadline = $this->calendar->addWorkingDays($dueDate, DocumentRequest::CharterEscalationWorkingDays);

        if ($today->lessThanOrEqualTo($charterDeadline)) {
            return 0;
        }

        $users = $this->recipients->all();
        $escalated = ($items->isEmpty() ? collect([$documentRequest]) : $items)
            ->filter(fn (RequestItem|DocumentRequest $subject): bool => $this->escalate($subject, $documentRequest, $dueDate, $charterDeadline, $users->modelKeys()))
            ->values();

        if ($escalated->isEmpty()) {
            return 0;
        }

        if ($users->isEmpty()) {
            Log::warning('Eskalasi tenggat Piagam tercatat tetapi tidak ada Dewan Pengawas aktif yang menerimanya.', [
                'document_request_id' => $documentRequest->id,
                'request_item_ids' => $items->isEmpty() ? [] : $escalated->pluck('id')->all(),
            ]);
        }

        Notification::send($users, new RequestItemsEscalated($documentRequest, $items->isEmpty() ? $items : $escalated, $dueDate, $charterDeadline));

        return $escalated->count();
    }

    /**
     * Record the escalation and its audit log row; false when another run escalated the subject first, or it was finished in
     * the meantime.
     *
     * @param  list<int>  $recipientIds
     */
    private function escalate(RequestItem|DocumentRequest $subject, DocumentRequest $documentRequest, CarbonInterface $dueDate, CarbonImmutable $charterDeadline, array $recipientIds): bool
    {
        return DB::transaction(function () use ($subject, $documentRequest, $dueDate, $charterDeadline, $recipientIds): bool {
            $status = $subject->newQuery()->lockForUpdate()->findOrFail($subject->id)->status;

            if (in_array($status, [RequestItemStatus::Diterima, DocumentRequestStatus::Selesai], true)
                || $subject->escalations()->where('status', EscalationStatus::Diteruskan)->exists()) {
                return false;
            }

            $escalation = (new Escalation)->forceFill([
                'type' => EscalationType::PermintaanDokumen,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->id,
                'occurrence' => (int) $subject->escalations()->max('occurrence') + 1,
                'charter_deadline' => $charterDeadline->toDateString(),
                'escalated_at' => now(),
                'status' => EscalationStatus::Diteruskan,
            ]);
            $escalation->save();

            $this->auditLogger->record($subject instanceof RequestItem ? AuditAction::RequestItemEscalated : AuditAction::DocumentRequestEscalated, $subject, [
                'escalation_id' => $escalation->id,
                'document_request_id' => $documentRequest->id,
                'request' => $documentRequest->batch->name,
                'name' => $subject instanceof RequestItem ? $subject->name : $documentRequest->unit->name,
                'status' => $status->value,
                'hold' => $subject instanceof RequestItem ? $status->holdLabel() : $subject->holdLabel(),
                'due_date' => $dueDate->toDateString(),
                'charter_deadline' => $charterDeadline->toDateString(),
                'forwarded_to' => $recipientIds,
            ]);

            return true;
        });
    }
}
