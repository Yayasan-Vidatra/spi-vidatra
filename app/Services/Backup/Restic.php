<?php

namespace App\Services\Backup;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Menjalankan restic terhadap repositori cadangan di Shared Drive (lewat rclone) untuk cadangan:jalankan dan
 * cadangan:uji-pulihkan (NF-04, Langkah 6b). Sandi repositori dibaca restic dari berkasnya, tidak lewat argumen.
 */
class Restic
{
    public function isConfigured(): bool
    {
        return filled(config('cadangan.repository')) && filled(config('cadangan.password_file'));
    }

    /**
     * Back up the given absolute paths as one snapshot.
     *
     * @param  list<string>  $paths
     * @return array{snapshot_id: string, files: int, bytes_added: int}
     */
    public function backup(array $paths): array
    {
        $summary = collect(explode("\n", $this->run(['backup', '--json', '--tag', 'spi-vidatra', ...$paths])->output()))
            ->map(fn (string $line): mixed => json_decode(trim($line), true))
            ->first(fn (mixed $message): bool => is_array($message) && ($message['message_type'] ?? null) === 'summary');

        if ($summary === null || ! isset($summary['snapshot_id'])) {
            throw new BackupFailedException('restic backup tidak melaporkan snapshot yang dibuat.');
        }

        return [
            'snapshot_id' => $summary['snapshot_id'],
            'files' => (int) ($summary['total_files_processed'] ?? 0),
            'bytes_added' => (int) ($summary['data_added'] ?? 0),
        ];
    }

    /**
     * Apply retention P4 (Rancangan r2 6.3); prune removes the data no snapshot uses anymore.
     */
    public function forget(bool $prune): void
    {
        $keep = config('cadangan.keep');

        $this->run([
            'forget',
            '--keep-daily', (string) $keep['daily'],
            '--keep-monthly', (string) $keep['monthly'],
            '--keep-yearly', (string) $keep['yearly'],
            ...($prune ? ['--prune'] : []),
        ]);
    }

    /**
     * Remove locks left by a restic process that stopped halfway; locks of running processes stay.
     */
    public function unlock(): void
    {
        $this->run(['unlock']);
    }

    /**
     * @return array{id: string, time: string}
     */
    public function latestSnapshot(): array
    {
        $snapshots = json_decode($this->run(['snapshots', '--json'])->output(), true);
        $latest = collect(is_array($snapshots) ? $snapshots : [])->sortByDesc('time')->first();

        if (! is_array($latest) || ! isset($latest['id'], $latest['time'])) {
            throw new BackupFailedException('Repositori cadangan belum berisi snapshot.');
        }

        return ['id' => $latest['id'], 'time' => $latest['time']];
    }

    /**
     * Restore the given absolute paths of a snapshot below the target directory; see restoredPath().
     *
     * @param  list<string>  $paths
     */
    public function restore(string $snapshotId, string $target, array $paths): void
    {
        $includes = collect($paths)->flatMap(fn (string $path): array => ['--include', $path])->all();

        $this->run(['restore', $snapshotId, '--target', $target, ...$includes]);
    }

    /**
     * restic memulihkan jalur absolut di bawah folder target (di Windows huruf drive menjadi nama folder).
     */
    public static function restoredPath(string $target, string $absolutePath): string
    {
        return rtrim($target, '/\\').'/'.ltrim(str_replace([':', '\\'], ['', '/'], $absolutePath), '/');
    }

    /**
     * @param  list<string>  $arguments
     */
    private function run(array $arguments): ProcessResult
    {
        $result = Process::timeout(config('cadangan.process_timeout'))
            ->env(array_filter([
                'RESTIC_REPOSITORY' => config('cadangan.repository'),
                'RESTIC_PASSWORD_FILE' => config('cadangan.password_file'),
                'RCLONE_CONFIG' => config('cadangan.rclone_config'),
            ]))
            ->run([config('cadangan.restic_path'), ...$arguments]);

        if ($result->failed()) {
            throw new BackupFailedException(sprintf(
                'restic %s gagal (kode %s): %s',
                $arguments[0],
                $result->exitCode() ?? '-',
                Str::limit(trim($result->errorOutput()) ?: trim($result->output()), 500),
            ));
        }

        return $result;
    }
}
