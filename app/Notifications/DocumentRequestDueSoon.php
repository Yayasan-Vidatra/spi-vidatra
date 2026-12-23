<?php

namespace App\Notifications;

use App\Models\DocumentRequest;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Pengingat H-3 ke PIC unit: tenggat permintaan tinggal 3 hari kerja dan masih ada dokumen yang belum
 * diunggah atau perlu diperbaiki (US-18). Tanpa dokumen tertunggak di daftarnya (0), unitnya belum ditandai selesai (US-47). Juga dikirim lewat surel (US-30).
 */
class DocumentRequestDueSoon extends Notification implements ShouldQueueAfterCommit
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
        return 'Tenggat permintaan dokumen 3 hari kerja lagi';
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
                'Pengingat: tenggat permintaan "%s" dari SPI jatuh pada %s. %s.',
                $this->documentRequest->batch->unitFacingName(),
                $this->documentRequest->due_date->locale('id')->translatedFormat('l, j F Y'),
                $this->pendingItemCount === 0
                    ? 'Lengkapi unggahan unit Anda'
                    : "Masih ada {$this->pendingItemCount} dokumen yang belum diunggah atau perlu diperbaiki",
            ),
        ];
    }
}
