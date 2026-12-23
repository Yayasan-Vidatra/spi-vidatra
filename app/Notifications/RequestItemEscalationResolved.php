<?php

namespace App\Notifications;

use App\Enums\RequestItemStatus;
use App\Models\RequestItem;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Eskalasi slot permintaan selesai karena slotnya Diterima (F-21, UC-17 langkah 3), setara eskalasi tindak lanjut. Ke
 * Dewan Pengawas dan tim SPI penugasan. Juga dikirim lewat surel (US-30).
 */
class RequestItemEscalationResolved extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    public function __construct(public RequestItem $item) {}

    /**
     * Ruang permintaan mewarisi label folder 02, sehingga bisa Rahasia.
     */
    protected function coversConfidential(): bool
    {
        return $this->item->documentRequest->folder->isWithinConfidential();
    }

    protected function mailSubject(): string
    {
        return 'Eskalasi slot selesai';
    }

    /**
     * @return array{document_request_id: int, request_item_id: int, message: string}
     */
    public function toArray(object $notifiable): array
    {
        $documentRequest = $this->item->documentRequest;

        return [
            'document_request_id' => $documentRequest->id,
            'request_item_id' => $this->item->id,
            'message' => sprintf(
                'Eskalasi slot selesai. "%s" (permintaan "%s", %s) %s.',
                $this->item->name,
                $documentRequest->batch->name,
                $documentRequest->unit->name,
                // Unggahan bebas tidak menghalangi unitnya ditandai selesai.
                $this->item->status === RequestItemStatus::Diterima
                    ? 'diterima SPI pada '.$this->item->reviewed_at->setTimezone(config('app.business_timezone'))->locale('id')->translatedFormat('j F Y')
                    : 'ditutup karena unitnya sudah selesai',
            ),
        ];
    }
}
