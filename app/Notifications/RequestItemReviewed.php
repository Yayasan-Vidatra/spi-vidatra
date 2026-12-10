<?php

namespace App\Notifications;

use App\Enums\RequestItemStatus;
use App\Models\RequestItem;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Hasil periksa slot oleh auditor (US-17); dikirim ke PIC unit tujuan (tambahan F-10). Juga dikirim lewat surel (US-30).
 */
class RequestItemReviewed extends Notification implements ShouldQueueAfterCommit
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
        return 'Hasil pemeriksaan dokumen';
    }

    /**
     * @return array{document_request_id: int, request_item_id: int, result: string, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'document_request_id' => $this->item->document_request_id,
            'request_item_id' => $this->item->id,
            'result' => $this->item->status->value,
            'message' => $this->item->status === RequestItemStatus::Diterima
                ? sprintf('SPI menerima "%s".', $this->item->name)
                : sprintf('SPI meminta perbaikan untuk "%s". Lihat catatan auditor, lalu unggah ulang.', $this->item->name),
        ];
    }
}
