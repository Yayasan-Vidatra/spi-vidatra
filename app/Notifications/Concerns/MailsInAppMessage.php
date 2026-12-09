<?php

namespace App\Notifications\Concerns;

use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Services\ShareAccess;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Salinan surel notifikasi dalam aplikasi (US-30): notifikasi basis data langsung tersimpan (koneksi sync), surel lewat
 * antrean setelah transaksi selesai, sehingga surel yang gagal tidak menggagalkan aksinya; percobaan terakhir yang gagal
 * masuk failed_jobs dan log aplikasi. Tautan surel lewat notifikasi.buka, yang memeriksa hak pengguna saat diklik. Untuk
 * objek Rahasia surel hanya berisi kalimat umum dan tautan, tanpa nama berkas, judul, penugasan, atau alasan.
 *
 * Kelas pemakai mengimplementasikan ShouldQueueAfterCommit dan memakai Queueable, lalu mendefinisikan mailSubject() dan, bila
 * objeknya bisa Rahasia, coversConfidential().
 */
trait MailsInAppMessage
{
    public const string ConfidentialMailSubject = 'Pembaruan dokumen Rahasia di Folder Kerja SPI';

    public const string ConfidentialMailLine = 'Ada pembaruan pada dokumen Rahasia di Folder Kerja SPI.';

    public int $tries = 3;

    /**
     * Objek yang dirujuk sudah dihapus sebelum surel terkirim: surelnya dibuang, bukan dicoba ulang.
     */
    public bool $deleteWhenMissingModels = true;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 600];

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
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    /**
     * Percobaan terakhir yang gagal: job masuk failed_jobs, dan jejaknya dicatat di log aplikasi.
     */
    public function failed(Throwable $exception): void
    {
        Log::error('Notifikasi gagal terkirim.', [
            'notification' => static::class,
            'notification_id' => $this->id,
            'error' => $exception->getMessage(),
        ]);
    }

    /**
     * Pokok surel untuk objek yang tidak Rahasia, tanpa awalan nama aplikasi.
     */
    abstract protected function mailSubject(): string;

    /**
     * Objeknya berlabel Rahasia atau berada di folder Rahasia.
     */
    protected function coversConfidential(): bool
    {
        return false;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->coversConfidential()
            ? (new MailMessage)->subject(self::ConfidentialMailSubject)->line(self::ConfidentialMailLine)
            : (new MailMessage)->subject('Folder Kerja SPI: '.$this->mailSubject())->line($this->toArray($notifiable)['message']);

        return $mail->action('Buka di aplikasi', route('notifikasi.buka', $this->id));
    }

    /**
     * Penerima boleh melihat nama objek Rahasia menurut aturan lihat berkas dan folder yang ada, termasuk lewat share
     * (penerima di luar tim SPI membaca berkas yang dibagikan di H-10); berkas di Tempat Sampah dinilai seperti sebelum
     * dihapus.
     */
    protected static function maySeeName(object $notifiable, Folder|File|null $object): bool
    {
        if (! $notifiable instanceof User || $object === null) {
            return false;
        }

        return Gate::forUser($notifiable)->allows('view', $object)
            || ($object instanceof File && File::withTrashed()->visibleTo($notifiable)->whereKey($object->id)->exists())
            || ($object instanceof File && app(ShareAccess::class)->sharesCoveringFile($notifiable, $object)->isNotEmpty());
    }
}
