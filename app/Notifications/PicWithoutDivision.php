<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan ke Kepala SPI bahwa ada PIC Unit baru atau pindahan yang belum memegang bidang (US-35), hanya selama
 * config('peran.kepala_spi_atur_bidang') aktif. Juga dikirim lewat surel (US-30).
 */
class PicWithoutDivision extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    public function __construct(public User $pic) {}

    protected function mailSubject(): string
    {
        return 'PIC belum punya bidang';
    }

    /**
     * @return array{division_page: bool, user_id: int, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'division_page' => true,
            'user_id' => $this->pic->id,
            'message' => "{$this->pic->name} ({$this->pic->email}) menjadi PIC {$this->pic->unit?->name} dan belum punya bidang. Pilih bidangnya di halaman Bidang PIC.",
        ];
    }
}
