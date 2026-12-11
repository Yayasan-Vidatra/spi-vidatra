<?php

namespace App\Services\Backup;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * mysqldump dan mysql untuk cadangan:jalankan dan cadangan:uji-pulihkan, memakai kredensial koneksi basis data aplikasi.
 * Sandi dikirim lewat variabel lingkungan proses, tidak lewat argumen yang terlihat di daftar proses.
 */
class MysqlClient
{
    /**
     * Dump the application database consistently without locking InnoDB tables.
     */
    public function dump(string $path): void
    {
        $this->run([
            config('cadangan.mysqldump_path'),
            ...$this->connectionArguments(),
            '--single-transaction',
            '--no-tablespaces',
            '--set-gtid-purged=OFF',
            '--default-character-set=utf8mb4',
            '--result-file='.$path,
            $this->connection()['database'],
        ]);
    }

    /**
     * Empty the restore database by dropping and creating it again.
     */
    public function recreateDatabase(string $database): void
    {
        $name = $this->guardRestoreDatabase($database);

        $this->statement("DROP DATABASE IF EXISTS `{$name}`; CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    public function dropDatabase(string $database): void
    {
        $name = $this->guardRestoreDatabase($database);

        $this->statement("DROP DATABASE IF EXISTS `{$name}`");
    }

    public function import(string $database, string $dumpPath): void
    {
        $name = $this->guardRestoreDatabase($database);
        $dump = fopen($dumpPath, 'rb');

        try {
            $this->run([config('cadangan.mysql_path'), ...$this->connectionArguments(), '--default-character-set=utf8mb4', $name], $dump);
        } finally {
            fclose($dump);
        }
    }

    /**
     * Connection settings for the restore database: the application connection pointing at another database.
     *
     * @return array<string, mixed>
     */
    public function restoreConnection(string $database): array
    {
        return [...$this->connection(), 'database' => $this->guardRestoreDatabase($database)];
    }

    /**
     * Basis data uji pulihkan dikosongkan dan dihapus, jadi tidak boleh sama dengan basis data aplikasi.
     */
    private function guardRestoreDatabase(string $database): string
    {
        if (preg_match('/^\w+$/', $database) !== 1) {
            throw new BackupFailedException('Nama basis data uji pulihkan hanya boleh huruf, angka, dan garis bawah.');
        }

        if (Str::lower($database) === Str::lower((string) $this->connection()['database'])) {
            throw new BackupFailedException('Basis data uji pulihkan tidak boleh sama dengan basis data aplikasi.');
        }

        return $database;
    }

    private function statement(string $sql): void
    {
        $this->run([config('cadangan.mysql_path'), ...$this->connectionArguments(), '-e', $sql]);
    }

    /**
     * @return list<string>
     */
    private function connectionArguments(): array
    {
        $connection = $this->connection();

        return filled($connection['unix_socket'] ?? null)
            ? ['--socket='.$connection['unix_socket'], '--user='.$connection['username']]
            : ['--host='.$connection['host'], '--port='.$connection['port'], '--user='.$connection['username']];
    }

    /**
     * @return array<string, mixed>
     */
    private function connection(): array
    {
        return config('database.connections.'.config('database.default'));
    }

    /**
     * @param  list<string>  $command
     * @param  resource|null  $input
     */
    private function run(array $command, $input = null): ProcessResult
    {
        $result = Process::timeout(config('cadangan.process_timeout'))
            ->env(['MYSQL_PWD' => (string) $this->connection()['password']])
            ->input($input)
            ->run($command);

        if ($result->failed()) {
            throw new BackupFailedException(sprintf(
                '%s gagal (kode %s): %s',
                basename($command[0]),
                $result->exitCode() ?? '-',
                Str::limit(trim($result->errorOutput()), 500),
            ));
        }

        return $result;
    }
}
