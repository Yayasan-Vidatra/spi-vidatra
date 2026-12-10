<?php

namespace App\Notifications;

use App\Enums\AuditAction;
use App\Models\Share;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan berbagi (UC-09, UC-10): penerima saat share aktif, Dewan Pengawas saat ada pengajuan berbagi Rahasia,
 * dan pembagi saat pengajuannya diputuskan. Pesannya disusun pengirim karena berbeda untuk tiap pihak. Juga dikirim lewat surel (US-30).
 */
class ShareUpdated extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    public function __construct(public Share $share, public AuditAction $action, public string $message) {}

    protected function mailSubject(): string
    {
        return 'Pembaruan berbagi';
    }

    /**
     * @return array{share_id: int, action: string, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'share_id' => $this->share->id,
            'action' => $this->action->value,
            'message' => $this->messageFor($notifiable),
        ];
    }

    protected function coversConfidential(): bool
    {
        return $this->share->coversConfidential();
    }

    /**
     * Nama objek Rahasia diganti "folder Rahasia" atau "berkas Rahasia" bagi penerima yang tidak boleh melihatnya.
     */
    private function messageFor(object $notifiable): string
    {
        return ! $this->share->coversConfidential() || self::maySeeName($notifiable, $this->share->shareable)
            ? $this->message
            : str_replace($this->share->shareableName(), $this->share->shareableName(hidesName: true), $this->message);
    }
}
