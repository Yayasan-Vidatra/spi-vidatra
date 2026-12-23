<?php

namespace App\Notifications;

use App\Models\DocumentRequest;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Pengingat hari-H ke PIC unit: tenggat permintaan hari ini dan masih ada slot yang belum diunggah atau perlu
 * diperbaiki (US-18). Juga dikirim lewat surel (US-30).
 */
class DocumentRequestDueToday extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    public function __construct(public DocumentRequest $documentRequest, public int $pendingItemCount) {}

    /**
     * Ruang permintaan mewarisi label folder 02, sehingga bisa Rahasia.
     */
    protected function coversConfidential(): bool
    {
        return $this->documentRequest->folder->isWithinConfidential();
    }

    protected function mailSubject(): string
    {
        return 'Tenggat permintaan dokumen hari ini';
    }

    /**
     * @return array{document_request_id: int, due_date: string, pending_item_count: int, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'document_request_id' => $this->documentRequest->id,
            'due_date' => $this->documentRequest->due_date->toDateString(),
            'pending_item_count' => $this->pendingItemCount,
            'message' => sprintf(
                'Hari ini tenggat permintaan "%s" dari SPI. %s; unggah paling lambat pukul 23.59 WITA.',
                $this->documentRequest->batch->unitFacingName(),
                $this->pendingItemCount === 0
                    ? 'Lengkapi unggahan unit Anda'
                    : "Masih ada {$this->pendingItemCount} dokumen yang belum diunggah atau perlu diperbaiki",
            ),
        ];
    }
}
