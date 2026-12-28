<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Surel harian ke Dewan Pengawas di luar domain berisi hash ujung rantai log audit (F-20, US-25, r2 6.7). Disimpan
 * penerima di luar jangkauan admin Google Workspace, sehingga perubahan log di server tetap bisa dibuktikan.
 */
class AuditHeadHashReport extends Notification
{
    use Queueable;

    /**
     * @param  array{date: string, rows: int, file_sha256: string, head_id: int|null, head_hash: string|null, chain_valid: bool, upload: string, recipients: list<string>}  $report
     */
    public function __construct(public array $report) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $report = $this->report;

        return (new MailMessage)
            ->subject("Folder Kerja SPI: hash ujung log audit {$report['date']}")
            ->line("Hash ujung rantai: {$report['head_hash']} (baris {$report['head_id']})")
            ->line('Rantai: '.($report['chain_valid'] ? 'utuh' : 'PUTUS, periksa halaman Log Audit'))
            ->line("Log tanggal {$report['date']}: {$report['rows']} baris, SHA-256 berkas salinan {$report['file_sha256']}")
            ->line("Salinan ke Shared Drive: {$report['upload']}")
            ->line('Penerima surel ini: '.implode(', ', $report['recipients']))
            ->line('Simpan surel ini. Hash di atas dipakai untuk membuktikan log audit tidak diubah setelah tanggal ini.');
    }
}
