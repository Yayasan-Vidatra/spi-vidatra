<?php

namespace App\Rules;

use App\Services\FileTypeDetector;
use App\Services\UploadRules;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Translation\PotentiallyTranslatedString;
use ZipArchive;

/**
 * Jenis berkas harus diizinkan dan isinya harus cocok dengan ekstensinya (US-09, Rancangan 6.4). ZIP bersandi,
 * ZIP dengan terlalu banyak entri, dan ZIP yang terlalu besar setelah diekstrak ditolak (Rancangan r2 6.4, P6).
 */
class AllowedFileContent implements ValidationRule
{
    public function __construct(private FileTypeDetector $detector) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return;
        }

        $extension = strtolower(pathinfo($value->getClientOriginalName(), PATHINFO_EXTENSION));

        if (! $this->detector->isAllowedExtension($extension)) {
            $allowed = implode(', ', array_map(strtoupper(...), app(UploadRules::class)->allowedExtensions()));

            $fail("Jenis berkas :attribute tidak diizinkan. Jenis yang diizinkan: {$allowed}.");

            return;
        }

        if ($this->detector->detect($value->getRealPath(), $extension) === null) {
            $fail("Isi berkas :attribute tidak sesuai dengan jenis .{$extension}.");

            return;
        }

        if ($extension === 'zip' && ($refusal = $this->zipRefusal($value->getRealPath())) !== null) {
            $fail($refusal);
        }
    }

    /**
     * Dibaca dari direktori pusat ZIP tanpa mengekstrak. Ukuran yang dinyatakan di direktori bisa dipalsukan;
     * clamd tetap membatasi ekstraksinya sendiri (MaxScanSize, MaxFileSize).
     */
    private function zipRefusal(string $path): ?string
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return 'Isi berkas :attribute tidak sesuai dengan jenis .zip.';
        }

        try {
            $maxEntries = config('berkas.zip_max_entries');
            $maxUncompressedBytes = config('berkas.zip_max_uncompressed_mb') * 1024 * 1024;

            if ($zip->numFiles > $maxEntries) {
                return 'Berkas ZIP :attribute berisi lebih dari '.number_format($maxEntries, 0, ',', '.').' berkas. Pecah menjadi beberapa ZIP.';
            }

            $uncompressedBytes = 0;

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entry = $zip->statIndex($index);

                if ($entry === false) {
                    return 'Isi berkas :attribute tidak sesuai dengan jenis .zip.';
                }

                if ($entry['encryption_method'] !== ZipArchive::EM_NONE) {
                    return 'Berkas ZIP :attribute dilindungi sandi sehingga isinya tidak bisa dipindai antivirus. Unggah ZIP tanpa sandi.';
                }

                $uncompressedBytes += $entry['size'];
            }

            return $uncompressedBytes > $maxUncompressedBytes
                ? 'Isi berkas ZIP :attribute lebih dari '.config('berkas.zip_max_uncompressed_mb').' MB setelah diekstrak. Pecah menjadi beberapa ZIP.'
                : null;
        } finally {
            $zip->close();
        }
    }
}
