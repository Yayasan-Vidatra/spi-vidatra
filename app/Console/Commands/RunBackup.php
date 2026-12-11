<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Services\AuditLogger;
use App\Services\Backup\BackupFailedException;
use App\Services\Backup\MysqlClient;
use App\Services\Backup\Restic;
use App\Services\SensitiveActionAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Cadangan harian ke Shared Drive cadangan (NF-04, Rancangan r2 6.3, Langkah 6b): dump basis data (mysqldump
 * --single-transaction) dan folder disk berkas dalam satu snapshot restic, lalu retensi P4. Kunci enkripsi berkas
 * Rahasia dan /etc/spi-vidatra tidak ikut. Hasilnya tercatat di log audit; kegagalan diperingatkan ke Dewan Pengawas
 * dan tim SPI (US-23). Dijalankan scheduler pukul 01.30 WITA.
 */
#[Signature('cadangan:jalankan')]
#[Description('Mencadangkan basis data dan berkas ke repositori restic di luar server')]
class RunBackup extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(Restic $restic, MysqlClient $mysql, AuditLogger $auditLogger, SensitiveActionAlerts $alerts): int
    {
        if (! $restic->isConfigured()) {
            return $this->notConfigured($auditLogger, $alerts);
        }

        $startedAt = microtime(true);
        $dumpDirectory = config('cadangan.work_directory').'/dump';
        $dumpPath = $dumpDirectory.'/basis-data.sql';
        $prune = CarbonImmutable::now(config('app.business_timezone'))->dayOfWeek === config('cadangan.prune_weekday');
        $report = ['repository' => config('cadangan.repository'), 'pruned' => $prune];

        try {
            File::deleteDirectory($dumpDirectory);
            File::ensureDirectoryExists($dumpDirectory, 0700);

            $mysql->dump($dumpPath);
            $report['dump_bytes'] = filesize($dumpPath);

            $restic->unlock();
            $report = [...$report, ...$restic->backup([$dumpDirectory, self::filesRoot()])];
            $restic->forget($prune);
        } catch (BackupFailedException $exception) {
            return $this->failed([...$report, 'problems' => [$exception->getMessage()]], $auditLogger, $alerts);
        } finally {
            File::deleteDirectory($dumpDirectory);
        }

        $report['duration_seconds'] = (int) round(microtime(true) - $startedAt);
        $auditLogger->record(AuditAction::BackupCompleted, null, $report);
        $this->components->info("Cadangan selesai: snapshot {$report['snapshot_id']}, {$report['files']} berkas".($prune ? ', prune dijalankan' : '').'.');

        return self::SUCCESS;
    }

    /**
     * Folder disk berkas (versi dan karantina) yang ikut dicadangkan.
     */
    public static function filesRoot(): string
    {
        return rtrim(Storage::disk(config('berkas.disk'))->path(''), '/\\');
    }

    /**
     * Di produksi dan staging cadangan wajib ada, jadi konfigurasi yang kosong diperlakukan sebagai kegagalan.
     */
    private function notConfigured(AuditLogger $auditLogger, SensitiveActionAlerts $alerts): int
    {
        $problem = 'Cadangan belum dikonfigurasi: isi BACKUP_RESTIC_REPOSITORY dan BACKUP_RESTIC_PASSWORD_FILE.';

        if (! app()->environment('production', 'staging')) {
            $this->components->warn($problem);

            return self::FAILURE;
        }

        return $this->failed(['problems' => [$problem]], $auditLogger, $alerts);
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function failed(array $report, AuditLogger $auditLogger, SensitiveActionAlerts $alerts): int
    {
        $problems = implode(' ', $report['problems']);

        $auditLogger->record(AuditAction::BackupFailed, null, $report);
        Log::error('cadangan:jalankan gagal.', $report);
        $alerts->send(AuditAction::BackupFailed, "Cadangan harian gagal: {$problems}", actorName: 'Sistem', fromServer: true);
        $this->components->error("Cadangan gagal: {$problems}");

        return self::FAILURE;
    }
}
