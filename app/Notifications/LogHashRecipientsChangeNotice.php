<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan ke alamat lama dan alamat baru penerima hash ujung rantai log (F-20, US-25) saat perubahan diajukan dan
 * saat berlaku, sehingga perubahan diam-diam oleh satu pihak bisa diketahui pemilik alamat lama.
 */
class LogHashRecipientsChangeNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public const string StageRequested = 'diajukan';

    public const string StageApplied = 'berlaku';

    /**
     * @param  list<string>  $previous
     * @param  list<string>  $proposed
     */
    public function __construct(public string $stage, public array $previous, public array $proposed, public string $actorName, public string $reason) {}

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
        $isRequested = $this->stage === self::StageRequested;

        return (new MailMessage)
            ->subject('Folder Kerja SPI: perubahan penerima hash log '.($isRequested ? 'diajukan' : 'berlaku'))
            ->line($isRequested
                ? "{$this->actorName} mengajukan perubahan penerima hash ujung rantai log audit. Perubahan berlaku setelah disetujui Dewan Pengawas."
                : "Perubahan penerima hash ujung rantai log audit disetujui oleh {$this->actorName} dan berlaku mulai sekarang.")
            ->line('Penerima lama: '.($this->previous === [] ? '(belum ada)' : implode(', ', $this->previous)))
            ->line('Penerima baru: '.implode(', ', $this->proposed))
            ->line("Alasan: {$this->reason}")
            ->line('Bila Anda tidak mengenali perubahan ini, segera hubungi Ketua Dewan Pengawas.');
    }
}
