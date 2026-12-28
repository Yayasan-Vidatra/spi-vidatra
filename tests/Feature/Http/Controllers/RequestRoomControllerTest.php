<?php

namespace Tests\Feature\Http\Controllers;

use App\Actions\StoreFileUpload;
use App\Enums\AuditAction;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Jobs\ScanFileVersion;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\Folder;
use App\Models\RequestItem;
use App\Models\User;
use App\Services\RequestItemFiles;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\BuildsRequestBatches;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Ruang unit H-17: isi folder, unggahan, perapian, dan akses silang antarunit dan antarbidang (US-39 sampai US-43).
 */
class RequestRoomControllerTest extends TestCase
{
    use AssertsAuditLog;
    use BuildsRequestBatches;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private User $auditor;

    private DocumentRequest $room;

    private Folder $treasury;

    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeFileDisk();
        Queue::fake([ScanFileVersion::class]);
        Notification::fake();
        $this->auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->room = $this->room($this->requestBatch($this->auditor, ['SMP' => ['Bendahara', 'Sarpras']], ['Laporan kas' => 'Bendahara', 'Daftar aset' => 'Sarpras']));
        $this->treasury = $this->divisionFolder($this->room, 'Bendahara');
        $this->treasurer = $this->picOf('SMP', 'Bendahara');
    }

    private function roomUrl(string $name, mixed ...$parameters): string
    {
        return route("permintaan-dokumen.ruang.{$name}", [...$this->roomRoute($this->room), ...$parameters]);
    }

    private function item(string $name = 'Laporan kas'): RequestItem
    {
        return $this->room->items()->where('name', $name)->sole();
    }

    private function upload(User $user, Folder $folder, string ...$names): TestResponse
    {
        return $this->actingAsVerified($user)->post(route('folder.berkas.store', $folder), ['files' => array_map($this->pdfUpload(...), $names)]);
    }

    private function fileNamed(string $name): File
    {
        return File::withTrashed()->where('original_name', $name)->sole();
    }

    public function test_pic_sees_only_the_folders_and_documents_of_their_division(): void
    {
        $this->actingAsVerified($this->treasurer)->get($this->roomUrl('show'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('PermintaanDokumen/Ruang')
            ->where('isUnitView', true)
            ->has('items', 1)
            ->where('items.0.name', 'Laporan kas')
            ->where('items.0.can_upload', true)
            ->has('subfolders', 1)
            ->where('subfolders.0.name', 'Bendahara'));
        $this->actingAsVerified($this->picOf('SMP', 'Kepala Sekolah'))->get($this->roomUrl('show'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('items', 2)->has('subfolders', 2));
        $this->actingAsVerified($this->auditor)->get($this->roomUrl('show'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('isUnitView', false)->has('items', 2)->has('subfolders', 2));
    }

    public function test_only_the_spi_team_can_switch_between_the_units_of_the_request(): void
    {
        $batch = $this->requestBatch($this->auditor, ['SD' => ['Bendahara'], 'SMP' => ['Bendahara']], ['Laporan kas' => 'Bendahara']);
        [$elementary, $middle] = [$this->room($batch, 'SD'), $this->room($batch, 'SMP')];
        $url = route('permintaan-dokumen.ruang.show', [$batch, $middle]);

        $this->actingAsVerified($this->auditor)->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('rooms', 2)
            ->where('rooms.0.id', $elementary->id)
            ->where('rooms.0.unit', 'SD YPVDP')
            ->where('rooms.0.progress.not_uploaded', 1)
            ->where('rooms.0.url', route('permintaan-dokumen.ruang.show', [$batch, $elementary]))
            ->where('rooms.1.id', $middle->id)
            ->where('auth.can.createDocumentRequests', true)
            ->where('auth.can.createAssignments', false));

        $this->actingAsVerified($this->treasurer)->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rooms', [])
            ->where('auth.can.createDocumentRequests', false)
            ->where('auth.user.awaiting_review_count', 0));
    }

    public function test_folder_page_shows_its_path_contents_and_what_the_user_may_do(): void
    {
        $this->upload($this->treasurer, $this->treasury, 'Nota.pdf');
        $this->actingAsVerified($this->treasurer)->post($this->roomUrl('folder.store', $this->treasury), ['name' => 'Oktober'])->assertSessionHasNoErrors();
        $october = $this->treasury->children()->sole();

        $this->get($this->roomUrl('folder.show', $this->treasury))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('folder.can.upload', true)
            ->where('folder.can.rename', false)
            ->where('subfolders.0.name', 'Oktober')
            ->where('subfolders.0.can.rename', true)
            ->where('subfolders.0.can.archive', true)
            ->where('files.0.name', 'Nota.pdf')
            ->where('files.0.item.status', 'diunggah')
            ->where('files.0.can.tidy', true)
            ->where('files.0.can.delete', true)
            ->has('divisionFolders', 2));
        $this->get($this->roomUrl('folder.show', $october))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('breadcrumb', [['id' => $this->treasury->id, 'name' => 'Bendahara'], ['id' => $october->id, 'name' => 'Oktober']])
            ->has('files', 0));
    }

    /**
     * Setiap alamat yang memuat isi bidang Bendahara SMP.
     *
     * @return list<array{string, string}>
     */
    private function treasuryUrls(File $file): array
    {
        return [
            ['get', $this->roomUrl('folder.show', $this->treasury)],
            ['post', $this->roomUrl('folder.store', $this->treasury)],
            ['patch', $this->roomUrl('folder.update', $this->treasury)],
            ['delete', $this->roomUrl('folder.destroy', $this->treasury)],
            ['post', $this->roomUrl('dokumen.unggah', $this->item())],
            ['post', $this->roomUrl('dokumen.periksa', $this->item())],
            ['patch', $this->roomUrl('berkas.update', $file)],
            ['post', route('folder.berkas.store', $this->treasury)],
            ['get', route('berkas.show', $file)],
            ['patch', route('berkas.update', $file)],
            ['delete', route('berkas.destroy', $file)],
            ['get', route('berkas.versi.unduh', [$file, $file->currentVersion])],
            ['get', route('berkas.versi.pratinjau', [$file, $file->currentVersion])],
            ['post', route('berkas.versi.pulihkan', [$file, $file->currentVersion])],
        ];
    }

    public function test_contents_of_another_unit_or_division_are_not_found_through_any_address(): void
    {
        $file = $this->freeUpload($this->treasury, $this->treasurer, 'Nota rahasia bendahara.pdf');
        $outsiders = [
            'bidang lain' => $this->picOf('SMP', 'Sarpras'),
            'unit lain' => $this->picOf('SD', 'Kepala Sekolah'),
            'auditor lain' => $this->userWithRole(RoleSlug::AuditorSpi),
            'super admin' => $this->userWithRole(RoleSlug::SuperAdmin),
            'pengurus' => $this->userWithRole(RoleSlug::PengurusYayasan),
        ];

        foreach ($outsiders as $label => $user) {
            foreach ($this->treasuryUrls($file) as [$method, $url]) {
                $this->assertSame(404, $this->actingAsVerified($user)->{$method}($url)->status(), "{$label}: {$method} {$url}");
            }

            $this->actingAsVerified($user)->get(route('berkas.konten', [$file, $file->currentVersion, 'unduh']))->assertForbidden();
        }

        foreach (['unit lain', 'auditor lain', 'super admin', 'pengurus'] as $label) {
            $this->actingAsVerified($outsiders[$label])->get($this->roomUrl('show'))->assertNotFound();
        }

        $this->actingAsVerified($outsiders['bidang lain'])->get($this->roomUrl('show'))->assertOk()
            ->assertDontSee('Laporan kas')
            ->assertDontSee('Nota rahasia bendahara');
        $this->assertModelExists($file);
    }

    public function test_search_and_trash_follow_the_same_access(): void
    {
        $file = $this->freeUpload($this->treasury, $this->treasurer, 'Nota bendahara.pdf');
        $otherAuditor = $this->userWithRole(RoleSlug::AuditorSpi);

        $this->actingAsVerified($this->auditor)->get(route('cari.index', ['q' => 'nota']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('results.data', 1)->where('results.data.0.unit', 'SMP YPVDP'));
        $this->actingAsVerified($otherAuditor)->get(route('cari.index', ['q' => 'nota']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('results.data', 0));
        $this->actingAsVerified($this->picOf('SD'))->get(route('cari.index', ['q' => 'nota']))->assertForbidden();

        $this->actingAsVerified($this->treasurer)->delete(route('berkas.destroy', $file))->assertSessionHasNoErrors();

        $this->actingAsVerified($this->auditor)->get(route('tempat-sampah.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('files.data', 1)->where('files.data.0.can.restore', false));
        $this->actingAsVerified($otherAuditor)->get(route('tempat-sampah.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('files.data', 0));
        $this->actingAsVerified($this->treasurer)->get(route('tempat-sampah.index'))->assertForbidden();
        $this->actingAsVerified($otherAuditor)->post(route('tempat-sampah.pulihkan', $file))->assertNotFound();
        $this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))->post(route('tempat-sampah.pulihkan', $file))->assertForbidden();
        $this->assertSoftDeleted($file);
    }

    public function test_request_folders_are_never_general_folders(): void
    {
        $file = $this->freeUpload($this->treasury, $this->treasurer, 'Nota bendahara.pdf');
        $general = Folder::factory()->create(['assignment_id' => null, 'name' => 'Regulasi dan Pedoman']);
        $kepalaSpi = $this->userWithRole(RoleSlug::KepalaSpi);

        $this->actingAsVerified($kepalaSpi)->get(route('folder-umum.index'))->assertOk()
            ->assertSee('Regulasi dan Pedoman')
            ->assertDontSee($this->unit('SMP')->name.'"')
            ->assertDontSee('Nota bendahara');
        $this->actingAsVerified($kepalaSpi)->get(route('folder-umum.index', ['folder' => $this->treasury->id]))->assertDontSee('Nota bendahara');
        $this->assertTrue($general->isGeneral());
        $this->assertFalse($this->treasury->isGeneral());
        $this->assertFalse($this->room->folder->isGeneral());
        $this->assertSame(0, Folder::query()->general()->whereNotNull('document_request_id')->count());
        $this->assertFalse($this->userWithRole(RoleSlug::AuditorSpi)->can('view', $file));
    }

    public function test_uploading_several_files_at_once_records_each_as_an_unrequested_document(): void
    {
        $this->upload($this->treasurer, $this->treasury, 'Nota 1.pdf', 'Nota 2.pdf')->assertSessionHasNoErrors();

        $items = $this->room->items()->where('is_requested', false)->orderBy('name')->get();
        $this->assertSame(['Nota 1', 'Nota 2'], $items->pluck('name')->all());
        $this->assertTrue($items->every(fn (RequestItem $item): bool => $item->status === RequestItemStatus::Diunggah
            && $item->unit_division_id === $this->treasury->unit_division_id
            && $item->file->folder_id === $this->treasury->id));
        $this->assertSame(RequestItemStatus::Menunggu, $this->item()->status);
        Queue::assertPushed(ScanFileVersion::class, 2);
        $this->assertFalse($this->assertAuditLogged(AuditAction::RequestItemUploaded, $items->first(), user: $this->treasurer)->properties['requested']);
        Notification::assertNothingSentTo($this->auditor);
    }

    public function test_files_cannot_be_placed_outside_a_division_folder(): void
    {
        $this->upload($this->picOf('SMP', 'Kepala Sekolah'), $this->room->folder, 'Nota.pdf')->assertForbidden();
        $this->upload($this->userWithRole(RoleSlug::DewanPengawas), $this->treasury, 'Nota.pdf')->assertForbidden();

        $this->assertDatabaseEmpty('files');
    }

    public function test_an_accepted_document_is_locked_for_the_unit_even_for_a_file_with_the_same_name(): void
    {
        $this->actingAsVerified($this->treasurer)->post($this->roomUrl('dokumen.unggah', $this->item()), ['file' => $this->pdfUpload()])->assertSessionHasNoErrors();
        $item = $this->item();
        $file = $item->file;
        $item->forceFill(['status' => RequestItemStatus::Diterima, 'accepted_version_id' => $file->current_version_id])->save();

        $this->post($this->roomUrl('dokumen.unggah', $item), ['file' => $this->pdfUpload()])->assertForbidden();
        $this->upload($this->treasurer, $this->treasury, 'Laporan kas.pdf')->assertSessionHasErrors(['files.0' => StoreFileUpload::BlockedNameMessage]);
        $this->patch($this->roomUrl('berkas.update', $file), ['name' => 'Ganti'])->assertForbidden();
        $this->delete(route('berkas.destroy', $file))->assertForbidden();

        $this->assertSame(1, $file->versions()->count());
        $this->assertSame('Laporan kas.pdf', $file->fresh()->original_name);
        $this->assertNotSoftDeleted($file);
    }

    public function test_acceptance_committed_after_the_page_was_checked_still_blocks_the_new_version(): void
    {
        $this->upload($this->treasurer, $this->treasury, 'Nota.pdf');
        $file = $this->fileNamed('Nota.pdf');
        // Diterima lewat baris lain di antara pemeriksaan hak dan penyimpanan versi.
        RequestItem::query()->where('file_id', $file->id)->update(['status' => RequestItemStatus::Diterima]);

        $this->expectException(ValidationException::class);
        app(RequestItemFiles::class)->recordUpload($file, $file->currentVersion, $this->treasurer);
    }

    public function test_pic_deletes_their_own_upload_and_the_requested_document_waits_again(): void
    {
        $this->actingAsVerified($this->treasurer)->post($this->roomUrl('dokumen.unggah', $this->item()), ['file' => $this->pdfUpload()]);
        $file = $this->item()->file;

        $this->actingAsVerified($this->picOf('SMP', 'Bendahara'))->delete(route('berkas.destroy', $file))->assertForbidden();
        $this->actingAsVerified($this->treasurer)->delete(route('berkas.destroy', $file))->assertSessionHasNoErrors();

        $this->assertSoftDeleted($file);
        $this->assertSame(RequestItemStatus::Menunggu, $this->item()->status);
        $this->get($this->roomUrl('show'))->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.status', 'menunggu')->where('items.0.file', null));

        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi))->post(route('tempat-sampah.pulihkan', $file))
            ->assertRedirect(route('permintaan-dokumen.ruang.folder.show', [...$this->roomRoute($this->room), $this->treasury]));

        $this->assertNotSoftDeleted($file);
        $this->assertSame(RequestItemStatus::Diunggah, $this->item()->status);
        $this->assertSame($file->id, $this->item()->file_id);
    }

    public function test_restored_file_becomes_a_free_upload_when_the_document_has_another_file_by_then(): void
    {
        $upload = fn () => $this->actingAsVerified($this->treasurer)->post($this->roomUrl('dokumen.unggah', $this->item()), ['file' => $this->pdfUpload()])->assertSessionHasNoErrors();
        $upload();
        $first = $this->item()->file;
        $this->delete(route('berkas.destroy', $first))->assertSessionHasNoErrors();
        $upload();
        $second = $this->item()->file;

        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi))->post(route('tempat-sampah.pulihkan', $first))->assertSessionHasNoErrors();

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame($second->id, $this->item()->file_id);
        $restored = RequestItem::query()->where('file_id', $first->id)->sole();
        $this->assertFalse($restored->is_requested);
        $this->assertSame(RequestItemStatus::Diunggah, $restored->status);
        $this->assertNotSame($second->fresh()->original_name, $first->fresh()->original_name);
    }

    public function test_pic_tidies_folders_and_files_they_made_within_the_division(): void
    {
        $this->upload($this->treasurer, $this->treasury, 'Nota.pdf');
        $file = $this->fileNamed('Nota.pdf');
        $this->post($this->roomUrl('folder.store', $this->treasury), ['name' => 'Oktober']);
        $this->post($this->roomUrl('folder.store', $this->treasury), ['name' => 'Arsip']);
        [$october, $archive] = [$this->treasury->children()->where('name', 'Oktober')->sole(), $this->treasury->children()->where('name', 'Arsip')->sole()];

        $this->patch($this->roomUrl('berkas.update', $file), ['name' => 'Nota Oktober'])->assertSessionHasNoErrors();
        $this->patch($this->roomUrl('berkas.update', $file), ['folder_id' => $october->id])->assertSessionHasNoErrors();
        $this->patch($this->roomUrl('folder.update', $october), ['name' => 'Oktober 2026'])->assertSessionHasNoErrors();
        $this->patch($this->roomUrl('folder.update', $october), ['parent_id' => $archive->id])->assertSessionHasNoErrors();

        $this->assertSame(['Nota Oktober.pdf', $october->id], [$file->fresh()->original_name, $file->fresh()->folder_id]);
        $this->assertSame('Nota Oktober', $file->fresh()->requestItem->name);
        $this->assertSame(['Oktober 2026', $archive->id], [$october->fresh()->name, $october->fresh()->parent_id]);
        $this->assertAuditLogged(AuditAction::FileMoved, $file, user: $this->treasurer);
        $this->assertAuditLogged(AuditAction::FileRenamed, $file, user: $this->treasurer);

        $this->delete($this->roomUrl('folder.destroy', $october))->assertForbidden();
        $this->delete(route('berkas.destroy', $file))->assertSessionHasNoErrors();
        // Berkasnya masih bisa dipulihkan dari Tempat Sampah, jadi foldernya belum boleh hilang.
        $this->delete($this->roomUrl('folder.destroy', $october))->assertForbidden();
    }

    public function test_empty_folder_can_be_removed_by_its_maker_only(): void
    {
        $this->actingAsVerified($this->treasurer)->post($this->roomUrl('folder.store', $this->treasury), ['name' => 'Kosong']);
        $empty = $this->treasury->children()->sole();

        $this->actingAsVerified($this->picOf('SMP', 'Kepala Sekolah'))->delete($this->roomUrl('folder.destroy', $empty))->assertForbidden();
        $this->actingAsVerified($this->treasurer)->delete($this->roomUrl('folder.destroy', $this->treasury))->assertForbidden();
        $this->delete($this->roomUrl('folder.destroy', $empty))->assertRedirect($this->roomUrl('folder.show', $this->treasury));

        $this->assertNotNull($empty->fresh()->archived_at);
        $this->get($this->roomUrl('folder.show', $empty))->assertNotFound();
    }

    public function test_others_files_and_other_divisions_stay_untouched_while_tidying(): void
    {
        $colleague = $this->picOf('SMP', 'Bendahara');
        $this->upload($colleague, $this->treasury, 'Punya rekan.pdf');
        $this->upload($this->treasurer, $this->treasury, 'Punya saya.pdf');
        $mine = $this->fileNamed('Punya saya.pdf');
        $facilities = $this->divisionFolder($this->room, 'Sarpras');
        $this->post($this->roomUrl('folder.store', $this->treasury), ['name' => 'Bersama']);
        $shared = $this->treasury->children()->sole();
        $this->upload($colleague, $shared, 'Di folder saya.pdf');

        $this->actingAsVerified($this->treasurer);
        $this->patch($this->roomUrl('berkas.update', $this->fileNamed('Punya rekan.pdf')), ['name' => 'Ganti'])->assertForbidden();
        $this->patch($this->roomUrl('folder.update', $shared), ['name' => 'Ganti'])->assertForbidden();
        $this->patch($this->roomUrl('berkas.update', $mine), ['folder_id' => $facilities->id])
            ->assertSessionHasErrors(['folder_id' => 'Folder tujuan tidak ditemukan di bidang ini.']);
        $this->patch($this->roomUrl('berkas.update', $mine), ['name' => 'Punya rekan'])
            ->assertSessionHasErrors(['name' => 'Sudah ada berkas dengan nama ini di folder tujuan.']);
        $this->post($this->roomUrl('folder.store', $this->treasury), ['name' => 'Bersama'])
            ->assertSessionHasErrors(['name' => 'Sudah ada folder dengan nama ini di folder tujuan.']);

        $this->assertSame($this->treasury->id, $mine->fresh()->folder_id);
    }

    public function test_a_folder_cannot_be_moved_into_itself(): void
    {
        $this->actingAsVerified($this->treasurer)->post($this->roomUrl('folder.store', $this->treasury), ['name' => 'A']);
        $folder = $this->treasury->children()->sole();
        $this->post($this->roomUrl('folder.store', $folder), ['name' => 'B']);

        $this->patch($this->roomUrl('folder.update', $folder), ['parent_id' => $folder->children()->sole()->id])
            ->assertSessionHasErrors(['parent_id' => 'Folder tidak bisa dipindah ke dalam dirinya sendiri atau subfoldernya.']);
    }

    public function test_a_closed_assignment_leaves_the_room_readable_only(): void
    {
        $file = $this->freeUpload($this->treasury, $this->treasurer);
        $this->room->batch->forceFill(['assignment_id' => Assignment::factory()->closed()->create()->id])->save();

        $this->actingAsVerified($this->treasurer)->get($this->roomUrl('folder.show', $this->treasury))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('batch.is_read_only', true)
            ->where('folder.can.upload', false)
            ->where('files.0.can.delete', false));
        $this->upload($this->treasurer, $this->treasury, 'Nota.pdf')->assertForbidden();
        $this->post($this->roomUrl('dokumen.unggah', $this->item()), ['file' => $this->pdfUpload()])->assertForbidden();
        $this->post($this->roomUrl('folder.store', $this->treasury), ['name' => 'Baru'])->assertForbidden();
        $this->delete(route('berkas.destroy', $file))->assertForbidden();
        $this->get(route('berkas.versi.unduh', [$file, $file->currentVersion]))->assertRedirectContains('/konten/unduh');
    }

    public function test_room_and_folder_of_another_request_are_not_found_under_this_one(): void
    {
        $other = $this->room($this->requestBatch($this->auditor, ['SMP' => ['Bendahara']]));

        $this->actingAsVerified($this->auditor);
        $this->get(route('permintaan-dokumen.ruang.show', [$this->room->request_batch_id, $other]))->assertNotFound();
        $this->get($this->roomUrl('folder.show', $this->divisionFolder($other, 'Bendahara')))->assertNotFound();
        $this->get($this->roomUrl('folder.show', $this->room->folder))->assertNotFound();
    }
}
