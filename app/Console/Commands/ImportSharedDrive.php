<?php

namespace App\Console\Commands;

use App\Enums\RoleSlug;
use App\Models\User;
use App\Services\SharedDriveImport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Impor isi Shared Drive sementara saat peluncuran (Rancangan r2 9.3 butir 5, Langkah 6b). Sumbernya folder lokal hasil
 * ekspor Google Drive yang diserahkan Kepala SPI, ditambah manifest CSV hash bila ada. Laporan CSV per berkas (hash
 * sebelum dan sesudah) ditandatangani Kepala SPI dan Dewan Pengawas sebelum Shared Drive dijadikan baca saja. Jalankan
 * dengan --dry-run lebih dulu untuk laporan "sebelum"; menjalankan ulang tidak mengimpor dua kali.
 */
#[Signature('impor:shared-drive
    {folder : Folder ekspor yang langsung berisi folder tahun, Regulasi dan Pedoman, Templat, dan Arsip}
    {--pengunggah= : Surel Kepala SPI aktif yang tercatat sebagai pengunggah}
    {--manifest= : CSV jalur;sha256;md5 dari Kepala SPI (md5 = md5Checksum Drive)}
    {--laporan= : Jalur laporan CSV; bawaan storage/app/impor-shared-drive}
    {--dry-run : Hanya memetakan dan memeriksa, tanpa mengubah apa pun}')]
#[Description('Mengimpor folder ekspor Shared Drive sementara ke penugasan dan folder umum')]
class ImportSharedDrive extends Command
{
    /**
     * @var array<string, string>
     */
    private const array ReportColumns = [
        'source_path' => 'jalur_asal',
        'target' => 'tujuan',
        'status' => 'status',
        'hash_before_source' => 'sumber_hash_sebelum',
        'hash_before' => 'hash_sebelum',
        'sha256_export' => 'sha256_ekspor',
        'sha256_after' => 'sha256_sesudah',
        'scan_status' => 'status_pindai',
        'note' => 'catatan',
    ];

    /**
     * Execute the console command.
     */
    public function handle(SharedDriveImport $import): int
    {
        $email = Str::lower(trim((string) $this->option('pengunggah')));
        $uploader = User::query()->activeWithRole(RoleSlug::KepalaSpi)->where('email', $email)->first();

        if ($uploader === null) {
            $this->components->error('--pengunggah wajib diisi surel Kepala SPI yang aktif.');

            return self::FAILURE;
        }

        if (! is_dir((string) $this->argument('folder'))) {
            $this->components->error('Folder ekspor tidak ditemukan.');

            return self::FAILURE;
        }

        $manifest = $this->option('manifest') === null ? [] : $this->readManifest((string) $this->option('manifest'));

        if (is_string($manifest)) {
            $this->components->error($manifest);

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $rows = $import->run((string) $this->argument('folder'), $uploader, $manifest, $dryRun);
        $reportPath = $this->writeReport($rows, $dryRun);

        foreach (collect($rows)->countBy('status')->sortKeys() as $status => $count) {
            $this->components->twoColumnDetail($status, (string) $count);
        }

        $this->components->info(($dryRun ? 'Uji coba, tidak ada yang diubah. ' : '')."Laporan: {$reportPath}");
        $needsReview = collect($rows)->whereNotIn('status', SharedDriveImport::CompleteStatuses)->count();

        if ($needsReview > 0) {
            $this->components->warn("{$needsReview} berkas perlu ditinjau; lihat kolom status dan catatan di laporan.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return array<string, array{sha256: string|null, md5: string|null}>|string hashes by relative path, or the refusal
     */
    private function readManifest(string $path): array|string
    {
        if (! is_file($path)) {
            return 'Manifest tidak ditemukan.';
        }

        $lines = preg_split('/\R/', preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path)));
        $header = array_map(fn (string $column): string => Str::lower(trim($column)), str_getcsv((string) array_shift($lines), ';', '"', ''));

        if ($header !== ['jalur', 'sha256', 'md5']) {
            return 'Kolom manifest harus jalur;sha256;md5.';
        }

        $manifest = [];

        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }

            [$relativePath, $sha256, $md5] = array_map(trim(...), array_pad(str_getcsv($line, ';', '"', ''), 3, ''));
            $lineNumber = $index + 2;
            $relativePath = trim(str_replace('\\', '/', $relativePath), '/');
            $sha256 = Str::lower($sha256);
            $md5 = Str::lower($md5);

            $refusal = match (true) {
                $relativePath === '' => 'jalur kosong',
                $sha256 === '' && $md5 === '' => 'sha256 dan md5 kosong; isi minimal satu',
                $sha256 !== '' && preg_match('/^[0-9a-f]{64}$/', $sha256) !== 1 => 'sha256 bukan 64 karakter heksadesimal',
                $md5 !== '' && preg_match('/^[0-9a-f]{32}$/', $md5) !== 1 => 'md5 bukan 32 karakter heksadesimal',
                isset($manifest[$relativePath]) => 'jalur ganda',
                default => null,
            };

            if ($refusal !== null) {
                return "Manifest baris {$lineNumber}: {$refusal}.";
            }

            $manifest[$relativePath] = ['sha256' => $sha256 === '' ? null : $sha256, 'md5' => $md5 === '' ? null : $md5];
        }

        return $manifest;
    }

    /**
     * CSV dengan BOM UTF-8 dan pemisah ";" agar terbuka benar di Excel, seperti ekspor H-11. Nama berkas bisa rahasia, jadi
     * laporan hanya terbaca pengguna aplikasi.
     *
     * @param  list<array<string, string>>  $rows
     */
    private function writeReport(array $rows, bool $dryRun): string
    {
        $path = $this->option('laporan') ?? storage_path('app/impor-shared-drive/laporan-'.now(config('app.business_timezone'))->format('Ymd-His').($dryRun ? '-uji' : '').'.csv');
        File::ensureDirectoryExists(dirname($path), 0700);

        $handle = fopen($path, 'wb');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_values(self::ReportColumns), ';', '"', '');

        foreach ($rows as $row) {
            // Nama berkas dari Drive bisa diawali "=" dan terbaca sebagai rumus di Excel, seperti ekspor H-11.
            fputcsv($handle, array_map(fn (string $key): string => preg_match('/^[=+\-@\t\r]/', $row[$key]) === 1 ? "'".$row[$key] : $row[$key], array_keys(self::ReportColumns)), ';', '"', '');
        }

        fclose($handle);
        chmod($path, 0600);

        return $path;
    }
}
