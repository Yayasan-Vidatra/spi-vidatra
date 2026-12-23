<?php

namespace App\Notifications;

use App\Models\RequestItem;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Pengingat tenggat perbaikan satu dokumen yang dibuka lagi (US-45, US-47): 3 hari kerja sebelumnya dan pada harinya. Ke
 * pemegang bidang dokumen itu dan kepala unit. Juga dikirim lewat surel (US-30).
 */
class RequestItemCorrectionDue extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    public function __construct(public RequestItem $item, public bool $isDueToday) {}

    /**
     * Ruang permintaan mewarisi label folder 02, sehingga bisa Rahasia.
     */
    protected function coversConfidential(): bool
    {
        return $this->item->documentRequest->folder->isWithinConfidential();
    }

    protected function mailSubject(): string
    {
        return $this->isDueToday ? 'Tenggat perbaikan dokumen hari ini' : 'Tenggat perbaikan dokumen 3 hari kerja lagi';
    }

    /**
     * @return array{document_request_id: int, request_item_id: int, due_date: string, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'document_request_id' => $this->item->document_request_id,
            'request_item_id' => $this->item->id,
            'due_date' => $this->item->correction_due_date->toDateString(),
            'message' => $this->isDueToday
                ? sprintf('Hari ini tenggat perbaikan "%s" dari SPI; unggah paling lambat pukul 23.59 WITA.', $this->item->name)
                : sprintf('Pengingat: tenggat perbaikan "%s" dari SPI jatuh pada %s.', $this->item->name, $this->item->correction_due_date->locale('id')->translatedFormat('l, j F Y')),
        ];
    }
}
