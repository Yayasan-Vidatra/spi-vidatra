<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Hasil uji pulihkan cadangan (tiap 3 bulan atau manual) ke Dewan Pengawas dan Super Admin untuk ditinjau (NF-04,
 * Rancangan r2 6.3, Langkah 6b). Rinciannya di log audit.
 */
class RestoreTestCompleted extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public bool $passed, public string $summary) {}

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
            ->subject($this->passed ? 'Folder Kerja SPI: uji pulihkan cadangan berhasil' : 'Folder Kerja SPI: uji pulihkan cadangan GAGAL')
            ->line($this->summary)
            ->line('Tinjau hasilnya di beranda dan di Log Audit (aksi Cadangan).')
            ->action('Buka Log Audit', route('log-audit.index'));
    }

    /**
     * @return array{audit_log_page: bool, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'audit_log_page' => true,
            'message' => $this->summary,
        ];
    }
}
