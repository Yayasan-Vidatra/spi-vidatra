<?php

namespace Tests\Feature\Http\Controllers;

use App\Actions\ReopenAssignment;
use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Enums\ShareStatus;
use App\Models\ApprovalRequest;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\File;
use App\Models\Folder;
use App\Models\Share;
use App\Models\User;
use App\Notifications\ApprovalRequestUpdated;
use App\Notifications\AssignmentStatusChanged;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class AssignmentClosureControllerTest extends TestCase
{
    use AssertsAuditLog;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    public function test_kepala_spi_closes_assignment_locking_every_folder_and_dewan_pengawas_is_notified(): void
    {
        Notification::fake();
        $this->freezeTime();
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);
        $inactiveDewanPengawas = User::factory()->withRole(RoleSlug::DewanPengawas)->inactive()->create();
        $assignment = Assignment::factory()->create();
        $standardFolder = Folder::factory()->for($assignment)->standard()->create();
        $subfolder = Folder::factory()->childOf($standardFolder)->create();

        $response = $this->actingAsVerified($headOfSpi)->post(route('penugasan.penutupan.store', $assignment));

        $response->assertRedirect(route('penugasan.show', $assignment));
        $assignment->refresh();
        $this->assertSame('ditutup', $assignment->status->value);
        $this->assertSame(now()->toDateTimeString(), $assignment->closed_at->toDateTimeString());
        $this->assertSame($headOfSpi->id, $assignment->closed_by);
        $this->assertTrue($standardFolder->fresh()->is_locked);
        $this->assertTrue($subfolder->fresh()->is_locked);
        $this->assertAuditLogged(AuditAction::AssignmentClosed, $assignment, ['code' => $assignment->code], $headOfSpi);
        Notification::assertSentTo($dewanPengawas, AssignmentStatusChanged::class, fn (AssignmentStatusChanged $notification): bool => $notification->action === AuditAction::AssignmentClosed
            && $notification->toArray($dewanPengawas)['message'] === "{$headOfSpi->name} menutup penugasan {$assignment->code}. Semua foldernya kini baca saja.");
        Notification::assertNotSentTo([$headOfSpi, $inactiveDewanPengawas], AssignmentStatusChanged::class);
    }

    public function test_closed_assignment_moves_to_the_archive_tab(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $assignment = Assignment::factory()->create();
        $this->actingAsVerified($headOfSpi)->post(route('penugasan.penutupan.store', $assignment));

        $activeTab = $this->actingAsVerified($headOfSpi)->get(route('penugasan.index'));
        $archiveTab = $this->actingAsVerified($headOfSpi)->get(route('penugasan.index', ['tab' => 'arsip']));

        $activeTab->assertInertia(fn (Assert $page) => $page->has('assignments', 0));
        $archiveTab->assertInertia(fn (Assert $page) => $page->has('assignments', 1)->where('assignments.0.id', $assignment->id));
    }

    public function test_closed_assignment_stays_readable_for_its_auditor(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->closed()->withAuditor($auditor)->create();
        Folder::factory()->for($assignment)->locked()->create();

        $response = $this->actingAsVerified($auditor)->get(route('penugasan.show', $assignment));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('assignment.status', 'ditutup')
            ->where('folders.0.can.createSubfolder', false)
            ->where('folders.0.can.changeLabel', false));
    }

    /**
     * @return array<string, array{RoleSlug}>
     */
    public static function rolesThatCannotClose(): array
    {
        return [
            'auditor spi' => [RoleSlug::AuditorSpi],
            'dewan pengawas' => [RoleSlug::DewanPengawas],
        ];
    }

    #[DataProvider('rolesThatCannotClose')]
    public function test_forbids_roles_other_than_kepala_spi_from_closing_an_assignment(RoleSlug $roleSlug): void
    {
        $user = $this->userWithRole($roleSlug);
        $assignment = Assignment::factory()->withAuditor($user)->create();

        $response = $this->actingAsVerified($user)->post(route('penugasan.penutupan.store', $assignment));

        $response->assertForbidden();
        $this->assertSame('aktif', $assignment->fresh()->status->value);
        $this->assertDatabaseMissing('audit_logs', ['action' => AuditAction::AssignmentClosed->value]);
    }

    public function test_kepala_spi_requests_reopening_with_a_reason_and_the_assignment_stays_locked_until_approved(): void
    {
        Notification::fake();
        $headOfSpi = User::factory()->withRole(RoleSlug::KepalaSpi)->withRole(RoleSlug::AuditorSpi)->withTwoFactor()->acceptedConfidentiality()->create();
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);
        $assignment = Assignment::factory()->closed()->create();
        $folder = Folder::factory()->for($assignment)->locked()->create();

        $response = $this->actingAsVerified($headOfSpi)->delete(route('penugasan.penutupan.destroy', $assignment), [
            'reason' => 'Ada bukti tambahan dari unit.',
        ]);

        $response->assertRedirect(route('penugasan.show', $assignment));
        $approvalRequest = ApprovalRequest::query()->sole();
        $this->assertSame(ApprovalType::BukaKunciPenugasan, $approvalRequest->type);
        $this->assertTrue($approvalRequest->subject->is($assignment));
        $this->assertSame('ditutup', $assignment->fresh()->status->value);
        $this->assertTrue($folder->fresh()->is_locked);
        Notification::assertSentTo($dewanPengawas, ApprovalRequestUpdated::class);
        $this->actingAsVerified($headOfSpi)->get(route('penugasan.show', $assignment))
            ->assertInertia(fn (Assert $page) => $page->where('assignment.reopen_request_pending', true));
    }

    public function test_approved_reopening_unlocks_the_assignment_and_tells_kepala_spi(): void
    {
        Notification::fake();
        $chair = User::factory()->withRole(RoleSlug::DewanPengawas, isChair: true)->withTwoFactor()->acceptedConfidentiality()->create();
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $assignment = Assignment::factory()->closed()->create();
        $folder = Folder::factory()->for($assignment)->locked()->create();
        $approvalRequest = ApprovalRequest::factory()->about($assignment)->ofType(ApprovalType::BukaKunciPenugasan)
            ->create(['requested_by' => $headOfSpi->id, 'reason' => 'Ada bukti tambahan dari unit.']);

        $this->actingAsVerified($chair)->post(route('persetujuan.pengajuan.store', $approvalRequest), [
            'decision' => 'setujui',
            'code' => (new Google2FA)->getCurrentOtp($chair->two_factor_secret),
        ])->assertSessionHasNoErrors();

        $assignment->refresh();
        $this->assertSame('aktif', $assignment->status->value);
        $this->assertNull($assignment->closed_at);
        $this->assertFalse($folder->fresh()->is_locked);
        $this->assertAuditLogged(AuditAction::AssignmentReopened, $assignment, ['code' => $assignment->code, 'reason' => 'Ada bukti tambahan dari unit.'], $chair);
        Notification::assertSentTo($headOfSpi, AssignmentStatusChanged::class, fn (AssignmentStatusChanged $notification): bool => $notification->toArray($headOfSpi)['message']
            === "{$chair->name} membuka kembali penugasan {$assignment->code}. Alasan: Ada bukti tambahan dari unit.");
    }

    public function test_reopening_request_requires_a_reason(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $assignment = Assignment::factory()->closed()->create();

        $response = $this->actingAsVerified($headOfSpi)
            ->from(route('penugasan.show', $assignment))
            ->delete(route('penugasan.penutupan.destroy', $assignment), ['reason' => '  ']);

        $response->assertSessionHasErrors(['reason' => 'Alasan mengajukan buka kembali penugasan wajib diisi.']);
        $this->assertDatabaseCount('approval_requests', 0);
    }

    /**
     * @return array<string, array{RoleSlug}>
     */
    public static function rolesThatCannotRequestReopening(): array
    {
        return [
            'auditor spi' => [RoleSlug::AuditorSpi],
            'dewan pengawas' => [RoleSlug::DewanPengawas],
        ];
    }

    #[DataProvider('rolesThatCannotRequestReopening')]
    public function test_only_kepala_spi_requests_reopening(RoleSlug $roleSlug): void
    {
        $user = $this->userWithRole($roleSlug);
        $assignment = Assignment::factory()->closed()->withAuditor($user)->create();

        $response = $this->actingAsVerified($user)->delete(route('penugasan.penutupan.destroy', $assignment), ['reason' => 'Alasan']);

        $response->assertForbidden();
        $this->assertDatabaseCount('approval_requests', 0);
    }

    public function test_closing_an_already_closed_assignment_is_forbidden(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $assignment = Assignment::factory()->closed()->create();

        $response = $this->actingAsVerified($headOfSpi)->post(route('penugasan.penutupan.store', $assignment));

        $response->assertForbidden();
    }

    public function test_closed_assignment_rejects_folder_and_member_changes(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->closed()->withAuditor($auditor)->create();
        $folder = Folder::factory()->for($assignment)->locked()->create(['name' => 'Kertas Kerja']);
        $member = $assignment->members()->sole();

        $this->actingAsVerified($headOfSpi)
            ->post(route('penugasan.folder.store', $assignment), ['parent_id' => $folder->id, 'name' => 'Baru'])
            ->assertForbidden();
        $this->actingAsVerified($headOfSpi)
            ->patch(route('penugasan.folder.update', [$assignment, $folder]), ['name' => 'Diubah'])
            ->assertForbidden();
        $this->actingAsVerified($headOfSpi)
            ->post(route('penugasan.folder.arsip.store', [$assignment, $folder]))
            ->assertForbidden();
        $this->actingAsVerified($headOfSpi)
            ->delete(route('penugasan.auditor.destroy', [$assignment, $member]))
            ->assertForbidden();

        $this->assertSame('Kertas Kerja', $folder->fresh()->name);
        $this->assertNull($folder->fresh()->archived_at);
        $this->assertModelExists($member);
        $this->assertSame(1, $assignment->folders()->count());
    }

    public function test_failure_while_writing_the_audit_log_keeps_the_assignment_open(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $assignment = Assignment::factory()->create();
        $folder = Folder::factory()->for($assignment)->create();
        AuditLog::creating(fn () => throw new RuntimeException('Gagal menulis log.'));

        $response = $this->actingAsVerified($headOfSpi)->post(route('penugasan.penutupan.store', $assignment));

        $response->assertServerError();
        $this->assertSame('aktif', $assignment->fresh()->status->value);
        $this->assertFalse($folder->fresh()->is_locked);
    }

    public function test_closing_revokes_guest_reviewer_shares_but_keeps_other_shares(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $guest = $this->userWithRole(RoleSlug::PeninjauTamu);
        $assignment = Assignment::factory()->create();
        $folder = Folder::factory()->for($assignment)->create();
        $file = File::factory()->for($folder)->withVersion()->create();
        $guestFolderShare = Share::factory()->of($folder)->toUser($guest)->create();
        $guestFileShare = Share::factory()->of($file)->toUser($guest)->pending()->create();
        $pengurusShare = Share::factory()->of($file)->toUser($this->userWithRole(RoleSlug::PengurusYayasan))->create();
        $otherAssignmentGuestShare = Share::factory()->toUser($guest)->create();

        $this->actingAsVerified($headOfSpi)->post(route('penugasan.penutupan.store', $assignment));

        $this->assertSame(ShareStatus::Dicabut, $guestFolderShare->fresh()->status);
        $this->assertSame($headOfSpi->id, $guestFolderShare->fresh()->ended_by);
        $this->assertSame(ShareStatus::Dicabut, $guestFileShare->fresh()->status);
        $this->assertSame(ShareStatus::Aktif, $pengurusShare->fresh()->status);
        $this->assertSame(ShareStatus::Aktif, $otherAssignmentGuestShare->fresh()->status);
        $this->assertSame('penugasan_ditutup', $this->assertAuditLogged(AuditAction::ShareRevoked, $guestFolderShare, user: $headOfSpi)->properties['reason']);
    }

    public function test_reopening_does_not_restore_revoked_guest_reviewer_shares(): void
    {
        $guest = $this->userWithRole(RoleSlug::PeninjauTamu);
        $assignment = Assignment::factory()->create();
        $share = Share::factory()->of(Folder::factory()->for($assignment)->create())->toUser($guest)->create();
        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi))->post(route('penugasan.penutupan.store', $assignment));

        app(ReopenAssignment::class)->handle($assignment->fresh(), $this->userWithRole(RoleSlug::DewanPengawas), 'Perlu revisi');

        $this->assertSame(ShareStatus::Dicabut, $share->fresh()->status);
    }
}
