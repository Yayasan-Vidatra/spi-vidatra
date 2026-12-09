<?php

namespace App\Notifications;

use App\Enums\AuditAction;
use App\Models\Assignment;
use App\Models\User;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan antara pengawas dan pemilik ruang kerja SPI (Rancangan r2 Bagian 4): Dewan Pengawas diberi tahu
 * saat Kepala SPI membuat atau menutup penugasan (UC-03, UC-13), dan Kepala SPI diberi tahu saat Dewan Pengawas
 * membuka kembali penugasan beserta alasannya. Juga dikirim lewat surel (US-30).
 */
class AssignmentStatusChanged extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    public function __construct(public Assignment $assignment, public AuditAction $action, public User $actor, public ?string $reason = null) {}

    protected function mailSubject(): string
    {
        return 'Pembaruan penugasan';
    }

    /**
     * @return array{assignment_id: int, action: string, reason: string|null, message: string}
     */
    public function toArray(object $notifiable): array
    {
        $code = $this->assignment->code;
        $actor = $this->actor->name;

        return [
            'assignment_id' => $this->assignment->id,
            'action' => $this->action->value,
            'reason' => $this->reason,
            'message' => match ($this->action) {
                AuditAction::AssignmentCreated => "{$actor} membuat penugasan {$code}.",
                AuditAction::AssignmentClosed => "{$actor} menutup penugasan {$code}. Semua foldernya kini baca saja.",
                AuditAction::AssignmentReopened => "{$actor} membuka kembali penugasan {$code}. Alasan: {$this->reason}",
            },
        ];
    }
}
