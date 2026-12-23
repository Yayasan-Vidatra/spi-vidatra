<?php

namespace App\Notifications;

use App\Models\RequestItem;
use App\Models\User;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * PIC mengunggah ke slot permintaan (US-16); dikirim ke pembuat permintaan saja. Juga dikirim lewat surel (US-30).
 */
class RequestItemUploaded extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    public function __construct(public RequestItem $item, public User $uploader) {}

    /**
     * Ruang permintaan mewarisi label folder 02, sehingga bisa Rahasia.
     */
    protected function coversConfidential(): bool
    {
        return $this->item->documentRequest->folder->isWithinConfidential();
    }

    protected function mailSubject(): string
    {
        return 'Dokumen diunggah';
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
                '%s (%s) mengunggah "%s" untuk %s%s.',
                $this->uploader->name,
                $documentRequest->unit->name,
                $this->item->name,
                'permintaan "'.$documentRequest->batch->name.'"',
                $this->item->isSubmittedLate() ? ', melewati tenggat' : '',
            ),
        ];
    }
}
