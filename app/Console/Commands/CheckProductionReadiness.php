<?php

namespace App\Console\Commands;

use App\Models\LogHashRecipient;
use App\Services\BackupStatus;
use App\Services\HeadHashRecipients;
use App\Services\Scanning\ClamAvScanner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Pemeriksaan kesiapan server sebelum UAT dan peluncuran (Langkah 6a). Hanya menyebut nama variabel dan nilai yang
 * tidak rahasia; isi kunci, sandi, dan alamat surel tidak pernah dicetak. Kode keluar 1 bila ada yang gagal.
 */
#[Signature('sistem:cek-produksi')]
#[Description('Memeriksa konfigurasi server untuk staging atau produksi (lolos/gagal)')]
class CheckProductionReadiness extends Command
{
    public const string SchedulerHeartbeatKey = 'sistem:detak-scheduler';

    public const string QueueHeartbeatKey = 'sistem:detak-antrean';

    /**
     * Detak scheduler dan antrean dikirim setiap menit; lebih tua dari ini berarti cron atau worker tidak berjalan.
     */
    private const int HeartbeatMaxAgeSeconds = 180;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $checks = [
            'APP_ENV production atau staging' => fn (): array => [app()->environment('production', 'staging'), 'sekarang: '.app()->environment()],
            'APP_DEBUG=false' => fn (): array => [! config('app.debug'), ''],
            'APP_URL memakai https' => fn (): array => [str_starts_with((string) config('app.url'), 'https://'), ''],
            'SESSION_SECURE_COOKIE=true' => fn (): array => [(bool) config('session.secure'), ''],
            'Kunci enkripsi berkas ada dan izinnya ketat' => fn (): array => $this->checkKeyFile(),
            'BERKAS_SCANNER=clamav dan clamd terjangkau' => fn (): array => $this->checkClamAv(),
            'GHOSTSCRIPT_PATH valid' => fn (): array => $this->checkGhostscript(),
            'MAIL_MAILER bukan log/array' => fn (): array => [! in_array(config('mail.default'), ['log', 'array'], true), 'sekarang: '.config('mail.default')],
            'QUEUE_CONNECTION bukan sync' => fn (): array => [config('queue.default') !== 'sync', 'sekarang: '.config('queue.default')],
            'Scheduler berjalan (detak < 3 menit)' => fn (): array => $this->checkHeartbeat(self::SchedulerHeartbeatKey, 'pasang cron schedule:run'),
            'Queue worker berjalan (detak < 3 menit)' => fn (): array => $this->checkHeartbeat(self::QueueHeartbeatKey, 'jalankan queue:work lewat Supervisor'),
            'Penerima hash ujung log ada' => fn (): array => $this->checkHeadHashRecipients(),
            'Cadangan terakhir berhasil (< '.config('cadangan.max_age_hours').' jam)' => fn (): array => $this->checkLastBackup(),
        ];

        $failedCount = 0;

        foreach ($checks as $label => $check) {
            try {
                [$passed, $note] = $check();
            } catch (Throwable $exception) {
                [$passed, $note] = [false, class_basename($exception)];
            }

            $status = match ($passed) {
                true => '<fg=green;options=bold>LOLOS</>',
                false => '<fg=red;options=bold>GAGAL</>',
                null => '<fg=yellow;options=bold>DILEWATI</>',
            };
            $this->components->twoColumnDetail($label.($note === '' ? '' : " <fg=gray>({$note})</>"), $status);
            $failedCount += $passed === false ? 1 : 0;
        }

        if ($failedCount > 0) {
            $this->components->error("{$failedCount} pemeriksaan gagal.");

            return self::FAILURE;
        }

        $this->components->info('Semua pemeriksaan lolos.');

        return self::SUCCESS;
    }

    /**
     * Berkas kunci tidak boleh terbaca grup atau pengguna lain (0400/0600). Izin POSIX tidak berlaku di Windows.
     *
     * @return array{bool|null, string}
     */
    private function checkKeyFile(): array
    {
        $path = (string) config('berkas.encryption.key_path');

        if (! is_file($path)) {
            return [false, 'berkas tidak ditemukan; buat dengan berkas:buat-kunci'];
        }

        if (PHP_OS_FAMILY === 'Windows') {
            return [null, 'izin POSIX tidak diperiksa di Windows'];
        }

        $mode = fileperms($path) & 0777;

        return [($mode & 0077) === 0, sprintf('mode %04o', $mode)];
    }

    /**
     * @return array{bool, string}
     */
    private function checkClamAv(): array
    {
        if (config('berkas.scanner') !== 'clamav') {
            return [false, 'sekarang: '.config('berkas.scanner')];
        }

        $scanner = new ClamAvScanner((string) config('berkas.clamav.socket'), 5);

        return [! $scanner->scan(['sistem:cek-produksi'])->isInfected, ''];
    }

    /**
     * @return array{bool, string}
     */
    private function checkGhostscript(): array
    {
        $process = new Process([(string) config('berkas.read_only.ghostscript_path'), '--version']);
        $process->setTimeout(10)->run();

        return [$process->isSuccessful(), $process->isSuccessful() ? 'versi '.trim($process->getOutput()) : 'tidak bisa dijalankan'];
    }

    /**
     * @return array{bool, string}
     */
    private function checkHeadHashRecipients(): array
    {
        $exists = LogHashRecipient::query()->exists() || HeadHashRecipients::parse((string) config('audit.initial_head_hash_recipients')) !== [];

        return [$exists, $exists ? '' : 'isi LOG_HASH_RECIPIENTS atau ajukan lewat H-09'];
    }

    /**
     * @return array{bool, string}
     */
    private function checkLastBackup(): array
    {
        $lastSuccessAt = app(BackupStatus::class)->lastSuccessAt();

        if ($lastSuccessAt === null) {
            return [false, 'belum pernah berhasil; jalankan cadangan:jalankan'];
        }

        $hours = (int) $lastSuccessAt->diffInHours(now(), true);

        return [$lastSuccessAt->greaterThan(now()->subHours(config('cadangan.max_age_hours'))), "{$hours} jam lalu"];
    }

    /**
     * @return array{bool, string}
     */
    private function checkHeartbeat(string $key, string $hint): array
    {
        $timestamp = Cache::get($key);

        if ($timestamp === null) {
            return [false, "belum pernah tercatat; {$hint}"];
        }

        $age = now()->timestamp - (int) $timestamp;

        return [$age < self::HeartbeatMaxAgeSeconds, "{$age} detik lalu"];
    }
}
