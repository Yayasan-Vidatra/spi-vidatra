<?php

namespace App\Notifications;

use App\Models\DocumentRequest;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Eskalasi satu unit selesai karena unitnya ditandai selesai (F-21, US-47), untuk permintaan tanpa daftar dokumen. Ke Dewan
 * Pengawas dan tim SPI. Juga dikirim lewat surel (US-30).
 */
class DocumentRequestEscalationResolved extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    public function __construct(public DocumentRequest $documentRequest) {}

    /**
     * Ruang permintaan mewarisi label folder 02, sehingga bisa Rahasia.
     */
    protected function coversConfidential(): bool
    {
        return $this->documentRequest->folder->isWithinConfidential();
    }

    protected function mailSubject(): string
    {
        return 'Eskalasi permintaan selesai';
    }

    /**
     * @return array{document_request_id: int, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'document_request_id' => $this->documentRequest->id,
            'message' => sprintf(
                'Eskalasi permintaan selesai. %s sudah selesai untuk permintaan "%s".',
                $this->documentRequest->unit->name,
                $this->documentRequest->batch->name,
            ),
        ];
    }
}
