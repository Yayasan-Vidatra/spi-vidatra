<?php

namespace App\Notifications;

use App\Models\DocumentRequest;
use App\Notifications\Concerns\MailsInAppMessage;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Tenggat permintaan diubah SPI (US-18); dikirim ke PIC unit tujuan beserta alasannya. Juga dikirim lewat surel (US-30).
 */
class DocumentRequestDueDateChanged extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    public function __construct(public DocumentRequest $documentRequest, public string $previousDueDate, public string $reason) {}

    /**
     * Ruang permintaan mewarisi label folder 02, sehingga bisa Rahasia.
     */
    protected function coversConfidential(): bool
    {
        return $this->documentRequest->folder->isWithinConfidential();
    }

    protected function mailSubject(): string
    {
        return 'Tenggat permintaan dokumen diubah';
    }

    /**
     * @return array{document_request_id: int, previous_due_date: string, due_date: string, reason: string, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'document_request_id' => $this->documentRequest->id,
            'previous_due_date' => $this->previousDueDate,
            'due_date' => $this->documentRequest->due_date->toDateString(),
            'reason' => $this->reason,
            'message' => sprintf(
                'SPI mengubah tenggat permintaan "%s" dari %s menjadi %s. Alasan: %s',
                $this->documentRequest->batch->unitFacingName(),
                CarbonImmutable::parse($this->previousDueDate)->locale('id')->translatedFormat('j F Y'),
                $this->documentRequest->due_date->locale('id')->translatedFormat('j F Y'),
                $this->reason,
            ),
        ];
    }
}
