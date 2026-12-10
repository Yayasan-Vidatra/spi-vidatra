<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Pengingat tiga bulanan ke Dewan Pengawas untuk meninjau log admin Google Workspace dan mencatat hasilnya di H-11
 * (US-27, Rancangan r2 6.8 butir 5). Dewan Pengawas memegang peran admin baca saja di Google Admin Console.
 */
class GoogleAdminLogReviewDue extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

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
            ->subject('Folder Kerja SPI: saatnya meninjau log admin Google')
            ->line('Tinjau log admin Google Workspace tiga bulan terakhir di Google Admin Console (Pelaporan > Log audit > Admin), terutama perubahan akun, sandi, 2FA, dan hak admin.')
            ->line('Setelah meninjau, catat hasilnya di halaman Log Audit aplikasi. Catatan itu tersimpan di log audit.')
            ->action('Buka Log Audit', route('log-audit.index'));
    }

    /**
     * @return array{audit_log_page: bool, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'audit_log_page' => true,
            'message' => 'Saatnya meninjau log admin Google Workspace tiga bulan terakhir dan mencatat hasilnya di Log Audit.',
        ];
    }
}
