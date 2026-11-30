<?php

namespace App\Notifications;

use App\Enums\AuditAction;
use App\Models\Share;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan berbagi (UC-09, UC-10): penerima saat share aktif, Dewan Pengawas saat ada pengajuan berbagi Rahasia,
 * dan pembagi saat pengajuannya diputuskan. Pesannya disusun pengirim karena berbeda untuk tiap pihak. Untuk sementara
 * hanya disimpan di basis data; surel di US-30.
 */
class ShareUpdated extends Notification
{
    use Queueable;

    public function __construct(public Share $share, public AuditAction $action, public string $message) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{share_id: int, action: string, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'share_id' => $this->share->id,
            'action' => $this->action->value,
            'message' => $this->message,
        ];
    }
}
