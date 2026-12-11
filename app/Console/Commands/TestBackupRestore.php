<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\AuditLog;
use App\Models\FileVersion;
use App\Models\User;
use App\Notifications\RestoreTestCompleted;
use App\Services\AuditChainVerifier;
use App\Services\AuditLogger;
use App\Services\Backup\BackupFailedException;
use App\Services\Backup\MysqlClient;
use App\Services\Backup\Restic;
use App\Services\Encryption\FileCipher;
use App\Services\SensitiveActionAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Uji pulihkan cadangan (NF-04, Rancangan r2 6.3, Langkah 6b): snapshot terakhir dipulihkan ke basis data uji dan folder
 * sementara, rantai log audit salinan diverifikasi dan ujungnya dicocokkan dengan baris yang sama di basis data aplikasi,
 * hash SHA-256 contoh versi berkas dicocokkan (isi Rahasia didekripsi dengan kunci di server), lalu salinan sementara
 * dihapus. Hasilnya tercatat di log audit dan dikirim ke Dewan Pengawas dan Super Admin untuk ditinjau; kegagalan juga
 * diperingatkan (US-23). Dijalankan scheduler tiap 3 bulan dan bisa dijalankan manual.
 */
#[Signature('cadangan:uji-pulihkan')]
#[Description('Memulihkan cadangan terakhir ke salinan sementara dan memeriksa isinya')]
class TestBackupRestore extends Command
{
    private const string RestoreConnection = 'uji_pulih';

    /**
     * Execute the console command.
     */
    public function handle(
        Restic $restic,
        MysqlClient $mysql,
        AuditChainVerifier $verifier,
        FileCipher $cipher,
        AuditLogger $auditLogger,
        SensitiveActionAlerts $alerts,
    ): int {
        $startedAt = microtime(true);
        $database = (string) config('cadangan.restore_database');
        $target = config('cadangan.work_directory').'/pulih-'.uniqid();
        $dumpDirectory = config('cadangan.work_directory').'/dump';
        $report = ['database' => $database];
        $problems = [];
        $databaseCreated = false;

        try {
            if (! $restic->isConfigured()) {
                throw new BackupFailedException('Cadangan belum dikonfigurasi: isi BACKUP_RESTIC_REPOSITORY dan BACKUP_RESTIC_PASSWORD_FILE.');
            }

            $restoreConnection = $mysql->restoreConnection($database);
            File::ensureDirectoryExists($target, 0700);
            $snapshot = $restic->latestSnapshot();
            $report += ['snapshot_id' => $snapshot['id'], 'snapshot_time' => $snapshot['time']];
            $restic->restore($snapshot['id'], $target, [$dumpDirectory, RunBackup::filesRoot()]);

            $dumpPath = Restic::restoredPath($target, $dumpDirectory).'/basis-data.sql';

            if (! is_file($dumpPath)) {
                throw new BackupFailedException('Snapshot tidak berisi dump basis data.');
            }

            $databaseCreated = true;
            $mysql->recreateDatabase($database);
            $mysql->import($database, $dumpPath);
            config(['database.connections.'.self::RestoreConnection => $restoreConnection]);

            $problems = [
                ...$this->checkAuditChain($verifier, $report),
                ...$this->checkSampleFiles($cipher, Restic::restoredPath($target, RunBackup::filesRoot()), $report),
            ];
        } catch (Throwable $exception) {
            $problems[] = $exception instanceof BackupFailedException ? $exception->getMessage() : 'Uji pulihkan berhenti: '.class_basename($exception).'.';
            report($exception);
        } finally {
            $problems = [...$problems, ...$this->cleanUp($mysql, $databaseCreated ? $database : null, $target)];
        }

        $report['duration_seconds'] = (int) round(microtime(true) - $startedAt);

        return $problems === []
            ? $this->passed($report, $auditLogger)
            : $this->failed([...$report, 'problems' => $problems], $auditLogger, $alerts);
    }

    /**
     * Rantai salinan harus utuh, dan ujungnya harus baris yang sama (id dan hash) di log audit aplikasi.
     *
     * @param  array<string, mixed>  $report
     * @return list<string>
     */
    private function checkAuditChain(AuditChainVerifier $verifier, array &$report): array
    {
        $chain = $verifier->verify(self::RestoreConnection);
        $liveHash = $chain['head_id'] === null ? null : AuditLog::query()->whereKey($chain['head_id'])->value('hash');
        $report += ['checked_rows' => $chain['checked_rows'], 'chain_valid' => $chain['is_valid'], 'head_id' => $chain['head_id'], 'head_matches' => $liveHash !== null && $liveHash === $chain['head_hash']];

        return array_values(array_filter([
            $chain['is_valid'] ? null : "Rantai log audit di salinan putus di baris {$chain['broken_at_id']}.",
            $report['head_matches'] ? null : 'Ujung rantai log audit di salinan tidak cocok dengan basis data aplikasi.',
        ]));
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<string>
     */
    private function checkSampleFiles(FileCipher $cipher, string $filesDirectory, array &$report): array
    {
        $versions = FileVersion::on(self::RestoreConnection)
            ->inRandomOrder()
            ->limit(config('cadangan.restore_sample_size'))
            ->get(['id', 'storage_path', 'is_encrypted', 'sha256']);

        $mismatched = $versions
            ->reject(fn (FileVersion $version): bool => $this->restoredHash($cipher, $filesDirectory.'/'.$version->storage_path, $version->is_encrypted) === $version->sha256)
            ->pluck('id')
            ->all();

        $report += ['sampled_files' => $versions->count(), 'mismatched_version_ids' => $mismatched];

        return $mismatched === [] ? [] : [count($mismatched).' dari '.$versions->count().' contoh versi berkas tidak cocok dengan hash-nya (ID '.implode(', ', $mismatched).').'];
    }

    /**
     * SHA-256 isi asli berkas hasil pemulihan; null bila tidak ada atau tidak bisa dibaca.
     */
    private function restoredHash(FileCipher $cipher, string $path, bool $isEncrypted): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        $stream = fopen($path, 'rb');
        $context = hash_init('sha256');

        try {
            if ($isEncrypted) {
                foreach ($cipher->decrypt($stream) as $chunk) {
                    hash_update($context, $chunk);
                }
            } else {
                hash_update_stream($context, $stream);
            }
        } catch (Throwable) {
            return null;
        } finally {
            fclose($stream);
        }

        return hash_final($context);
    }

    /**
     * @return list<string>
     */
    private function cleanUp(MysqlClient $mysql, ?string $database, string $target): array
    {
        DB::purge(self::RestoreConnection);
        File::deleteDirectory($target);

        if ($database === null) {
            return [];
        }

        try {
            $mysql->dropDatabase($database);
        } catch (BackupFailedException $exception) {
            return ['Basis data uji tidak bisa dihapus: '.$exception->getMessage()];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function passed(array $report, AuditLogger $auditLogger): int
    {
        $summary = "Uji pulihkan cadangan berhasil: snapshot {$report['snapshot_id']}, rantai log utuh ({$report['checked_rows']} baris) dan {$report['sampled_files']} contoh berkas cocok.";

        $auditLogger->record(AuditAction::RestoreTestPassed, null, $report);
        $this->notifyReviewers(true, $summary);
        $this->components->info($summary);

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function failed(array $report, AuditLogger $auditLogger, SensitiveActionAlerts $alerts): int
    {
        $summary = 'Uji pulihkan cadangan gagal: '.implode(' ', $report['problems']);

        $auditLogger->record(AuditAction::RestoreTestFailed, null, $report);
        Log::error('cadangan:uji-pulihkan gagal.', $report);
        $alerts->send(AuditAction::RestoreTestFailed, $summary, actorName: 'Sistem', fromServer: true);
        $this->notifyReviewers(false, $summary);
        $this->components->error($summary);

        return self::FAILURE;
    }

    private function notifyReviewers(bool $passed, string $summary): void
    {
        $reviewers = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('slug', [RoleSlug::DewanPengawas, RoleSlug::SuperAdmin]))
            ->get();

        Notification::send($reviewers, new RestoreTestCompleted($passed, $summary));
    }
}
