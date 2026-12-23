<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\AuditLog;
use App\Models\File;
use App\Models\Folder;
use App\Models\Share;
use App\Models\Unit;
use App\Models\User;
use App\Services\Watermark\PageRenderFailedException;
use App\Services\Watermark\WatermarkedPageRenderer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Process\ExecutableFinder;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithFiles;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class ReadOnlyFileControllerTest extends TestCase
{
    use AssertsAuditLog;
    use InteractsWithFiles;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private function pngContent(int $width = 300, int $height = 400): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * A report image shared with a Pengurus Yayasan, stored on the faked disk.
     *
     * @return array{User, File}
     */
    private function sharedReport(string $content = '', string $mimeType = 'image/png', bool $encrypted = false): array
    {
        $this->fakeFileDisk();
        $pengurus = $this->userWithRole(RoleSlug::PengurusYayasan);
        $file = $this->storedFile(Folder::factory()->create(), User::factory()->create(), content: $content ?: $this->pngContent(), encrypted: $encrypted);
        $file->currentVersion->forceFill(['mime_type' => $mimeType])->save();
        Share::factory()->of($file)->toUser($pengurus)->create();

        return [$pengurus, $file->fresh()];
    }

    private function requireGhostscript(): void
    {
        $path = (string) config('berkas.read_only.ghostscript_path');

        if (! is_file($path) && (new ExecutableFinder)->find($path) === null) {
            $this->markTestSkipped('Ghostscript tidak terpasang (GHOSTSCRIPT_PATH).');
        }
    }

    public function test_pengurus_opens_a_shared_report_page_by_page_without_download_links(): void
    {
        [$pengurus, $file] = $this->sharedReport();

        $response = $this->actingAsVerified($pengurus)->get(route('dibagikan.baca', $file));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Dibagikan/Baca')
            ->has('pageUrls', 1)
            ->where('downloadUrl', null)
            ->where('unavailable', null));
    }

    public function test_page_is_a_watermarked_png_and_the_first_view_per_session_is_logged(): void
    {
        [$pengurus, $file] = $this->sharedReport();
        $pageUrl = $this->actingAsVerified($pengurus)->get(route('dibagikan.baca', $file))->viewData('page')['props']['pageUrls'][0];

        $first = $this->actingAsVerified($pengurus)->get($pageUrl);
        $this->actingAsVerified($pengurus)->get($pageUrl)->assertOk();

        $first->assertOk();
        $first->assertHeader('Content-Type', 'image/png');
        $first->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->assertNotSame($this->pngContent(), $first->getContent());
        $this->assertSame([300, 400], array_slice(getimagesizefromstring($first->getContent()), 0, 2));
        $this->assertAuditLogged(AuditAction::FileReadOnlyViewed, $file, [
            'version' => 1,
            'version_id' => $file->current_version_id,
            'page' => 1,
        ], $pengurus);
    }

    public function test_page_url_is_bound_to_the_readers_session(): void
    {
        [$pengurus, $file] = $this->sharedReport();
        $otherPengurus = $this->userWithRole(RoleSlug::PengurusYayasan);
        Share::factory()->of($file)->toUser($otherPengurus)->create();
        $pageUrl = $this->actingAsVerified($pengurus)->get(route('dibagikan.baca', $file))->viewData('page')['props']['pageUrls'][0];

        $this->actingAsVerified($otherPengurus)->get($pageUrl)->assertForbidden();
        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::FileReadOnlyViewed)->count());
    }

    public function test_page_url_stops_working_when_the_share_is_revoked(): void
    {
        [$pengurus, $file] = $this->sharedReport();
        $pageUrl = $this->actingAsVerified($pengurus)->get(route('dibagikan.baca', $file))->viewData('page')['props']['pageUrls'][0];
        Share::query()->update(['status' => 'dicabut']);

        $this->actingAsVerified($pengurus)->get($pageUrl)->assertForbidden();
    }

    public function test_pengurus_and_pic_cannot_download_preview_or_open_the_file_page_directly(): void
    {
        [$pengurus, $file] = $this->sharedReport();
        $unit = Unit::factory()->create();
        $pic = User::factory()->picOf($unit)->withTwoFactor()->acceptedConfidentiality()->create();
        Share::factory()->of($file)->toUnit($unit)->create();
        $version = $file->currentVersion;

        foreach ([$pengurus, $pic] as $recipient) {
            $this->actingAsVerified($recipient)->get(route('berkas.versi.unduh', [$file, $version]))->assertForbidden();
            $this->actingAsVerified($recipient)->get(route('berkas.versi.pratinjau', [$file, $version]))->assertForbidden();
            $this->actingAsVerified($recipient)->get(route('berkas.show', $file))->assertForbidden();
            $this->actingAsVerified($recipient)->get(route('dibagikan.baca', $file))->assertOk();
        }
    }

    public function test_guest_reviewer_allowed_to_download_gets_a_download_link(): void
    {
        $this->fakeFileDisk();
        $guest = $this->userWithRole(RoleSlug::PeninjauTamu);
        $file = $this->storedFile(Folder::factory()->create(), User::factory()->create());
        Share::factory()->of($file)->toUser($guest)->create(['allow_download' => true]);
        $this->mock(WatermarkedPageRenderer::class)->shouldReceive('pageCount')->andReturn(3);

        $response = $this->actingAsVerified($guest)->get(route('dibagikan.baca', $file));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('pageUrls', 3)
            ->where('downloadUrl', route('berkas.versi.unduh', [$file, $file->current_version_id])));
        $this->actingAsVerified($guest)->get(route('berkas.versi.unduh', [$file, $file->current_version_id]))->assertRedirect();
    }

    public function test_spi_recipients_use_the_regular_file_page_instead(): void
    {
        $this->fakeFileDisk();
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $file = $this->storedFile(Folder::factory()->create(), User::factory()->create());
        Share::factory()->of($file)->toUser($auditor)->create();

        $this->actingAsVerified($auditor)->get(route('dibagikan.baca', $file))->assertForbidden();
        $this->actingAsVerified($auditor)->get(route('berkas.show', $file))->assertOk();
    }

    public function test_formats_other_than_pdf_and_images_cannot_be_read_here(): void
    {
        [$pengurus, $file] = $this->sharedReport($this->officeContent('docx'), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $this->actingAsVerified($pengurus)->get(route('dibagikan.baca', $file))->assertForbidden();
    }

    public function test_render_failure_shows_a_message_instead_of_pages(): void
    {
        [$pengurus, $file] = $this->sharedReport();
        $this->mock(WatermarkedPageRenderer::class)->shouldReceive('pageCount')->andThrow(new PageRenderFailedException('Ghostscript tidak ditemukan.'));

        $response = $this->actingAsVerified($pengurus)->get(route('dibagikan.baca', $file));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('pageUrls', [])
            ->where('unavailable', 'Laporan belum bisa ditampilkan. Coba lagi nanti atau hubungi Admin IT.'));
    }

    public function test_shared_folder_lists_its_readable_files_for_recipients_outside_the_spi_team(): void
    {
        $this->fakeFileDisk();
        $pengurus = $this->userWithRole(RoleSlug::PengurusYayasan);
        $folder = Folder::factory()->create();
        $report = $this->storedFile(Folder::factory()->childOf($folder)->create(), User::factory()->create(), fileAttributes: ['original_name' => 'LHA.pdf']);
        $this->storedFile($folder, User::factory()->create(), fileAttributes: ['original_name' => 'Rahasia.pdf', 'classification' => 'rahasia']);
        Share::factory()->of($folder)->toRole(RoleSlug::PengurusYayasan)->create();

        $response = $this->actingAsVerified($pengurus)->get(route('dibagikan.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('shares.0.files', 1)
            ->where('shares.0.files.0.name', 'LHA.pdf')
            ->where('shares.0.files.0.url', route('dibagikan.baca', $report)));
        $this->actingAsVerified($pengurus)->get(route('dibagikan.baca', $report))->assertOk();
    }

    public function test_confidential_pdf_is_rendered_from_a_temporary_copy_that_is_removed_afterwards(): void
    {
        $this->requireGhostscript();
        [$pengurus, $file] = $this->sharedReport(file_get_contents(base_path('tests/Fixtures/dua-halaman.pdf')), 'application/pdf', encrypted: true);
        $pageUrls = $this->actingAsVerified($pengurus)->get(route('dibagikan.baca', $file))->viewData('page')['props']['pageUrls'];

        $response = $this->actingAsVerified($pengurus)->get($pageUrls[1]);

        $this->assertCount(2, $pageUrls);
        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/png');
        $this->assertSame([], glob(config('berkas.read_only.temporary_directory').'/*'));
    }
}
