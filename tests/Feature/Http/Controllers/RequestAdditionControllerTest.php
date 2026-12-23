<?php

namespace Tests\Feature\Http\Controllers;

use App\Actions\ExtendRequestBatch;
use App\Enums\AuditAction;
use App\Enums\DocumentRequestStatus;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\RequestBatch;
use App\Models\User;
use App\Notifications\DocumentRequestReceived;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\BuildsRequestBatches;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Menambah isi permintaan yang berjalan (US-46).
 */
class RequestAdditionControllerTest extends TestCase
{
    use AssertsAuditLog;
    use BuildsRequestBatches;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private User $auditor;

    private RequestBatch $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->batch = $this->requestBatch($this->auditor, ['SMP' => ['Bendahara']], ['Kas' => 'Bendahara']);
        Notification::fake();
    }

    /**
     * @param  list<string>  $divisions
     * @param  array<string, string>  $documents
     * @return array<string, mixed>
     */
    private function payload(string $unitCode, array $divisions, array $documents = []): array
    {
        return [
            'units' => [[
                'unit_id' => $this->unit($unitCode)->id,
                'division_ids' => array_map(fn (string $name): int => $this->division($unitCode, $name)->id, $divisions),
            ]],
            'items' => collect($documents)->map(fn (string $division, string $name): array => ['name' => $name, 'formats' => ['pdf'], 'division' => $division])->values()->all(),
        ];
    }

    public function test_adding_a_division_and_a_document_reopens_a_finished_room_and_request(): void
    {
        $room = $this->room($this->batch);
        $room->items()->update(['status' => RequestItemStatus::Diterima]);
        $room->forceFill(['status' => DocumentRequestStatus::Selesai])->save();
        $this->batch->forceFill(['status' => DocumentRequestStatus::Selesai])->save();
        $head = $this->picOf('SMP', 'Kepala Sekolah');
        $facilities = $this->picOf('SMP', 'Sarpras');
        $treasurer = $this->picOf('SMP', 'Bendahara');

        $this->actingAsVerified($this->auditor)
            ->post(route('permintaan-dokumen.tambah.store', $this->batch), $this->payload('SMP', ['Sarpras'], ['Daftar aset' => 'Sarpras']))
            ->assertRedirect(route('permintaan-dokumen.show', $this->batch))
            ->assertSessionHasNoErrors();

        $this->assertSame(DocumentRequestStatus::Terbuka, $room->fresh()->status);
        $this->assertSame(DocumentRequestStatus::Terbuka, $this->batch->fresh()->status);
        $this->assertSame(['Bendahara', 'Sarpras'], $room->folder->children()->orderBy('name')->pluck('name')->all());
        $this->assertSame(['Kas' => 'diterima', 'Daftar aset' => 'menunggu'], $room->items()->get()->mapWithKeys(fn ($item): array => [$item->name => $item->status->value])->all());
        $this->assertAuditLogged(AuditAction::DocumentRequestExtended, $room, [
            'request' => 'Pemeriksaan kas',
            'unit' => 'SMP',
            'divisions' => ['Sarpras'],
            'items' => ['Daftar aset'],
        ], $this->auditor);
        Notification::assertSentTo([$head, $facilities], DocumentRequestReceived::class, fn (DocumentRequestReceived $notification): bool => str_starts_with(
            $notification->toArray($head)['message'], 'SPI menambah isi permintaan "Pemeriksaan kas", 1 dokumen, tenggat ',
        ));
        Notification::assertNotSentTo($treasurer, DocumentRequestReceived::class);
    }

    public function test_adding_a_unit_opens_its_own_room_and_leaves_the_others_alone(): void
    {
        $pic = $this->picOf('SD', 'Bendahara');
        $room = $this->room($this->batch);
        $room->forceFill(['status' => DocumentRequestStatus::Selesai])->save();

        $this->actingAsVerified($this->auditor)
            ->post(route('permintaan-dokumen.tambah.store', $this->batch), $this->payload('SD', ['Bendahara']))
            ->assertSessionHasNoErrors();

        $this->assertSame(DocumentRequestStatus::Selesai, $room->fresh()->status);
        $this->assertSame(DocumentRequestStatus::Terbuka, $this->room($this->batch, 'SD')->status);
        $this->assertSame($this->batch->due_date->toDateString(), $this->room($this->batch, 'SD')->due_date->toDateString());
        Notification::assertSentToTimes($pic, DocumentRequestReceived::class, 1);
    }

    public function test_nothing_new_and_a_name_that_already_exists_are_refused(): void
    {
        $this->actingAsVerified($this->auditor);

        $this->post(route('permintaan-dokumen.tambah.store', $this->batch), $this->payload('SMP', ['Bendahara']))
            ->assertSessionHasErrors(['units.0.division_ids' => 'Belum ada bidang atau dokumen baru untuk SMP YPVDP.']);
        $this->post(route('permintaan-dokumen.tambah.store', $this->batch), $this->payload('SMP', [], ['kas' => 'Bendahara']))
            ->assertSessionHasErrors(['items.0.name' => 'Dokumen "kas" sudah ada di bidang Bendahara SMP YPVDP.']);
    }

    public function test_a_past_deadline_must_be_extended_first(): void
    {
        $this->travel(10)->days();
        $this->actingAsVerified($this->auditor);

        $this->get(route('permintaan-dokumen.tambah.create', $this->batch))
            ->assertRedirect(route('permintaan-dokumen.show', $this->batch))
            ->assertInertiaFlash('warning', ExtendRequestBatch::PastDueMessage);
        $this->post(route('permintaan-dokumen.tambah.store', $this->batch), $this->payload('SMP', ['Sarpras']))
            ->assertSessionHasErrors(['units' => ExtendRequestBatch::PastDueMessage]);

        $this->assertFalse($this->room($this->batch)->divisions()->where('name', 'Sarpras')->exists());
    }

    public function test_the_same_addition_from_two_auditors_is_stored_once(): void
    {
        $addition = [['unit_id' => $this->unit('SMP')->id, 'division_ids' => [], 'items' => [
            ['name' => 'Rekening koran', 'description' => null, 'formats' => ['pdf'], 'unit_division_id' => $this->division('SMP', 'Bendahara')->id],
        ]]];
        app(ExtendRequestBatch::class)->handle($this->auditor, $this->batch, $addition);

        // Isian kedua lolos pemeriksaan sebelum yang pertama tersimpan.
        $this->assertThrows(
            fn () => app(ExtendRequestBatch::class)->handle($this->userWithRole(RoleSlug::KepalaSpi), $this->batch, $addition),
            ValidationException::class,
        );

        $this->assertSame(1, $this->room($this->batch)->items()->where('name', 'Rekening koran')->count());
    }

    public function test_form_shows_what_each_unit_already_has(): void
    {
        $this->actingAsVerified($this->auditor)->get(route('permintaan-dokumen.tambah.create', $this->batch))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('PermintaanDokumen/Tambah')
            ->has('units', 4)
            ->has('rooms', 1)
            ->where('rooms.0.unit_id', $this->unit('SMP')->id)
            ->where('rooms.0.divisions.0.name', 'Bendahara'));
    }

    public function test_only_the_team_running_an_open_request_may_add_to_it(): void
    {
        $payload = $this->payload('SMP', ['Sarpras']);
        $statuses = [
            [$this->userWithRole(RoleSlug::DewanPengawas), 403],
            [$this->picOf('SMP', 'Bendahara'), 403],
            [$this->userWithRole(RoleSlug::AuditorSpi), 404],
            [$this->picOf('SD'), 404],
            [$this->userWithRole(RoleSlug::SuperAdmin), 404],
        ];

        foreach ($statuses as [$user, $status]) {
            $this->actingAsVerified($user)->get(route('permintaan-dokumen.tambah.create', $this->batch))->assertStatus($status);
            $this->actingAsVerified($user)->post(route('permintaan-dokumen.tambah.store', $this->batch), $payload)->assertStatus($status);
        }

        $this->batch->forceFill(['assignment_id' => Assignment::factory()->closed()->create()->id])->save();
        $this->actingAsVerified($this->auditor)->post(route('permintaan-dokumen.tambah.store', $this->batch), $payload)->assertForbidden();
        $this->assertSame(1, $this->room($this->batch)->divisions()->count());
    }
}
