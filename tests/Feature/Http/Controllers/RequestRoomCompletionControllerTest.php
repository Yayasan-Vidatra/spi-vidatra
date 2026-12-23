<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\DocumentRequestStatus;
use App\Enums\EscalationStatus;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Models\DocumentRequest;
use App\Models\Escalation;
use App\Models\User;
use App\Notifications\DocumentRequestEscalationResolved;
use App\Notifications\RequestItemEscalationResolved;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\BuildsRequestBatches;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class RequestRoomCompletionControllerTest extends TestCase
{
    use AssertsAuditLog;
    use BuildsRequestBatches;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private User $auditor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeFileDisk();
        Notification::fake();
        $this->auditor = $this->userWithRole(RoleSlug::AuditorSpi);
    }

    private function complete(DocumentRequest $room, ?User $user = null): TestResponse
    {
        return $this->actingAsVerified($user ?? $this->auditor)->post(route('permintaan-dokumen.ruang.selesai', $this->roomRoute($room)));
    }

    public function test_units_without_a_list_are_completed_one_by_one_whatever_their_free_uploads(): void
    {
        $batch = $this->requestBatch($this->auditor, ['SMP' => ['Bendahara'], 'SD' => ['Bendahara']]);
        $smp = $this->room($batch);
        $this->freeUpload($this->divisionFolder($smp, 'Bendahara'), $this->picOf('SMP', 'Bendahara'));
        $this->actingAsVerified($this->auditor)->get(route('permintaan-dokumen.ruang.show', $this->roomRoute($smp)))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('room.can_complete', true));

        $this->complete($smp)->assertInertiaFlash('success', "{$smp->unit->name} ditandai selesai.");

        $this->assertSame(DocumentRequestStatus::Selesai, $smp->fresh()->status);
        $this->assertSame(DocumentRequestStatus::Terbuka, $batch->fresh()->status);
        $this->assertAuditLogged(AuditAction::DocumentRequestCompleted, $smp, null, $this->auditor);

        $this->complete($this->room($batch, 'SD'));
        $this->assertSame(DocumentRequestStatus::Selesai, $batch->fresh()->status);
        // Menandai dua kali tidak menghasilkan catatan kedua.
        $this->complete($smp)->assertForbidden();
    }

    public function test_a_unit_with_unaccepted_documents_in_its_list_cannot_be_marked_complete(): void
    {
        $room = $this->room($this->requestBatch($this->auditor, ['SMP' => ['Bendahara']], ['Laporan kas' => 'Bendahara']));

        $this->complete($room)->assertForbidden();
        $this->assertSame(DocumentRequestStatus::Terbuka, $room->fresh()->status);

        // Semua Diterima tetapi ruangnya terbuka lagi, misalnya karena bidang baru ditambahkan.
        $room->requestedItems()->update(['status' => RequestItemStatus::Diterima]);
        $this->complete($room)->assertRedirect();
        $this->assertSame(DocumentRequestStatus::Selesai, $room->fresh()->status);
    }

    public function test_only_who_conducts_the_request_marks_a_unit_complete(): void
    {
        $room = $this->room($this->requestBatch($this->auditor, ['SMP' => ['Bendahara']]));

        $this->complete($room, $this->picOf('SMP', 'Bendahara'))->assertForbidden();
        $this->complete($room, $this->userWithRole(RoleSlug::DewanPengawas))->assertForbidden();
        $this->complete($room, $this->picOf('SD', 'Bendahara'))->assertNotFound();
        $this->complete($room, $this->userWithRole(RoleSlug::SuperAdmin))->assertNotFound();
        $this->assertSame(DocumentRequestStatus::Terbuka, $room->fresh()->status);
    }

    public function test_completing_a_unit_resolves_its_escalations_and_tells_the_overseers(): void
    {
        $overseer = $this->userWithRole(RoleSlug::DewanPengawas);
        $room = $this->room($this->requestBatch($this->auditor, ['SMP' => ['Bendahara']]));
        $item = $this->freeUpload($this->divisionFolder($room, 'Bendahara'), $this->picOf('SMP', 'Bendahara'))->requestItem;
        $item->forceFill(['status' => RequestItemStatus::PerluPerbaikan])->save();
        Escalation::factory()->create(['subject_type' => $room->getMorphClass(), 'subject_id' => $room->id]);
        Escalation::factory()->create(['subject_type' => $item->getMorphClass(), 'subject_id' => $item->id]);
        $this->actingAsVerified($overseer)->get(route('dasbor'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('escalations.total', 2)
            ->where('escalations.items.0.name', 'Unit belum ditandai selesai')
            ->where('escalations.items.0.hold_label', 'tertahan di unit'));

        $this->complete($room)->assertRedirect();

        $this->assertSame(0, Escalation::query()->where('status', EscalationStatus::Diteruskan)->count());
        $this->assertAuditLogged(AuditAction::RequestItemEscalationResolved, $room);
        Notification::assertSentTo($overseer, DocumentRequestEscalationResolved::class, fn (DocumentRequestEscalationResolved $notification): bool => $notification->toArray($overseer)['message'] === "Eskalasi permintaan selesai. {$room->unit->name} sudah selesai untuk permintaan \"Pemeriksaan kas\".");
        Notification::assertSentTo($overseer, RequestItemEscalationResolved::class, fn (RequestItemEscalationResolved $notification): bool => str_ends_with($notification->toArray($overseer)['message'], 'ditutup karena unitnya sudah selesai.'));
        Notification::assertNotSentTo($this->auditor, DocumentRequestEscalationResolved::class);
    }
}
