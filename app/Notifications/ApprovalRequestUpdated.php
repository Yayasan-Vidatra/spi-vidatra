<?php

namespace App\Notifications;

use App\Enums\AuditAction;
use App\Models\ApprovalRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan pengajuan di H-09 (Langkah 4a): Dewan Pengawas saat ada pengajuan baru, pengaju saat pengajuannya
 * diputuskan atau batal, dan Ketua saat anggota lain memutuskan sebagai pengganti. Disimpan di basis data; perubahan
 * akun juga diperingatkan lewat SensitiveActionAlert (US-23).
 */
class ApprovalRequestUpdated extends Notification
{
    use Queueable;

    public function __construct(public ApprovalRequest $approvalRequest, public AuditAction $action, public string $message) {}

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
     * @return array{approval_request_id: int, action: string, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'approval_request_id' => $this->approvalRequest->id,
            'action' => $this->action->value,
            'message' => $this->message,
        ];
    }
}
