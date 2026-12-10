<?php

namespace App\Notifications;

use App\Enums\AuditAction;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Peringatan otomatis atas aksi sensitif (US-23, Rancangan r2 6.7 dan 6.8 butir 3) ke Dewan Pengawas dan tim SPI:
 * siapa, apa, kapan, dan dari IP mana. Dikirim lewat antrean setelah aksinya tercatat di log audit, sehingga surel
 * yang gagal tidak membatalkan pencatatan. Pengirim surel: README bagian Surel (US-30).
 */
class SensitiveActionAlert extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(
        public AuditAction $action,
        public string $summary,
        public string $actorName,
        public ?string $ipAddress,
        public CarbonImmutable $occurredAt,
        public ?int $approvalRequestId = null,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * Notifikasi dalam aplikasi langsung tersimpan; hanya surelnya yang lewat antrean (US-30).
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Peringatan Folder Kerja SPI: '.$this->summary)
            ->greeting('Peringatan aksi sensitif')
            ->line("Apa: {$this->summary}")
            ->line("Siapa: {$this->actorName}")
            ->line('Kapan: '.$this->occurredAtLabel())
            ->line('IP: '.($this->ipAddress ?? 'tidak tercatat (dari server)'))
            ->line('Rincian lengkap tercatat di log audit aplikasi. Bila aksi ini tidak Anda kenali, segera hubungi Dewan Pengawas.')
            ->action('Buka di aplikasi', route('notifikasi.buka', $this->id));
    }

    /**
     * @return array{action: string, message: string, ip_address: string|null, approval_request_id?: int}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'action' => $this->action->value,
            'message' => "{$this->summary} Oleh {$this->actorName}, {$this->occurredAtLabel()}, IP ".($this->ipAddress ?? 'server').'.',
            'ip_address' => $this->ipAddress,
            ...($this->approvalRequestId === null ? [] : ['approval_request_id' => $this->approvalRequestId]),
        ];
    }

    private function occurredAtLabel(): string
    {
        return $this->occurredAt->setTimezone(config('app.business_timezone'))->format('d-m-Y H:i T');
    }
}
