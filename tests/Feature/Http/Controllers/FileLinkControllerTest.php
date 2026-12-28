<?php

namespace Tests\Feature\Http\Controllers;

use App\Actions\LinkDocuments;
use App\Actions\UpdateFileLink;
use App\Enums\AssignmentStatus;
use App\Enums\AuditAction;
use App\Enums\Classification;
use App\Enums\FolderPurpose;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Enums\ScanStatus;
use App\Enums\SharePermission;
use App\Jobs\ScanFileVersion;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\File;
use App\Models\FileLink;
use App\Models\FileVersion;
use App\Models\Folder;
use App\Models\RequestItem;
use App\Models\Share;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\BuildsRequestBatches;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class FileLinkControllerTest extends TestCase
{
    use AssertsAuditLog;
    use BuildsRequestBatches;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private User $auditor;

    private User $head;

    private Assignment $assignment;

    private Folder $workingPapers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeFileDisk();
        Queue::fake([ScanFileVersion::class]);
        config(['peran.auditor_lihat_semua_permintaan' => false]);
        $this->auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->head = $this->userWithRole(RoleSlug::KepalaSpi);
        $this->assignment = Assignment::factory()->withAuditor($this->auditor)->create();
        $this->workingPapers = Folder::factory()->for($this->assignment)->create(['name' => '03 Kertas Kerja']);
    }

    /**
     * Dokumen unit yang sudah Diterima, di permintaan yang terkait penugasan itu atau tanpa penugasan.
     */
    private function acceptedDocument(string $name = 'Laporan kas', string $unitCode = 'SMP', ?Assignment $assignment = null, bool $isRelated = true): RequestItem
    {
        $batch = $this->requestBatch($this->head, [$unitCode => ['Bendahara']], [$name => 'Bendahara'], $isRelated ? $assignment ?? $this->assignment : null);
        $room = $this->room($batch, $unitCode);
        $pic = $this->picOf($unitCode, 'Bendahara');
        $file = $this->storedFile($this->divisionFolder($room, 'Bendahara'), $pic, fileAttributes: ['original_name' => "{$name}.pdf"], content: 'versi 1');
        $item = $room->requestedItems()->sole();
        $item->forceFill([
            'status' => RequestItemStatus::Diterima,
            'file_id' => $file->id,
            'accepted_version_id' => $file->current_version_id,
            'reviewed_by' => $this->head->id,
            'reviewed_at' => now(),
            'submitted_at' => now(),
        ])->save();

        return $item->fresh();
    }

    /**
     * Versi 2 yang diunggah unit dan sudah lolos pemindaian.
     */
    private function addVersion(RequestItem $item): FileVersion
    {
        $version = FileVersion::factory()->for($item->file)->create(['version_number' => 2, 'scan_status' => ScanStatus::Bersih]);
        $item->file->forceFill(['current_version_id' => $version->id])->save();

        return $version;
    }

    private function link(RequestItem $item, ?Folder $folder = null, ?User $creator = null): FileLink
    {
        return FileLink::factory()->create([
            'folder_id' => ($folder ?? $this->workingPapers)->id,
            'file_id' => $item->file_id,
            'file_version_id' => $item->accepted_version_id,
            'created_by' => ($creator ?? $this->auditor)->id,
        ]);
    }

    /**
     * @param  list<RequestItem>  $items
     */
    private function store(User $user, array $items, ?Folder $folder = null): TestResponse
    {
        $folder ??= $this->workingPapers;

        return $this->actingAsVerified($user)->post(
            route('penugasan.tautan.store', [$folder->assignment_id, $folder]),
            ['items' => array_map(fn (RequestItem $item): int => $item->id, $items)],
        );
    }

    private function openFolder(User $user, ?Folder $folder = null): TestResponse
    {
        $folder ??= $this->workingPapers;

        return $this->actingAsVerified($user)->get(route('penugasan.show', ['assignment' => $folder->assignment_id, 'folder' => $folder->id]));
    }

    public function test_auditor_links_documents_of_several_units_without_copying_them(): void
    {
        $smp = $this->acceptedDocument('Laporan kas');
        $sd = $this->acceptedDocument('Rekap gaji', 'SD');
        $fileCount = File::query()->count();

        $this->store($this->auditor, [$smp, $sd])
            ->assertRedirect(route('penugasan.show', ['assignment' => $this->assignment, 'folder' => $this->workingPapers->id]))
            ->assertInertiaFlash('success', '2 dokumen unit ditambahkan ke 03 Kertas Kerja.');

        $this->assertSame($fileCount, File::query()->count());
        $link = $this->workingPapers->fileLinks()->where('file_id', $smp->file_id)->sole();
        $this->assertSame($smp->accepted_version_id, $link->file_version_id);
        $log = $this->assertAuditLogged(AuditAction::FileLinked, $link, [
            'name' => 'Laporan kas',
            'unit' => 'SMP',
            'folder_id' => $this->workingPapers->id,
            'file_id' => $smp->file_id,
            'version' => 1,
            'version_id' => $smp->accepted_version_id,
        ], $this->auditor);
        $this->assertSame($this->assignment->id, $log->assignment_id);
        $this->openFolder($this->auditor)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('selectedFolder.links', 2)
            ->where('selectedFolder.links.0.name', 'Rekap gaji')
            ->where('selectedFolder.links.0.unit', $this->unit('SD')->name)
            ->where('selectedFolder.links.0.division', 'Bendahara')
            ->where('selectedFolder.links.0.version_number', 1)
            ->where('selectedFolder.links.0.is_reopened', false)
            ->where('selectedFolder.links.0.newer_version_number', null)
            ->where('selectedFolder.links.0.extension', 'pdf')
            ->where('selectedFolder.links.0.can', ['update' => false, 'remove' => true])
            ->where('folders.0.link_count', 2));
    }

    public function test_the_same_version_is_linked_only_once_per_folder(): void
    {
        $item = $this->acceptedDocument();
        $other = $this->acceptedDocument('Rekap gaji');
        $this->link($item);

        $this->store($this->auditor, [$item, $other])->assertInertiaFlash('success', '1 dokumen unit ditambahkan ke 03 Kertas Kerja. 1 lainnya sudah ada di folder itu.');

        $this->assertSame(2, $this->workingPapers->fileLinks()->count());
        $otherFolder = Folder::factory()->for($this->assignment)->create();
        $this->store($this->auditor, [$item], $otherFolder)->assertSessionHasNoErrors();
        $this->assertSame(1, $otherFolder->fileLinks()->count());
    }

    public function test_documents_that_are_not_accepted_or_not_visible_are_refused_together(): void
    {
        $accepted = $this->acceptedDocument();
        $reopened = $this->acceptedDocument('Rekap gaji');
        $reopened->forceFill(['status' => RequestItemStatus::PerluPerbaikan])->save();
        $hidden = $this->acceptedDocument('Milik penugasan lain', assignment: Assignment::factory()->create());

        $this->store($this->auditor, [$accepted, $reopened])->assertSessionHasErrors(['items' => LinkDocuments::UnavailableMessage]);
        $this->store($this->auditor, [$accepted, $hidden])->assertSessionHasErrors(['items' => LinkDocuments::UnavailableMessage]);
        $this->store($this->auditor, [])->assertSessionHasErrors('items');

        $this->assertDatabaseCount('file_links', 0);
    }

    public function test_picker_offers_only_accepted_documents_the_user_may_open(): void
    {
        $related = $this->acceptedDocument('Laporan kas');
        $this->travel(1)->minutes();
        $own = $this->acceptedDocument('Tanpa penugasan', 'SD', isRelated: false);
        $own->documentRequest->batch->forceFill(['created_by' => $this->auditor->id])->save();
        $this->acceptedDocument('Milik penugasan lain', assignment: Assignment::factory()->create());
        $this->acceptedDocument('Belum diterima')->forceFill(['status' => RequestItemStatus::Diunggah])->save();
        $secret = $this->acceptedDocument('Rahasia');
        $secret->file->forceFill(['classification' => Classification::Rahasia])->save();
        $this->link($related);
        $url = fn (array $query = []): string => route('penugasan.tautan.create', [$this->assignment, $this->workingPapers, ...$query]);

        $this->actingAsVerified($this->auditor)->get($url())->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Penugasan/Tautkan')
            ->has('items.data', 2)
            // Dari permintaan penugasan ini lebih dulu, walau diterima lebih awal.
            ->where('items.data.0.name', 'Laporan kas')
            ->where('items.data.0.is_linked', true)
            ->where('items.data.1.name', 'Tanpa penugasan')
            ->where('items.data.1.is_linked', false)
            ->where('items.data.1.unit', $this->unit('SD')->name));
        $this->get($url(['unit' => $this->unit('SD')->id]))->assertInertia(fn (AssertableInertia $page) => $page->has('items.data', 1)->where('items.data.0.id', $own->id));
        $this->get($url(['q' => 'laporan']))->assertInertia(fn (AssertableInertia $page) => $page->has('items.data', 1)->where('items.data.0.id', $related->id));
        $this->get($url(['q' => '%']))->assertInertia(fn (AssertableInertia $page) => $page->has('items.data', 0));

        config(['peran.auditor_lihat_semua_permintaan' => true]);
        $this->get($url())->assertInertia(fn (AssertableInertia $page) => $page->has('items.data', 3));
        $this->actingAsVerified($this->head)->get($url())->assertInertia(fn (AssertableInertia $page) => $page->has('items.data', 4));
    }

    public function test_link_keeps_opening_the_chosen_version_after_the_unit_uploads_a_newer_one(): void
    {
        $item = $this->acceptedDocument();
        $link = $this->link($item);
        $chosen = $item->acceptedVersion;
        $item->forceFill(['status' => RequestItemStatus::PerluPerbaikan])->save();
        $newVersion = $this->addVersion($item);

        $this->openFolder($this->auditor)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selectedFolder.links.0.version_number', 1)
            ->where('selectedFolder.links.0.is_reopened', true)
            ->where('selectedFolder.links.0.newer_version_number', null));

        $item->forceFill(['status' => RequestItemStatus::Diterima, 'accepted_version_id' => $newVersion->id])->save();
        $this->openFolder($this->auditor)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selectedFolder.links.0.version_number', 1)
            ->where('selectedFolder.links.0.is_reopened', false)
            ->where('selectedFolder.links.0.newer_version_number', 2)
            ->where('selectedFolder.links.0.can.update', true));
        $this->assertSame($chosen->id, $link->fresh()->file_version_id);

        // Halaman berkasnya menampilkan versi yang dipilih, dan kembali ke folder penugasannya.
        $this->get(route('berkas.show', ['file' => $item->file_id, 'versi' => $chosen->id, 'tautan' => $link->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('shownVersionId', $chosen->id)
            ->where('preview.url', route('berkas.versi.pratinjau', [$item->file_id, $chosen]))
            ->where('linkedFrom', "{$this->assignment->code} / 03 Kertas Kerja")
            ->where('file.folder_url', route('penugasan.show', ['assignment' => $this->assignment, 'folder' => $this->workingPapers->id])));
        $this->get(route('berkas.show', $item->file_id))->assertInertia(fn (AssertableInertia $page) => $page->where('shownVersionId', $newVersion->id)->where('linkedFrom', null));
    }

    public function test_auditor_updates_the_link_to_the_newer_accepted_version(): void
    {
        $item = $this->acceptedDocument();
        $link = $this->link($item);
        $oldVersionId = $item->accepted_version_id;
        $url = route('penugasan.tautan.update', [$this->assignment, $link]);

        $this->actingAsVerified($this->auditor)->patch($url)->assertSessionHasErrors(['link' => UpdateFileLink::UnavailableMessage]);
        $newVersion = $this->addVersion($item);
        $item->forceFill(['accepted_version_id' => $newVersion->id])->save();
        $this->patch($url)->assertSessionHasNoErrors()->assertInertiaFlash('success', '"Laporan kas" di folder ini sekarang memakai versi 2.');

        $this->assertSame($newVersion->id, $link->fresh()->file_version_id);
        $properties = $this->assertAuditLogged(AuditAction::FileLinkUpdated, $link)->properties;
        $this->assertSame([2, 1, $oldVersionId], [$properties['version'], $properties['previous_version'], $properties['previous_version_id']]);
    }

    public function test_dashboard_lists_linked_documents_that_have_a_newer_accepted_version(): void
    {
        $item = $this->acceptedDocument();
        $link = $this->link($item);
        $dashboard = fn (User $user, int $total): TestResponse => $this->actingAsVerified($user)->get(route('dasbor'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('outdatedLinks.total', $total)->has('outdatedLinks.items', $total));

        $dashboard($this->auditor, 0);
        $item->forceFill(['accepted_version_id' => $this->addVersion($item)->id])->save();
        $dashboard($this->auditor, 1)->assertInertia(fn (AssertableInertia $page) => $page->where('outdatedLinks.items.0', [
            'id' => $link->id,
            'name' => 'Laporan kas',
            'unit' => 'SMP YPVDP',
            'folder' => '03 Kertas Kerja',
            'version_number' => 1,
            'newer_version_number' => 2,
            'url' => route('penugasan.show', ['assignment' => $this->assignment, 'folder' => $this->workingPapers->id]),
        ]));

        // Bukan anggota penugasannya, versi barunya sudah ada di folder yang sama, atau penugasannya ditutup.
        $dashboard($this->userWithRole(RoleSlug::AuditorSpi), 0);
        $newerLink = $this->link($item);
        $dashboard($this->auditor, 0);
        $newerLink->delete();
        $this->assignment->forceFill(['status' => AssignmentStatus::Ditutup, 'closed_at' => now()])->save();
        $dashboard($this->auditor, 0);
    }

    public function test_update_is_refused_when_the_folder_already_links_the_newer_version(): void
    {
        $item = $this->acceptedDocument();
        $link = $this->link($item);
        $item->forceFill(['accepted_version_id' => $this->addVersion($item)->id])->save();
        $this->link($item);

        $this->actingAsVerified($this->auditor)->patch(route('penugasan.tautan.update', [$this->assignment, $link]))
            ->assertSessionHasErrors(['link' => UpdateFileLink::AlreadyLinkedMessage]);
        $this->openFolder($this->auditor)->assertInertia(fn (AssertableInertia $page) => $page->where('selectedFolder.links.0.newer_version_number', null));
    }

    public function test_removing_a_link_keeps_the_document(): void
    {
        $item = $this->acceptedDocument();
        $link = $this->link($item);

        $this->actingAsVerified($this->auditor)->delete(route('penugasan.tautan.destroy', [$this->assignment, $link]))
            ->assertInertiaFlash('success', '"Laporan kas" dilepas dari folder ini. Dokumen aslinya tetap ada di Permintaan Dokumen.');

        $this->assertModelMissing($link);
        $this->assertNotSoftDeleted($item->file);
        $this->assertSame($this->assignment->id, $this->assertAuditLogged(AuditAction::FileLinkRemoved, $link, user: $this->auditor)->assignment_id);
    }

    public function test_member_without_rights_on_the_document_only_sees_that_a_link_exists(): void
    {
        $hidden = $this->acceptedDocument('Milik penugasan lain', assignment: Assignment::factory()->create());
        $link = $this->link($hidden, creator: $this->head);
        $secret = $this->acceptedDocument('Rekening rahasia');
        $secret->file->forceFill(['classification' => Classification::Rahasia])->save();
        $secretLink = $this->link($secret, creator: $this->head);

        $response = $this->openFolder($this->auditor);

        $response->assertInertia(fn (AssertableInertia $page) => $page->where('selectedFolder.links', [
            ['id' => $link->id, 'is_accessible' => false],
            ['id' => $secretLink->id, 'is_accessible' => false],
        ]));
        $response->assertDontSee('Milik penugasan lain');
        $response->assertDontSee('Rekening rahasia');
        foreach ([$link, $secretLink] as $closedLink) {
            $parameters = [$closedLink->file_id, $closedLink->file_version_id];
            $this->get(route('berkas.show', ['file' => $closedLink->file_id, 'versi' => $closedLink->file_version_id, 'tautan' => $closedLink->id]))->assertNotFound();
            $this->get(route('berkas.versi.unduh', $parameters))->assertNotFound();
            $this->get(route('berkas.versi.pratinjau', $parameters))->assertNotFound();
            $this->delete(route('penugasan.tautan.destroy', [$this->assignment, $closedLink]))->assertForbidden();
            $this->patch(route('penugasan.tautan.update', [$this->assignment, $closedLink]))->assertForbidden();
        }

        // Dengan akses ke semua permintaan, yang pertama terbuka; yang Rahasia tetap tertutup sampai ia diberi akses Rahasia.
        config(['peran.auditor_lihat_semua_permintaan' => true]);
        $this->openFolder($this->auditor)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selectedFolder.links.0.name', 'Milik penugasan lain')
            ->where('selectedFolder.links.1.is_accessible', false));
        $this->assignment->members()->update(['can_access_confidential' => true]);
        $this->openFolder($this->auditor)->assertInertia(fn (AssertableInertia $page) => $page->where('selectedFolder.links.1.name', 'Rekening rahasia'));
    }

    public function test_share_recipient_of_the_folder_does_not_see_or_make_links(): void
    {
        $recipient = $this->userWithRole(RoleSlug::AuditorSpi);
        Share::factory()->of($this->workingPapers)->toUser($recipient)->permission(SharePermission::Kelola)->create();
        $item = $this->acceptedDocument();
        $link = $this->link($item);
        config(['peran.auditor_lihat_semua_permintaan' => true]);

        $this->openFolder($recipient)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selectedFolder.can', ['upload' => true, 'link' => false])
            ->where('selectedFolder.links', [])
            ->where('folders.0.link_count', 0));
        $this->store($recipient, [$item])->assertForbidden();
        $this->actingAsVerified($recipient)->delete(route('penugasan.tautan.destroy', [$this->assignment, $link]))->assertForbidden();
    }

    public function test_sharing_the_folder_does_not_open_the_linked_document(): void
    {
        $board = $this->userWithRole(RoleSlug::PengurusYayasan);
        config(['peran.pengurus_baca_permintaan' => false]);
        Share::factory()->of($this->workingPapers)->toUser($board)->create();
        $link = $this->link($this->acceptedDocument('Rekap gaji guru'));

        $this->actingAsVerified($board)->get(route('dibagikan.index'))->assertOk()->assertDontSee('Rekap gaji guru');
        $this->get(route('dibagikan.baca', $link->file_id))->assertNotFound();
        $this->get(route('berkas.show', $link->file_id))->assertNotFound();
    }

    /**
     * @return array<string, array{RoleSlug, bool}>
     */
    public static function roles(): array
    {
        return [
            'kepala spi' => [RoleSlug::KepalaSpi, true],
            // Mengikuti hak mengunggah di folder penugasan selama hak operasionalnya aktif.
            'dewan pengawas' => [RoleSlug::DewanPengawas, true],
            'auditor yang tidak ditunjuk' => [RoleSlug::AuditorSpi, false],
            ...array_map(fn (array $role): array => [...$role, false], self::rolesWithoutAssignmentAccess()),
        ];
    }

    #[DataProvider('roles')]
    public function test_who_may_link_documents(RoleSlug $roleSlug, bool $isAllowed): void
    {
        $user = $this->userWithRole($roleSlug);
        $item = $this->acceptedDocument();

        $page = $this->actingAsVerified($user)->get(route('penugasan.tautan.create', [$this->assignment, $this->workingPapers]));
        $isAllowed ? $page->assertOk() : $page->assertForbidden();
        $response = $this->store($user, [$item]);
        $isAllowed ? $response->assertSessionHasNoErrors()->assertRedirect() : $response->assertForbidden();

        $this->assertSame($isAllowed ? 1 : 0, FileLink::query()->count());
    }

    public function test_dewan_pengawas_without_operational_rights_only_looks(): void
    {
        config(['peran.dewan_pengawas_operasional' => false]);
        $overseer = $this->userWithRole(RoleSlug::DewanPengawas);
        $link = $this->link($this->acceptedDocument());

        $this->openFolder($overseer)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selectedFolder.can.link', false)
            ->where('selectedFolder.links.0.name', 'Laporan kas')
            ->where('selectedFolder.links.0.can', ['update' => false, 'remove' => false]));
        $this->delete(route('penugasan.tautan.destroy', [$this->assignment, $link]))->assertForbidden();
    }

    public function test_folder_02_and_everything_inside_takes_no_links(): void
    {
        $requestsFolder = Folder::factory()->for($this->assignment)->forPurpose(FolderPurpose::PermintaanDokumen)->create();
        $inside = Folder::factory()->childOf($requestsFolder)->create();
        $item = $this->acceptedDocument();

        foreach ([$requestsFolder, $inside] as $folder) {
            $this->openFolder($this->auditor, $folder)->assertInertia(fn (AssertableInertia $page) => $page->where('selectedFolder.can.link', false));
            $this->store($this->auditor, [$item], $folder)->assertForbidden();
        }
    }

    public function test_locked_archived_and_closed_folders_refuse_link_changes(): void
    {
        $item = $this->acceptedDocument();
        $link = $this->link($item);
        $item->forceFill(['accepted_version_id' => $this->addVersion($item)->id])->save();
        $attempt = function () use ($item, $link): void {
            $this->store($this->head, [$item])->assertForbidden();
            $this->actingAsVerified($this->head)->patch(route('penugasan.tautan.update', [$this->assignment, $link]))->assertForbidden();
            $this->delete(route('penugasan.tautan.destroy', [$this->assignment, $link]))->assertForbidden();
        };

        $this->workingPapers->forceFill(['is_locked' => true])->save();
        $attempt();
        $this->workingPapers->forceFill(['is_locked' => false, 'archived_at' => now()])->save();
        $attempt();
        $this->workingPapers->forceFill(['archived_at' => null])->save();
        $this->actingAsVerified($this->head)->post(route('penugasan.penutupan.store', $this->assignment));
        $attempt();

        $this->openFolder($this->head)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selectedFolder.links.0.version_number', 1)
            ->where('selectedFolder.links.0.can', ['update' => false, 'remove' => false]));
    }

    public function test_link_or_folder_of_another_assignment_returns_404(): void
    {
        $item = $this->acceptedDocument();
        $link = $this->link($item);
        $other = Assignment::factory()->withAuditor($this->auditor)->create();

        $this->actingAsVerified($this->auditor)->delete(route('penugasan.tautan.destroy', [$other, $link]))->assertNotFound();
        $this->patch(route('penugasan.tautan.update', [$other, $link]))->assertNotFound();
        $this->post(route('penugasan.tautan.store', [$other, $this->workingPapers]), ['items' => [$item->id]])->assertNotFound();
        $this->assertModelExists($link);
    }

    public function test_free_uploads_that_were_accepted_can_be_linked_too(): void
    {
        $batch = $this->requestBatch($this->head, ['SMP' => ['Bendahara']], [], $this->assignment);
        $file = $this->freeUpload($this->divisionFolder($this->room($batch), 'Bendahara'), $this->picOf('SMP', 'Bendahara'), 'Nota.pdf');
        $item = $file->requestItem;
        $item->forceFill(['status' => RequestItemStatus::Diterima, 'accepted_version_id' => $file->current_version_id, 'reviewed_by' => $this->head->id, 'reviewed_at' => now()])->save();

        $this->store($this->auditor, [$item])->assertSessionHasNoErrors();

        $this->openFolder($this->auditor)->assertInertia(fn (AssertableInertia $page) => $page->where('selectedFolder.links.0.name', 'Nota'));
    }

    public function test_log_chain_stays_valid_after_link_changes(): void
    {
        $item = $this->acceptedDocument();
        $this->store($this->auditor, [$item]);
        $this->delete(route('penugasan.tautan.destroy', [$this->assignment, FileLink::query()->sole()]));

        $this->assertSame(2, AuditLog::query()->whereIn('action', [AuditAction::FileLinked, AuditAction::FileLinkRemoved])->count());
        $this->artisan('log:verifikasi')->assertSuccessful();
    }
}
