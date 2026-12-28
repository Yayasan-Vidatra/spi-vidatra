<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\Classification;
use App\Enums\DocumentRequestStatus;
use App\Enums\FolderPurpose;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\Folder;
use App\Models\RequestBatch;
use App\Notifications\DocumentRequestReceived;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\BuildsRequestBatches;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * H-15 daftar, H-16 buat permintaan, dan kartu unit H-17 (US-38, US-39).
 */
class RequestBatchControllerTest extends TestCase
{
    use AssertsAuditLog;
    use BuildsRequestBatches;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now(config('app.business_timezone'))->setDate(2027, 2, 1)->setTime(9, 0));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $items = [], array $overrides = []): array
    {
        return [
            'name' => 'Pemeriksaan kas semester 1',
            'description' => 'Mohon dilengkapi.',
            'due_date' => '2027-02-10',
            'assignment_id' => null,
            'units' => [
                ['unit_id' => $this->unit('SMP')->id, 'division_ids' => [$this->division('SMP', 'Bendahara')->id, $this->division('SMP', 'Sarpras')->id]],
            ],
            'items' => $items,
            ...$overrides,
        ];
    }

    public function test_auditor_requests_documents_from_two_units_whose_division_has_another_name(): void
    {
        Notification::fake();
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($auditor)->create();

        $response = $this->actingAsVerified($auditor)->post(route('permintaan-dokumen.store'), $this->payload([
            ['name' => 'Laporan kas Oktober', 'description' => 'Ditandatangani bendahara', 'formats' => ['pdf', 'excel'], 'division' => 'Bendahara'],
        ], [
            'assignment_id' => $assignment->id,
            'units' => [
                ['unit_id' => $this->unit('SMP')->id, 'division_ids' => [$this->division('SMP', 'Bendahara')->id, $this->division('SMP', 'Sarpras')->id]],
                [
                    'unit_id' => $this->unit('PH')->id,
                    'division_ids' => [$this->division('PH', 'Keuangan')->id],
                    'mappings' => [['division' => 'Bendahara', 'unit_division_id' => $this->division('PH', 'Keuangan')->id]],
                ],
            ],
        ]));

        $batch = RequestBatch::query()->sole();
        $response->assertRedirect(route('permintaan-dokumen.show', $batch));
        $response->assertInertiaFlash('success', 'Permintaan "Pemeriksaan kas semester 1" dibuat untuk 2 unit.');
        $this->assertSame([$assignment->id, $auditor->id, '2027-02-10', DocumentRequestStatus::Terbuka], [$batch->assignment_id, $batch->created_by, $batch->due_date->toDateString(), $batch->status]);

        $room = $this->room($batch);
        $this->assertNull($room->assignment_id);
        $this->assertNull($room->sequence_number);
        $this->assertSame([null, null, $room->id], [$room->folder->parent_id, $room->folder->assignment_id, $room->folder->document_request_id]);
        $this->assertSame(['Bendahara', 'Sarpras'], $room->folder->children()->orderBy('name')->pluck('name')->all());
        $this->assertTrue($room->folders->every(fn (Folder $folder): bool => $folder->document_request_id === $room->id && $folder->assignment_id === null));

        $item = $room->items()->sole();
        $this->assertSame(['pdf', 'xlsx'], $item->accepted_extensions);
        $this->assertSame([true, $this->division('SMP', 'Bendahara')->id, RequestItemStatus::Menunggu], [$item->is_requested, $item->unit_division_id, $item->status]);
        $this->assertSame($this->division('PH', 'Keuangan')->id, $this->room($batch, 'PH')->items()->sole()->unit_division_id);
        $this->assertAuditLogged(AuditAction::DocumentRequestCreated, $room, [
            'request' => 'Pemeriksaan kas semester 1',
            'request_batch_id' => $batch->id,
            'assignment_code' => $assignment->code,
            'unit_id' => $room->unit_id,
            'unit' => 'SMP',
            'divisions' => ['Sarpras', 'Bendahara'],
            'due_date' => '2027-02-10',
            'folder_id' => $room->folder_id,
            'items' => ['Laporan kas Oktober'],
        ], $auditor);
    }

    public function test_division_without_the_same_name_must_be_mapped_before_saving(): void
    {
        $response = $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi))->post(route('permintaan-dokumen.store'), $this->payload([
            ['name' => 'Laporan kas', 'formats' => ['pdf'], 'division' => 'Bendahara'],
        ], ['units' => [['unit_id' => $this->unit('PH')->id, 'division_ids' => [$this->division('PH', 'Keuangan')->id]]]]));

        $response->assertSessionHasErrors(['units.0.mappings' => "Pilih bidang di {$this->unit('PH')->name} untuk dokumen bidang Bendahara."]);
        $this->assertDatabaseEmpty('request_batches');
        $this->assertDatabaseEmpty('document_requests');
    }

    public function test_document_list_and_assignment_are_optional(): void
    {
        $this->actingAsVerified($this->userWithRole(RoleSlug::AuditorSpi))
            ->post(route('permintaan-dokumen.store'), $this->payload())
            ->assertSessionHasNoErrors();

        $batch = RequestBatch::query()->sole();
        $this->assertNull($batch->assignment_id);
        $this->assertSame(0, $batch->items()->count());
        $this->assertSame(Classification::Internal, $this->room($batch)->folder->classification);
    }

    public function test_holders_of_the_requested_divisions_and_the_unit_head_are_notified_once(): void
    {
        Notification::fake();
        $head = $this->picOf('SMP', 'Kepala Sekolah', 'Bendahara');
        $treasurer = $this->picOf('SMP', 'Bendahara', 'Sarpras');
        $education = $this->picOf('SMP', 'Pendidikan');
        $inactive = $this->picOf('SMP', 'Bendahara');
        $inactive->forceFill(['is_active' => false])->save();
        $otherUnit = $this->picOf('SD', 'Bendahara');

        $this->actingAsVerified($this->userWithRole(RoleSlug::AuditorSpi))->post(route('permintaan-dokumen.store'), $this->payload([
            ['name' => 'Laporan kas', 'formats' => ['pdf'], 'division' => 'Bendahara'],
        ]));

        Notification::assertSentToTimes($head, DocumentRequestReceived::class, 1);
        Notification::assertSentToTimes($treasurer, DocumentRequestReceived::class, 1);
        Notification::assertNotSentTo([$education, $inactive, $otherUnit], DocumentRequestReceived::class);
        $this->assertSame(
            'Permintaan dokumen baru dari SPI: "Pemeriksaan kas semester 1", 1 dokumen, tenggat 10 Februari 2027.',
            (new DocumentRequestReceived(DocumentRequest::query()->sole()))->toArray($head)['message'],
        );
    }

    public function test_room_follows_the_rahasia_label_of_folder_02(): void
    {
        $assignment = Assignment::factory()->create();
        Folder::factory()->for($assignment)->forPurpose(FolderPurpose::PermintaanDokumen)->confidential()->create();

        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi))
            ->post(route('permintaan-dokumen.store'), $this->payload(overrides: ['assignment_id' => $assignment->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame([Classification::Rahasia], $this->room(RequestBatch::query()->sole())->folders->pluck('classification')->unique()->all());
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidPayloads(): array
    {
        $document = ['name' => 'Rekap', 'formats' => ['pdf'], 'division' => 'Bendahara'];

        return [
            'tanpa nama' => [['name' => ''], 'name', 'Nama permintaan wajib diisi.'],
            'tanpa tenggat' => [['due_date' => ''], 'due_date', 'Tenggat wajib diisi.'],
            'tenggat sebelum hari ini' => [['due_date' => '2027-01-31'], 'due_date', 'Tenggat tidak boleh sebelum hari ini.'],
            'tanpa unit' => [['units' => []], 'units', 'Pilih minimal satu unit.'],
            'dokumen tanpa nama' => [['items' => [$document, [...$document, 'name' => '']]], 'items.1.name', 'Nama dokumen ke-2 wajib diisi.'],
            'nama dokumen berkarakter terlarang' => [['items' => [[...$document, 'name' => 'Kas/Oktober']]], 'items.0.name', 'Nama dokumen ke-1 tidak boleh memuat karakter / \\ : * ? " < > |.'],
            'nama dokumen sama di satu bidang' => [['items' => [$document, [...$document, 'name' => 'REKAP']]], 'items.1.name', 'Dokumen "REKAP" sudah ada di bidang Bendahara SMP YPVDP.'],
            'dokumen tanpa format' => [['items' => [[...$document, 'formats' => []]]], 'items.0.formats', 'Pilih minimal satu format untuk dokumen ke-1.'],
            'format tidak dikenal' => [['items' => [[...$document, 'formats' => ['exe']]]], 'items.0.formats.0', 'Format dokumen tidak dikenali.'],
            'dokumen tanpa bidang' => [['items' => [[...$document, 'division' => '']]], 'items.0.division', 'Pilih bidang untuk dokumen ke-1.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_input_is_refused_with_a_clear_message(array $overrides, string $field, string $message): void
    {
        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi))
            ->post(route('permintaan-dokumen.store'), $this->payload(overrides: $overrides))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseEmpty('request_batches');
    }

    public function test_divisions_must_be_active_and_belong_to_the_unit(): void
    {
        $this->division('SMP', 'Sarpras')->update(['is_active' => false]);
        $message = 'Ada bidang SMP YPVDP yang tidak tersedia. Muat ulang halaman.';
        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi));

        $this->post(route('permintaan-dokumen.store'), $this->payload())->assertSessionHasErrors(['units.0.division_ids' => $message]);
        $this->post(route('permintaan-dokumen.store'), $this->payload(overrides: [
            'units' => [['unit_id' => $this->unit('SMP')->id, 'division_ids' => [$this->division('SD', 'Bendahara')->id]]],
        ]))->assertSessionHasErrors(['units.0.division_ids' => $message]);
        $this->post(route('permintaan-dokumen.store'), $this->payload(overrides: [
            'units' => [['unit_id' => $this->unit('SMP')->id, 'division_ids' => []]],
        ]))->assertSessionHasErrors(['units.0.division_ids' => 'Pilih minimal satu bidang di SMP YPVDP.']);

        $this->assertDatabaseEmpty('request_batches');
    }

    public function test_auditor_only_links_active_assignments_they_are_assigned_to(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $own = Assignment::factory()->withAuditor($auditor)->create();
        $other = Assignment::factory()->create();
        $closed = Assignment::factory()->withAuditor($auditor)->closed()->create();
        $confidential = Assignment::factory()->withAuditor($auditor)->create();
        Folder::factory()->for($confidential)->forPurpose(FolderPurpose::PermintaanDokumen)->confidential()->create();

        foreach ([$other, $closed, $confidential] as $assignment) {
            $this->actingAsVerified($auditor)
                ->post(route('permintaan-dokumen.store'), $this->payload(overrides: ['assignment_id' => $assignment->id]))
                ->assertSessionHasErrors(['assignment_id' => 'Penugasan ini tidak bisa dikaitkan. Pilih penugasan aktif tempat Anda ditunjuk.']);
        }

        $this->actingAsVerified($auditor)->get(route('permintaan-dokumen.create', ['penugasan' => $own->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('PermintaanDokumen/Buat')
            ->has('assignments', 1)
            ->where('assignments.0.id', $own->id)
            ->where('defaultAssignmentId', $own->id)
            ->where('defaultUnitId', $own->unit_id));
        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi))->get(route('permintaan-dokumen.create'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('assignments', 3)->where('defaultAssignmentId', null));
    }

    public function test_create_page_offers_active_divisions_and_the_number_of_active_pics(): void
    {
        $this->division('SMP', 'Sarpras')->update(['is_active' => false]);
        $this->picOf('SMP', 'Bendahara');

        $this->actingAsVerified($this->userWithRole(RoleSlug::AuditorSpi))->get(route('permintaan-dokumen.create'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('units.0.pic_count', 0)
            ->where('units.1.code', 'SMP')
            ->where('units.1.pic_count', 1)
            ->where('units.1.divisions', fn ($divisions): bool => collect($divisions)->pluck('name')->all() === ['Kepala Sekolah', 'Pendidikan', 'Bendahara'])
            ->where('formatGroups', fn ($groups): bool => collect($groups)->pluck('key')->all() === ['pdf', 'word', 'excel', 'powerpoint', 'gambar', 'zip']));
    }

    /**
     * @return array<string, array{RoleSlug, int}>
     */
    public static function rolesThatDoNotCreate(): array
    {
        return [
            'dewan pengawas' => [RoleSlug::DewanPengawas, 200],
            'pic unit' => [RoleSlug::PicUnit, 200],
            'pengurus yayasan' => [RoleSlug::PengurusYayasan, 404],
            'super admin' => [RoleSlug::SuperAdmin, 404],
            'peninjau tamu' => [RoleSlug::PeninjauTamu, 404],
        ];
    }

    #[DataProvider('rolesThatDoNotCreate')]
    public function test_other_roles_do_not_create_requests_and_only_involved_ones_open_the_list(RoleSlug $roleSlug, int $listStatus): void
    {
        config(['peran.dewan_pengawas_operasional' => true]);
        $user = $roleSlug === RoleSlug::PicUnit ? $this->picOf('SMP') : $this->userWithRole($roleSlug);

        $this->actingAsVerified($user)->get(route('permintaan-dokumen.index'))->assertStatus($listStatus);
        $this->actingAsVerified($user)->get(route('permintaan-dokumen.create'))->assertForbidden();
        $this->actingAsVerified($user)->post(route('permintaan-dokumen.store'), $this->payload())->assertForbidden();
        $this->assertDatabaseEmpty('request_batches');
    }

    public function test_list_separates_active_and_finished_requests_with_their_progress(): void
    {
        $this->fakeFileDisk();
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $active = $this->requestBatch($auditor, ['SMP' => ['Bendahara'], 'SD' => ['Bendahara']], ['Kas' => 'Bendahara', 'Aset' => 'Bendahara'], dueDate: '2027-01-29');
        $room = $this->room($active);
        $room->items()->where('name', 'Kas')->update(['status' => RequestItemStatus::Diterima]);
        $this->freeUpload($this->divisionFolder($room, 'Bendahara'), $this->picOf('SMP'));
        $finished = DocumentRequest::factory()->completed()->create(['created_by' => $auditor->id])->batch;
        DocumentRequest::factory()->create();

        $this->actingAsVerified($auditor)->get(route('permintaan-dokumen.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('PermintaanDokumen/Index')
            ->where('auth.can.viewDocumentRequests', true)
            ->where('can.create', true)
            ->has('batches', 1)
            ->where('batches.0.id', $active->id)
            ->where('batches.0.unit_count', 2)
            ->where('batches.0.completed_unit_count', 0)
            ->where('batches.0.is_past_due', true)
            ->where('batches.0.status', 'terbuka')
            ->where('batches.0.progress.requested', 4)
            ->where('batches.0.progress.accepted', 1)
            ->where('batches.0.progress.overdue', 3)
            ->where('batches.0.progress.uploaded', 2)
            ->where('batches.0.progress.extra_awaiting_review', 1));
        $this->actingAsVerified($auditor)->get(route('permintaan-dokumen.index', ['tab' => 'arsip']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('batches', 1)
                ->where('batches.0.id', $finished->id)
                ->where('batches.0.status', 'selesai'));
        $this->actingAsVerified($auditor)->get(route('permintaan-dokumen.show', $finished))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('batch.status', 'selesai'));
    }

    public function test_pic_sees_the_status_of_their_own_unit_while_other_units_are_still_open(): void
    {
        $batch = $this->requestBatch($this->userWithRole(RoleSlug::KepalaSpi), ['SMP' => ['Bendahara'], 'SD' => ['Bendahara']], ['Kas' => 'Bendahara']);
        $batch->documentRequests()->where('unit_id', $this->unit('SMP')->id)->update(['status' => DocumentRequestStatus::Selesai]);

        $this->actingAsVerified($this->picOf('SMP', 'Bendahara'))->get(route('permintaan-dokumen.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('batches', 1)->where('batches.0.status', 'selesai'));
    }

    public function test_pic_lists_only_their_own_division_without_the_assignment(): void
    {
        $assignment = Assignment::factory()->create(['code' => '2027-01-SMP-KAS']);
        $batch = $this->requestBatch($this->userWithRole(RoleSlug::KepalaSpi), ['SMP' => ['Bendahara', 'Sarpras'], 'SD' => ['Bendahara']], ['Kas' => 'Bendahara', 'Aset' => 'Bendahara'], $assignment);
        $batch->forceFill(['name' => 'Permintaan 01 · 2027-01-SMP-KAS'])->save();
        $this->requestBatch($this->userWithRole(RoleSlug::KepalaSpi), ['SMP' => ['Sarpras']]);

        $response = $this->actingAsVerified($this->picOf('SMP', 'Bendahara'))->get(route('permintaan-dokumen.index'));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('isUnitView', true)
            ->where('needsDivision', false)
            ->where('can.create', false)
            ->has('batches', 1)
            ->where('batches.0.name', 'Permintaan 01')
            ->where('batches.0.assignment_code', null)
            ->where('batches.0.unit_count', 1)
            ->where('batches.0.progress.requested', 2));
        $response->assertDontSee('2027-01-SMP-KAS');
    }

    public function test_pic_without_a_division_is_told_to_contact_kepala_spi_once_divisions_are_managed(): void
    {
        config(['peran.kepala_spi_atur_bidang' => true]);
        $batch = $this->requestBatch($this->userWithRole(RoleSlug::KepalaSpi), ['SMP' => ['Bendahara']]);
        $pic = $this->picOf('SMP');

        $this->actingAsVerified($pic)->get(route('permintaan-dokumen.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('needsDivision', true)->has('batches', 0));
        $this->actingAsVerified($pic)->get(route('permintaan-dokumen.show', $batch))->assertNotFound();
    }

    public function test_team_sees_a_card_per_unit_and_a_pic_goes_straight_to_their_room(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $batch = $this->requestBatch($auditor, ['SMP' => ['Bendahara'], 'SD' => ['Bendahara']], ['Kas' => 'Bendahara']);
        $pic = $this->picOf('SMP', 'Bendahara');

        $this->actingAsVerified($auditor)->get(route('permintaan-dokumen.show', $batch))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('PermintaanDokumen/Show')
            ->where('can.conduct', true)
            ->has('rooms', 2)
            ->where('rooms.0.has_handler', false)
            ->where('rooms.1.has_handler', true)
            ->where('rooms.1.divisions', ['Bendahara'])
            ->where('rooms.1.progress.not_uploaded', 1)
            ->where('rooms.1.url', route('permintaan-dokumen.ruang.show', $this->roomRoute($this->room($batch)))));
        $this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))->get(route('permintaan-dokumen.show', $batch))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('can.conduct', false));
        $this->actingAsVerified($pic)->get(route('permintaan-dokumen.show', $batch))
            ->assertRedirect(route('permintaan-dokumen.ruang.show', $this->roomRoute($this->room($batch))));
    }

    public function test_requests_someone_may_not_see_are_not_found(): void
    {
        $batch = $this->requestBatch($this->userWithRole(RoleSlug::KepalaSpi), ['SMP' => ['Bendahara']]);

        foreach ([
            $this->userWithRole(RoleSlug::AuditorSpi),
            $this->userWithRole(RoleSlug::SuperAdmin),
            $this->userWithRole(RoleSlug::PengurusYayasan),
            $this->userWithRole(RoleSlug::PeninjauTamu),
            $this->picOf('SMP', 'Sarpras'),
            $this->picOf('SD', 'Kepala Sekolah'),
        ] as $user) {
            $this->actingAsVerified($user)->get(route('permintaan-dokumen.show', $batch))->assertNotFound();
        }
    }

    public function test_list_can_be_limited_to_one_assignment_the_user_may_open(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($auditor)->create();
        $related = $this->requestBatch($auditor, ['SMP' => ['Bendahara']], assignment: $assignment);
        $this->requestBatch($auditor, ['SMP' => ['Bendahara']]);

        $this->actingAsVerified($auditor)->get(route('permintaan-dokumen.index', ['penugasan' => $assignment->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('assignment.code', $assignment->code)
            ->has('batches', 1)
            ->where('batches.0.id', $related->id));
        $this->actingAsVerified($auditor)->get(route('permintaan-dokumen.index', ['penugasan' => Assignment::factory()->create()->id]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('assignment', null)->has('batches', 2));
    }
}
