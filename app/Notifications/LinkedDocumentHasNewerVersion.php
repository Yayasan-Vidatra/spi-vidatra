<?php

namespace App\Notifications;

use App\Models\FileLink;
use App\Models\RequestItem;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Dokumen yang ditautkan sebagai bukti punya versi Diterima yang lebih baru (US-52). Tautannya tidak berubah sendiri.
 */
class LinkedDocumentHasNewerVersion extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    /**
     * @param  FileLink  $link  tautan pertama di penugasan itu
     * @param  int  $linkCount  jumlah tautan di penugasan itu yang masih memakai versi lama
     */
    public function __construct(public FileLink $link, public RequestItem $item, public int $linkCount) {}

    protected function coversConfidential(): bool
    {
        return $this->link->file->requiresEncryption();
    }

    protected function mailSubject(): string
    {
        return 'Versi baru untuk dokumen yang ditautkan';
    }

    /**
     * @return array{assignment_id: int, folder_id: int, request_item_id: int, message: string}
     */
    public function toArray(object $notifiable): array
    {
        $folder = $this->link->folder;

        return [
            'assignment_id' => $folder->assignment_id,
            'folder_id' => $folder->id,
            'request_item_id' => $this->item->id,
            'message' => sprintf(
                'Versi baru "%s" (%s) sudah Diterima. Tautannya di %s, %s%s, tetap memakai versi lama sampai Anda memperbaruinya.',
                $this->item->name,
                $this->item->documentRequest->unit->name,
                $folder->assignment->code,
                $folder->name,
                $this->linkCount > 1 ? ' dan '.($this->linkCount - 1).' folder lain' : '',
            ),
        ];
    }
}
