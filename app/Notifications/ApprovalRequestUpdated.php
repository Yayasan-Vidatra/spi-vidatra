<?php

namespace App\Notifications;

use App\Enums\AuditAction;
use App\Models\ApprovalRequest;
use App\Models\File;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan pengajuan di H-09 (Langkah 4a): Dewan Pengawas saat ada pengajuan baru, pengaju saat pengajuannya
 * diputuskan atau batal, dan Ketua saat anggota lain memutuskan sebagai pengganti. Disimpan di basis data; perubahan
 * akun juga diperingatkan lewat SensitiveActionAlert (US-23). Juga dikirim lewat surel (US-30).
 */
class ApprovalRequestUpdated extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    public function __construct(public ApprovalRequest $approvalRequest, public AuditAction $action, public string $message) {}

    protected function mailSubject(): string
    {
        return 'Pembaruan pengajuan';
    }

    /**
     * @return array{approval_request_id: int, action: string, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'approval_request_id' => $this->approvalRequest->id,
            'action' => $this->action->value,
            'message' => $this->messageFor($notifiable),
        ];
    }

    /**
     * Pengajuan hapus berkas atau hapus permanen atas berkas Rahasia.
     */
    protected function coversConfidential(): bool
    {
        return $this->confidentialFile() !== null;
    }

    /**
     * Nama berkas Rahasia diganti "berkas Rahasia" bagi penerima yang tidak boleh melihat berkas itu.
     */
    private function messageFor(object $notifiable): string
    {
        $file = $this->confidentialFile();

        return $file === null || self::maySeeName($notifiable, $file)
            ? $this->message
            : str_replace($this->approvalRequest->summary(), $this->approvalRequest->summary(hidesFileName: true), $this->message);
    }

    private function confidentialFile(): ?File
    {
        $subject = $this->approvalRequest->subject;

        return $subject instanceof File && $subject->requiresEncryption() ? $subject : null;
    }
}
