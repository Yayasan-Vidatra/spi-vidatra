<?php

namespace App\Services\Watermark;

use App\Models\FileVersion;
use App\Services\FileVersionContent;
use GdImage;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Merender satu halaman berkas menjadi PNG ber-watermark untuk mode baca saja (US-21, F-14, KF-11). Halaman PDF
 * dirender Ghostscript, gambar dibaca langsung, lalu teks identitas pembaca ditumpuk dengan GD; PDF asli tidak pernah
 * dikirim ke browser.
 *
 * Isi berkas (termasuk yang didekripsi dari Rahasia) hanya ditulis ke berkas sementara di storage privat selama
 * Ghostscript berjalan dan selalu dihapus setelahnya. Tidak ada cache gambar; yang disimpan hanya jumlah halaman.
 */
class WatermarkedPageRenderer
{
    private const string PdfMimeType = 'application/pdf';

    public function __construct(private FileVersionContent $content) {}

    /**
     * Jumlah halaman PDF; gambar selalu satu halaman. Versi tidak pernah berubah isinya, jadi jumlahnya disimpan.
     *
     * @throws PageRenderFailedException
     */
    public function pageCount(FileVersion $version): int
    {
        if ($version->mime_type !== self::PdfMimeType) {
            return 1;
        }

        return Cache::remember("baca-saja.jumlah-halaman.{$version->id}", now()->addDays(30), fn (): int => $this->withTemporaryCopy(
            $version,
            function (string $path): int {
                // Ghostscript menerima garis miring di Windows; kurung di path di-escape karena path masuk string PostScript.
                $postScriptPath = str_replace(['\\', '(', ')'], ['/', '\\(', '\\)'], $path);
                $count = (int) trim($this->ghostscript([
                    '-dNODISPLAY',
                    '--permit-file-read='.str_replace('\\', '/', $path),
                    '-c',
                    "({$postScriptPath}) (r) file runpdfbegin pdfpagecount = quit",
                ]));

                if ($count < 1) {
                    throw new PageRenderFailedException('Jumlah halaman PDF tidak bisa dibaca.');
                }

                return $count;
            },
        ));
    }

    /**
     * @param  int  $page  1-based, at most pageCount()
     *
     * @throws PageRenderFailedException
     */
    public function render(FileVersion $version, int $page, string $watermark): string
    {
        $bytes = $version->mime_type === self::PdfMimeType
            ? $this->withTemporaryCopy($version, fn (string $path): string => $this->ghostscript([
                '-sDEVICE=png16m',
                '-r'.config('berkas.read_only.dpi'),
                '-dTextAlphaBits=4',
                '-dGraphicsAlphaBits=4',
                "-dFirstPage={$page}",
                "-dLastPage={$page}",
                '-sOutputFile=-',
                $path,
            ]))
            : implode('', iterator_to_array($this->content->read($version), false));

        $image = @imagecreatefromstring($bytes);
        unset($bytes);

        if (! $image instanceof GdImage) {
            throw new PageRenderFailedException("Halaman {$page} tidak bisa dibaca.");
        }

        $image = $this->limitWidth($image);
        $this->applyWatermark($image, $watermark);

        ob_start();
        imagepng($image, null, 6);

        return (string) ob_get_clean();
    }

    /**
     * @param  callable(string): mixed  $callback  receives the path of the temporary copy
     */
    private function withTemporaryCopy(FileVersion $version, callable $callback): mixed
    {
        $directory = config('berkas.read_only.temporary_directory');

        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        $path = tempnam($directory, 'halaman');

        // tempnam() jatuh ke folder sementara sistem bila folder privat tidak bisa ditulisi; isi tidak boleh ke sana.
        if ($path === false || realpath(dirname($path)) !== realpath($directory)) {
            if (is_string($path)) {
                @unlink($path);
            }

            throw new PageRenderFailedException("Folder sementara {$directory} tidak bisa ditulisi.");
        }

        $handle = null;

        try {
            chmod($path, 0600);
            $handle = fopen($path, 'wb');

            foreach ($this->content->read($version) as $chunk) {
                fwrite($handle, $chunk);
            }

            fclose($handle);
            $handle = null;

            return $callback($path);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }

            @unlink($path);
        }
    }

    /**
     * @param  list<string>  $arguments
     */
    private function ghostscript(array $arguments): string
    {
        try {
            $result = Process::timeout(config('berkas.read_only.timeout_seconds'))
                ->run([$this->ghostscriptBinary(), '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', ...$arguments]);
        } catch (ProcessTimedOutException) {
            throw new PageRenderFailedException('Ghostscript melewati batas waktu '.config('berkas.read_only.timeout_seconds').' detik.');
        }

        if ($result->failed()) {
            throw new PageRenderFailedException('Ghostscript gagal: '.Str::limit(trim($result->errorOutput() ?: $result->output()), 300));
        }

        return $result->output();
    }

    private function ghostscriptBinary(): string
    {
        $configured = (string) config('berkas.read_only.ghostscript_path');
        $binary = is_file($configured) ? $configured : (new ExecutableFinder)->find($configured);

        if ($binary === null) {
            throw new PageRenderFailedException("Ghostscript tidak ditemukan di \"{$configured}\". Pasang Ghostscript (Ubuntu: apt install ghostscript) dan atur GHOSTSCRIPT_PATH di .env.");
        }

        return $binary;
    }

    private function limitWidth(GdImage $image): GdImage
    {
        $maxWidth = config('berkas.read_only.max_image_width');

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        return imagesx($image) > $maxWidth ? imagescale($image, $maxWidth) : $image;
    }

    /**
     * Teks identitas pembaca ditumpuk miring berulang di seluruh halaman, ditambah satu baris jelas di bawah, sehingga
     * tangkapan layar bagian mana pun bisa ditelusuri sumbernya.
     */
    private function applyWatermark(GdImage $image, string $text): void
    {
        $font = config('berkas.read_only.font_path');

        if (! is_file($font)) {
            throw new PageRenderFailedException("Huruf watermark tidak ditemukan di {$font}.");
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $size = max(9, (int) round($width / 70));
        imagealphablending($image, true);

        $tileColor = imagecolorallocatealpha($image, 110, 110, 110, 95);
        $box = imagettfbbox($size, 0, $font, $text);
        $stepX = ($box[2] - $box[0]) + $size * 6;
        $stepY = $size * 9;

        for ($row = 0, $y = $size * 4; $y < $height + $stepY; $row++, $y += $stepY) {
            for ($x = -$width + ($row % 2) * (int) ($stepX / 2); $x < $width; $x += $stepX) {
                imagettftext($image, $size, 25, $x, $y, $tileColor, $font, $text);
            }
        }

        $footerColor = imagecolorallocatealpha($image, 40, 40, 40, 20);
        imagettftext($image, $size, 0, $size, $height - $size, $footerColor, $font, $text);
    }
}
