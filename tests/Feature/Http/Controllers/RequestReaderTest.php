<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\Classification;
use App\Enums\FolderPurpose;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Enums\ScanStatus;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Services\Watermark\WatermarkedPageRenderer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuildsRequestBatches;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Pengurus Yayasan memantau Permintaan Dokumen (US-48, PRD r3 A-5): hanya membaca, ber-watermark, tanpa isi Rahasia.
 */
class RequestReaderTest extends TestCase
{
    use BuildsRequestBatches;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private User $auditor;

    private User $pengurus;

    private DocumentRequest $room;

    private Folder $folder;

    protected function setUp(): void
    {
        parent::setUp();

        config(['peran.pengurus_baca_permintaan' => true]);
        $this->fakeFileDisk();
        $this->auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->pengurus = $this->userWithRole(RoleSlug::PengurusYayasan);
        $this->room = $this->room($this->requestBatch($this->auditor, ['SMP' => ['Bendahara', 'Sarpras']], ['Laporan kas' => 'Bendahara']));
        $this->folder = $this->divisionFolder($this->room, 'Bendahara');
    }

    private function fileNamed(string $name, string $mimeType = 'application/pdf', ScanStatus $scanStatus = ScanStatus::Bersih): File
    {
        $file = $this->freeUpload($this->folder, $this->picOf('SMP', 'Bendahara'), $name, $scanStatus);
        $file->currentVersion->forceFill(['mime_type' => $mimeType])->save();

        return $file;
    }

    private function folderUrl(): string
    {
        return route('permintaan-dokumen.ruang.folder.show', [...$this->roomRoute($this->room), $this->folder]);
    }

    public function test_the_module_stays_closed_while_the_setting_is_off(): void
    {
        config(['peran.pengurus_baca_permintaan' => false]);
        $file = $this->fileNamed('Nota.pdf');
        $this->actingAsVerified($this->pengurus);

        $this->get(route('dasbor'))->assertInertia(fn (AssertableInertia $page) => $page->where('auth.can.viewDocumentRequests', false));
        $this->get(route('permintaan-dokumen.index'))->assertNotFound();
        $this->get(route('permintaan-dokumen.show', $this->room->request_batch_id))->assertNotFound();
        $this->get(route('permintaan-dokumen.ruang.show', $this->roomRoute($this->room)))->assertNotFound();
        $this->get($this->folderUrl())->assertNotFound();
        $this->get(route('dibagikan.baca', $file))->assertNotFound();
    }

    public function test_pengurus_follows_a_request_from_the_list_to_a_file_without_any_action(): void
    {
        $pdf = $this->fileNamed('Nota.pdf');
        $this->fileNamed('Rekap.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->fileNamed('Scan baru.pdf', scanStatus: ScanStatus::Menunggu);
        $pdf->requestItem->forceFill(['status' => RequestItemStatus::PerluPerbaikan, 'reviewer_note' => 'Kurang stempel.'])->save();
        $this->mock(WatermarkedPageRenderer::class)->shouldReceive('pageCount')->andReturn(2);
        $this->actingAsVerified($this->pengurus);

        $this->get(route('permintaan-dokumen.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can.viewDocumentRequests', true)
            ->has('batches', 1)
            ->where('can.create', false));
        $this->get(route('permintaan-dokumen.show', $this->room->request_batch_id))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('rooms', 1)
            ->where('can.conduct', false));
        $this->get($this->folderUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('isUnitView', false)
            ->where('room.can_complete', false)
            ->where('folder.can', ['upload' => false, 'createSubfolder' => false, 'rename' => false, 'move' => false, 'archive' => false])
            ->has('files', 3)
            ->where('files.0.name', 'Nota.pdf')
            ->where('files.0.url', route('dibagikan.baca', $pdf))
            ->where('files.0.item.status', 'perlu_perbaikan')
            ->where('files.0.item.reviewer_note', null)
            ->where('files.0.can', ['tidy' => false, 'delete' => false])
            // Berkas Office dan yang belum lolos pemindaian hanya nama dan statusnya.
            ->where('files.1.name', 'Rekap.xlsx')
            ->where('files.1.url', null)
            ->where('files.2.url', null));
        $this->get(route('dibagikan.baca', $pdf))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Dibagikan/Baca')
            ->has('pageUrls', 2)
            ->where('downloadUrl', null)
            ->where('back.href', $this->folderUrl()));
    }

    public function test_direct_addresses_never_download_print_upload_or_change_anything(): void
    {
        $file = $this->fileNamed('Nota.pdf');
        $office = $this->fileNamed('Rekap.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $item = $file->requestItem;
        $room = $this->roomRoute($this->room);
        $this->actingAsVerified($this->pengurus);

        $this->get(route('dibagikan.baca', $office))->assertForbidden();
        $this->get(route('berkas.show', $file))->assertForbidden();
        $this->get(route('berkas.versi.unduh', [$file, $file->currentVersion]))->assertForbidden();
        $this->get(route('berkas.versi.pratinjau', [$file, $file->currentVersion]))->assertForbidden();
        $this->post(route('folder.berkas.store', $this->folder), ['files' => [$this->pdfUpload()]])->assertForbidden();
        $this->delete(route('berkas.destroy', $file))->assertForbidden();
        $this->post(route('permintaan-dokumen.ruang.folder.store', [...$room, $this->folder]), ['name' => 'Baru'])->assertForbidden();
        $this->patch(route('permintaan-dokumen.ruang.berkas.update', [...$room, $file]), ['name' => 'Baru'])->assertForbidden();
        $this->post(route('permintaan-dokumen.ruang.dokumen.unggah', [...$room, $this->room->requestedItems()->sole()]), ['file' => $this->pdfUpload()])->assertNotFound();
        $this->post(route('permintaan-dokumen.ruang.dokumen.periksa', [...$room, $item]), ['result' => 'diterima', 'note' => 'Ya', 'version_id' => $file->current_version_id])->assertNotFound();
        $this->post(route('permintaan-dokumen.ruang.dokumen.buka-lagi', [...$room, $item]), ['reason' => 'Ya'])->assertNotFound();
        $this->post(route('permintaan-dokumen.ruang.selesai', $room))->assertForbidden();
        $this->patch(route('permintaan-dokumen.tenggat.update', $this->room->request_batch_id), ['due_date' => now()->addMonth()->toDateString(), 'reason' => 'Ya'])->assertForbidden();
        $this->get(route('permintaan-dokumen.create'))->assertForbidden();
        $this->get(route('cari.index', ['q' => 'Nota']))->assertForbidden();
        $this->get(route('tempat-sampah.index'))->assertForbidden();

        $this->assertSame('Nota.pdf', $file->fresh()->original_name);
        $this->assertSame(RequestItemStatus::Diunggah, $item->fresh()->status);
    }

    public function test_rahasia_contents_are_left_out_entirely(): void
    {
        $this->fileNamed('Nota.pdf');
        $secret = $this->fileNamed('Daftar gaji.pdf');
        $secret->forceFill(['classification' => Classification::Rahasia])->save();
        $requested = $this->room->requestedItems()->sole();
        $requested->forceFill(['file_id' => tap($this->fileNamed('Laporan kas.pdf'), function (File $file): void {
            $file->requestItem->delete();
            $file->forceFill(['classification' => Classification::Rahasia])->save();
        })->id, 'status' => RequestItemStatus::Diunggah])->save();
        $assignment = Assignment::factory()->create();
        Folder::factory()->for($assignment)->forPurpose(FolderPurpose::PermintaanDokumen)->confidential()->create();
        $confidentialRoom = $this->room($this->requestBatch($this->auditor, ['SMP' => ['Bendahara']], assignment: $assignment));
        $this->actingAsVerified($this->pengurus);

        $this->get(route('permintaan-dokumen.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('batches', 1)
            ->where('batches.0.id', $this->room->request_batch_id)
            ->where('batches.0.progress.requested', 0)
            ->where('batches.0.progress.uploaded', 1));
        $response = $this->get($this->folderUrl());
        $response->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0)->has('files', 1)->where('folder.file_count', 1));
        $response->assertDontSee('Daftar gaji')->assertDontSee('Laporan kas');
        $this->get(route('dibagikan.baca', $secret))->assertNotFound();
        $this->get(route('berkas.show', $secret))->assertNotFound();
        $this->get(route('berkas.versi.unduh', [$secret, $secret->currentVersion]))->assertNotFound();
        $this->get(route('permintaan-dokumen.show', $confidentialRoom->request_batch_id))->assertNotFound();
        $this->get(route('permintaan-dokumen.ruang.show', $this->roomRoute($confidentialRoom)))->assertNotFound();
    }
}
