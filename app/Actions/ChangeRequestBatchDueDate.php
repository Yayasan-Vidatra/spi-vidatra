<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\DocumentRequestStatus;
use App\Models\DocumentRequest;
use App\Models\RequestBatch;
use App\Models\RequestItem;
use App\Models\User;
use App\Notifications\DocumentRequestDueDateChanged;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Mengubah tenggat permintaan untuk semua unitnya (US-18). Penanda pengingat H-3 dan hari-H dikosongkan agar pengingat
 * untuk tenggat baru bisa terkirim, dan waktu perubahan dicatat untuk aturan H-3. Tenggat perbaikan (US-45) yang tidak lebih
 * lambat dari tenggat baru tidak berlaku lagi. Eskalasi yang sudah terkirim tidak disentuh. Perubahan dan alasannya dicatat di log; unit yang belum selesai diberi tahu setelah commit.
 */
class ChangeRequestBatchDueDate
{
    public const string NotChangeableMessage = 'Tenggat permintaan ini tidak bisa diubah lagi. Muat ulang halaman.';

    public function __construct(private AuditLogger $auditLogger) {}

    public function handle(User $user, RequestBatch $batch, string $dueDate, string $reason): RequestBatch
    {
        [$batch, $previousDueDate] = DB::transaction(function () use ($user, $batch, $dueDate, $reason): array {
            $locked = RequestBatch::query()->lockForUpdate()->findOrFail($batch->id);

            if (Gate::forUser($user)->denies('conduct', $locked)) {
                throw ValidationException::withMessages(['due_date' => self::NotChangeableMessage]);
            }

            $previousDueDate = $locked->due_date->toDateString();
            $locked->forceFill(['due_date' => $dueDate])->save();
            $locked->documentRequests()->update([
                'due_date' => $dueDate,
                'due_date_changed_at' => now(),
                'due_soon_reminded_at' => null,
                'due_today_reminded_at' => null,
            ]);
            RequestItem::query()
                ->whereIn('document_request_id', $locked->documentRequests()->select('id'))
                ->whereDate('correction_due_date', '<=', $dueDate)
                ->update(['correction_due_date' => null]);

            $this->auditLogger->record(AuditAction::DocumentRequestDueDateChanged, $locked, [
                'request' => $locked->name,
                'previous_due_date' => $previousDueDate,
                'due_date' => $dueDate,
                'reason' => $reason,
            ], $user);

            return [$locked, $previousDueDate];
        });

        $batch->documentRequests()->where('status', DocumentRequestStatus::Terbuka)->get()
            ->each(fn (DocumentRequest $documentRequest) => Notification::send(
                $documentRequest->handlers(),
                new DocumentRequestDueDateChanged($documentRequest, $previousDueDate, $reason),
            ));

        return $batch;
    }
}
