<?php

namespace App\Notifications;

use App\Models\RequestItem;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Unggahan ke slot terdeteksi virus sehingga slot kembali ke Perlu Perbaikan (US-16); dikirim ke PIC unit.
 * Juga dikirim lewat surel (US-30).
 */
class RequestItemInfected extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    public function __construct(public RequestItem $item) {}

    /**
     * Folder permintaan mewarisi label folder 02, sehingga bisa Rahasia.
     */
    protected function coversConfidential(): bool
    {
        return $this->item->documentRequest->folder->isWithinConfidential();
    }

    protected function mailSubject(): string
    {
        return 'Unggahan dikarantina';
    }

    /**
     * @return array{document_request_id: int, request_item_id: int, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'document_request_id' => $this->item->document_request_id,
            'request_item_id' => $this->item->id,
            'message' => sprintf('Berkas "%s" terdeteksi virus dan dikarantina. Unggah ulang berkas yang bersih.', $this->item->name),
        ];
    }
}
