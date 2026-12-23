<?php

namespace App\Console\Commands;

use App\Enums\DocumentRequestStatus;
use App\Enums\RequestItemStatus;
use App\Models\DocumentRequest;
use App\Models\RequestItem;
use App\Notifications\DocumentRequestDueSoon;
use App\Notifications\DocumentRequestDueToday;
use App\Notifications\RequestItemCorrectionDue;
use App\Services\WorkingCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;

/**
 * Pengingat tenggat ke PIC unit (US-18, US-47): H-3, yaitu 3 hari kerja sebelum tenggat, dan hari-H. Untuk ruang Terbuka di
 * penugasan yang belum ditutup yang masih punya dokumen Menunggu atau Perlu Perbaikan, atau yang tidak punya dokumen
 * tertunggak di daftarnya tetapi belum ditandai selesai. Dokumen yang dibuka lagi dengan tenggat perbaikan sendiri (US-45)
 * diingatkan tersendiri. Masing-masing terkirim sekali, dijaga kolom *_reminded_at yang dikosongkan lagi saat tenggat diubah.
 * Bila jadwal sempat terlewat, H-3 dikirim menyusul selama tenggat belum tiba, kecuali tenggat dibuat atau diubah pada atau
 * setelah tanggal H-3-nya (kurang dari 3 hari kerja); hari-H tetap dikirim. Dijalankan scheduler setiap pagi.
 */
#[Signature('permintaan:kirim-pengingat')]
#[Description('Mengirim pengingat tenggat H-3 dan hari-H ke PIC unit')]
class SendDueDateReminders extends Command
{
    public function __construct(private WorkingCalendar $calendar)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $today = CarbonImmutable::now(config('app.business_timezone'))->startOfDay();
        $reminderPeriod = [$today->toDateString(), $this->calendar->addWorkingDays($today, 3)->toDateString()];
        $dueSoonCount = 0;
        $dueTodayCount = 0;

        DocumentRequest::query()
            ->where('status', DocumentRequestStatus::Terbuka)
            ->inOpenAssignment()
            ->whereBetween('due_date', $reminderPeriod)
            ->where(fn (Builder $query) => $query->whereNull('due_soon_reminded_at')->orWhereNull('due_today_reminded_at'))
            ->withCount([
                'items as pending_item_count' => fn (Builder $query) => $query
                    ->where('is_requested', true)
                    ->whereNull('correction_due_date')
                    ->whereIn('status', [RequestItemStatus::Menunggu, RequestItemStatus::PerluPerbaikan]),
                'items as unaccepted_item_count' => fn (Builder $query) => $query
                    ->withDeadline()
                    ->where('status', '!=', RequestItemStatus::Diterima),
            ])
            ->with('unit')
            ->lazyById()
            ->each(function (DocumentRequest $documentRequest) use ($today, &$dueSoonCount, &$dueTodayCount): void {
                // Semua yang tertunggak sedang menunggu SPI, atau punya tenggat perbaikannya sendiri.
                if ($documentRequest->pending_item_count === 0 && $documentRequest->unaccepted_item_count > 0) {
                    return;
                }

                $isDueToday = $this->claim($documentRequest, $documentRequest->due_date, $documentRequest->dueDateSetAt(), $today, 'due_today_reminded_at', 'due_soon_reminded_at');

                if ($isDueToday === null) {
                    return;
                }

                Notification::send($documentRequest->handlers(), $isDueToday
                    ? new DocumentRequestDueToday($documentRequest, $documentRequest->pending_item_count)
                    : new DocumentRequestDueSoon($documentRequest, $documentRequest->pending_item_count));
                $isDueToday ? $dueTodayCount++ : $dueSoonCount++;
            });

        RequestItem::query()
            ->whereIn('status', [RequestItemStatus::Menunggu, RequestItemStatus::PerluPerbaikan])
            ->whereBetween('correction_due_date', $reminderPeriod)
            ->whereHas('documentRequest', fn (Builder $query) => $query->where('status', DocumentRequestStatus::Terbuka)->inOpenAssignment())
            ->with('documentRequest.unit')
            ->lazyById()
            ->each(function (RequestItem $item) use ($today, &$dueSoonCount, &$dueTodayCount): void {
                $isDueToday = $this->claim($item, $item->correction_due_date, $item->correction_due_date_set_at, $today, 'correction_due_today_reminded_at', 'correction_due_soon_reminded_at');

                if ($isDueToday === null) {
                    return;
                }

                Notification::send($item->documentRequest->handlers([$item->unit_division_id]), new RequestItemCorrectionDue($item, $isDueToday));
                $isDueToday ? $dueTodayCount++ : $dueSoonCount++;
            });

        $this->info("{$dueSoonCount} pengingat H-3 dan {$dueTodayCount} pengingat hari-H dikirim.");

        return self::SUCCESS;
    }

    /**
     * Menandai pengingat yang jatuh hari ini sebagai terkirim: true untuk hari-H, false untuk H-3, null bila tidak ada yang
     * perlu dikirim.
     */
    private function claim(Model $model, CarbonInterface $dueDate, CarbonInterface $dueDateSetAt, CarbonImmutable $today, string $dueTodayColumn, string $dueSoonColumn): ?bool
    {
        $isDueToday = $dueDate->toDateString() === $today->toDateString();

        if (! $isDueToday) {
            $dueSoonDate = $this->calendar->subWorkingDays($dueDate, 3);
            $dueDateSetOn = CarbonImmutable::instance($dueDateSetAt)->setTimezone(config('app.business_timezone'))->startOfDay();

            // Belum H-3, atau tenggat dibuat/diubah pada atau setelah H-3-nya: notifikasi permintaan baru, ubah tenggat, atau
            // buka lagi sudah jadi pemberitahuan pertama, jadi H-3 tidak dikirim menyusul.
            if ($dueSoonDate->greaterThan($today) || $dueDateSetOn->greaterThanOrEqualTo($dueSoonDate)) {
                return null;
            }
        }

        $column = $isDueToday ? $dueTodayColumn : $dueSoonColumn;

        // Tandai lebih dulu secara atomik agar dua proses bersamaan tidak mengirim pengingat yang sama.
        return $model->newQuery()->whereKey($model->getKey())->whereNull($column)->update([$column => now()]) === 0 ? null : $isDueToday;
    }
}
