<?php

namespace App\Notifications;

use App\Models\DocumentRequest;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Permintaan dokumen baru untuk unit PIC (US-15). Juga dikirim lewat surel (US-30).
 */
class DocumentRequestReceived extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    public function __construct(public DocumentRequest $documentRequest) {}

    /**
     * Folder permintaan mewarisi label folder 02, sehingga bisa Rahasia.
     */
    protected function coversConfidential(): bool
    {
        return $this->documentRequest->folder->isWithinConfidential();
    }

    protected function mailSubject(): string
    {
        return 'Permintaan dokumen baru';
    }

    /**
     * @return array{document_request_id: int, message: string}
     */
    public function toArray(object $notifiable): array
    {
        $documentRequest = $this->documentRequest;

        return [
            'document_request_id' => $documentRequest->id,
            'message' => sprintf(
                'Permintaan dokumen baru dari SPI: %d dokumen, tenggat %s.',
                $documentRequest->items()->count(),
                $documentRequest->due_date->locale('id')->translatedFormat('j F Y'),
            ),
        ];
    }
}
