<?php

namespace App\Notifications;

use App\Models\DocumentRequest;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Permintaan dokumen baru untuk unit PIC (US-38), atau tambahan pada permintaan yang berjalan (US-46). Juga dikirim lewat
 * surel (US-30).
 */
class DocumentRequestReceived extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    /**
     * @param  int|null  $addedItemCount  jumlah dokumen yang ditambahkan ke ruang yang sudah ada; null untuk ruang baru
     */
    public function __construct(public DocumentRequest $documentRequest, public ?int $addedItemCount = null) {}

    /**
     * Ruang permintaan mewarisi label folder 02, sehingga bisa Rahasia.
     */
    protected function coversConfidential(): bool
    {
        return $this->documentRequest->folder->isWithinConfidential();
    }

    protected function mailSubject(): string
    {
        return $this->addedItemCount === null ? 'Permintaan dokumen baru' : 'Permintaan dokumen ditambah';
    }

    /**
     * @return array{document_request_id: int, message: string}
     */
    public function toArray(object $notifiable): array
    {
        $documentRequest = $this->documentRequest;
        $itemCount = $this->addedItemCount ?? $documentRequest->requestedItems()->count();

        return [
            'document_request_id' => $documentRequest->id,
            'message' => sprintf(
                $this->addedItemCount === null ? 'Permintaan dokumen baru dari SPI: "%s"%s, tenggat %s.' : 'SPI menambah isi permintaan "%s"%s, tenggat %s.',
                $documentRequest->batch->unitFacingName(),
                $itemCount === 0 ? '' : ", {$itemCount} dokumen",
                $documentRequest->due_date->locale('id')->translatedFormat('j F Y'),
            ),
        ];
    }
}
