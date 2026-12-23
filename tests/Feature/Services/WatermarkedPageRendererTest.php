<?php

namespace Tests\Feature\Services;

use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Services\Watermark\PageRenderFailedException;
use App\Services\Watermark\WatermarkedPageRenderer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\Concerns\InteractsWithFiles;
use Tests\TestCase;

class WatermarkedPageRendererTest extends TestCase
{
    use InteractsWithFiles;
    use LazilyRefreshDatabase;

    private function storedPdf(): File
    {
        $this->fakeFileDisk();

        return $this->storedFile(Folder::factory()->create(), User::factory()->create(), content: self::PdfContent, encrypted: true);
    }

    private function temporaryCopies(): array
    {
        return glob(config('berkas.read_only.temporary_directory').'/*') ?: [];
    }

    public function test_missing_ghostscript_fails_with_a_clear_message(): void
    {
        config(['berkas.read_only.ghostscript_path' => 'C:/tidak-ada/gs-palsu.exe']);
        $file = $this->storedPdf();

        try {
            app(WatermarkedPageRenderer::class)->render($file->currentVersion, 1, 'Pembaca');
            $this->fail('Render tanpa Ghostscript seharusnya gagal.');
        } catch (PageRenderFailedException $exception) {
            $this->assertStringContainsString('Ghostscript tidak ditemukan di "C:/tidak-ada/gs-palsu.exe"', $exception->getMessage());
            $this->assertStringContainsString('GHOSTSCRIPT_PATH', $exception->getMessage());
        }

        $this->assertSame([], $this->temporaryCopies());
    }

    public function test_ghostscript_runs_safely_on_the_requested_page_only_and_the_decrypted_copy_is_removed_even_on_failure(): void
    {
        config(['berkas.read_only.ghostscript_path' => base_path('artisan')]);
        Process::fake(['*' => Process::result(errorOutput: 'Error: /syntaxerror', exitCode: 1)]);
        $file = $this->storedPdf();

        try {
            app(WatermarkedPageRenderer::class)->render($file->currentVersion, 3, 'Pembaca');
            $this->fail('Render seharusnya gagal.');
        } catch (PageRenderFailedException $exception) {
            $this->assertSame('Ghostscript gagal: Error: /syntaxerror', $exception->getMessage());
        }

        Process::assertRan(function (PendingProcess $process): bool {
            $arguments = $process->command;

            return $process->timeout === 20
                && array_slice($arguments, 1, 4) === ['-q', '-dSAFER', '-dBATCH', '-dNOPAUSE']
                && in_array('-r110', $arguments, true)
                && in_array('-dFirstPage=3', $arguments, true)
                && in_array('-dLastPage=3', $arguments, true)
                && str_starts_with(end($arguments), config('berkas.read_only.temporary_directory'));
        });
        $this->assertSame([], $this->temporaryCopies());
    }

    public function test_images_are_watermarked_without_ghostscript(): void
    {
        Process::fake();
        $this->fakeFileDisk();
        $image = imagecreatetruecolor(400, 300);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        ob_start();
        imagepng($image);
        $file = $this->storedFile(Folder::factory()->create(), User::factory()->create(), content: (string) ob_get_clean());
        $file->currentVersion->forceFill(['mime_type' => 'image/png'])->save();

        $png = app(WatermarkedPageRenderer::class)->render($file->currentVersion, 1, 'Pengurus · pengurus@vidatra.sch.id · 01-12-2026 08:00 WITA');

        $watermarked = imagecreatefromstring($png);
        $nonWhitePixels = 0;
        for ($x = 0; $x < 400; $x += 4) {
            for ($y = 0; $y < 300; $y += 4) {
                $nonWhitePixels += imagecolorat($watermarked, $x, $y) !== 0xFFFFFF ? 1 : 0;
            }
        }
        $this->assertGreaterThan(50, $nonWhitePixels);
        $this->assertSame(1, app(WatermarkedPageRenderer::class)->pageCount($file->currentVersion));
        Process::assertNothingRan();
    }
}
