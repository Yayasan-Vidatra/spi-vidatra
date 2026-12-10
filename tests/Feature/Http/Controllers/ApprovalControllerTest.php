<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\ApprovalRequest;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\ApprovalRequestUpdated;
use App\Notifications\SensitiveActionAlert;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Keputusan pengajuan perubahan akun di H-09 (US-22, UC-15, P3).
 */
class ApprovalControllerTest extends TestCase
{
    use AssertsAuditLog;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private function chair(): User
    {
        return User::factory()->withRole(RoleSlug::DewanPengawas, isChair: true)->withTwoFactor()->acceptedConfidentiality()->create();
    }

    private function decide(User $decider, ApprovalRequest $approvalRequest, string $decision = 'setujui', ?string $reason = null): TestResponse
    {
        return $this->actingAsVerified($decider)->post(route('persetujuan.pengajuan.store', $approvalRequest), array_filter([
            'decision' => $decision,
            'code' => (new Google2FA)->getCurrentOtp($decider->two_factor_secret),
            'reason' => $reason,
        ]));
    }

    private function startSessionFor(User $user): void
    {
        DB::table('sessions')->insert(['id' => 'sesi-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    }

    public function test_queue_lists_pending_account_requests_with_their_details(): void
    {
        $chair = $this->chair();
        $user = $this->userWithRole(RoleSlug::AuditorSpi);
        $pending = ApprovalRequest::factory()->about($user)->roleChange([RoleSlug::KepalaSpi, RoleSlug::AuditorSpi])->create();
        ApprovalRequest::factory()->create(['expires_at' => now()->subMinute()]);
        ApprovalRequest::factory()->create(['status' => ApprovalStatus::Ditolak]);

        $this->actingAsVerified($chair)->get(route('persetujuan.index'))->assertInertia(fn (Assert $page) => $page
            ->has('requests', 1)
            ->where('requests.0.id', $pending->id)
            ->where('requests.0.summary', "Perubahan peran untuk {$user->name} ({$user->email}): Kepala SPI + Auditor SPI")
            ->where('requests.0.can_decide', true)
            ->where('requests.0.needs_substitute_reason', false));
    }

    public function test_chair_approves_head_of_spi_roles_which_take_effect_immediately(): void
    {
        Notification::fake();
        $chair = $this->chair();
        $user = $this->userWithRole(RoleSlug::AuditorSpi);
        $approvalRequest = ApprovalRequest::factory()->about($user)->roleChange([RoleSlug::KepalaSpi, RoleSlug::AuditorSpi])->create();

        $this->decide($chair, $approvalRequest)->assertRedirect(route('persetujuan.index'));

        $user->refresh();
        $this->assertTrue($user->hasRole(RoleSlug::KepalaSpi) && $user->hasRole(RoleSlug::AuditorSpi));
        $this->assertSame(ApprovalStatus::Disetujui, $approvalRequest->fresh()->status);
        $this->assertAuditLogged(AuditAction::AccountRolesChanged, $user, ['from' => 'auditor-spi', 'to' => 'kepala-spi+auditor-spi', 'unit_id' => null, 'removed_notifications' => 0], $chair);
        $this->assertFalse($this->assertAuditLogged(AuditAction::ApprovalApproved, $approvalRequest, user: $chair)->properties['by_substitute']);
        Notification::assertSentTo($approvalRequest->requester, ApprovalRequestUpdated::class);
        Notification::assertSentTo($user, SensitiveActionAlert::class);
    }

    public function test_notifications_name_the_new_roles_and_unit_instead_of_slugs(): void
    {
        Notification::fake();
        $chair = $this->chair();
        $unit = Unit::factory()->create(['name' => 'SMP YPVDP']);
        $user = User::factory()->create(['name' => 'Rina', 'email' => 'rina@vidatra.sch.id']);
        $approvalRequest = ApprovalRequest::factory()->about($user)->roleChange([RoleSlug::PicUnit], unitId: $unit->id)->create();

        $this->decide($chair, $approvalRequest)->assertSessionHasNoErrors();

        Notification::assertSentTo($approvalRequest->requester, ApprovalRequestUpdated::class, fn (ApprovalRequestUpdated $notification): bool => str_contains($notification->message, 'Perubahan peran untuk Rina (rina@vidatra.sch.id): PIC Unit, unit SMP YPVDP.'));
        Notification::assertSentTo($chair, SensitiveActionAlert::class, fn (SensitiveActionAlert $alert): bool => str_contains($alert->toMail($chair)->subject, 'PIC Unit, unit SMP YPVDP'));
        $this->assertSame($unit->id, $user->fresh()->unit_id);
    }

    public function test_approval_rechecks_the_role_combination(): void
    {
        $chair = $this->chair();
        $approvalRequest = ApprovalRequest::factory()->roleChange([RoleSlug::SuperAdmin, RoleSlug::AuditorSpi])->create();

        $this->decide($chair, $approvalRequest)->assertSessionHasErrors('decision');

        $this->assertSame(ApprovalStatus::Menunggu, $approvalRequest->fresh()->status);
    }

    public function test_new_chair_replaces_the_current_one(): void
    {
        $chair = $this->chair();
        $member = $this->userWithRole(RoleSlug::DewanPengawas);
        $approvalRequest = ApprovalRequest::factory()->about($member)->roleChange([RoleSlug::DewanPengawas], isChair: true)->create();

        $this->decide($chair, $approvalRequest)->assertSessionHasNoErrors();

        $this->assertTrue($member->fresh()->isOversightChair());
        $this->assertFalse($chair->fresh()->isOversightChair());
    }

    public function test_request_about_the_chair_is_decided_by_another_member_without_a_substitute_reason(): void
    {
        $chair = $this->chair();
        $member = $this->userWithRole(RoleSlug::DewanPengawas);
        $approvalRequest = ApprovalRequest::factory()->about($chair)->create();

        $this->decide($chair, $approvalRequest)->assertForbidden();
        $this->decide($member, $approvalRequest)->assertSessionHasNoErrors();

        $this->assertNull($chair->fresh()->two_factor_secret);
    }

    public function test_member_deciding_for_an_uninvolved_chair_must_give_a_reason_and_the_chair_is_told(): void
    {
        Notification::fake();
        $chair = $this->chair();
        $member = $this->userWithRole(RoleSlug::DewanPengawas);
        $approvalRequest = ApprovalRequest::factory()->about($this->userWithRole(RoleSlug::AuditorSpi))->create();

        $this->decide($member, $approvalRequest)->assertSessionHasErrors('reason');
        $this->travel(1)->minutes();
        $this->decide($member, $approvalRequest, reason: 'Ketua cuti.')->assertSessionHasNoErrors();

        $this->assertTrue($this->assertAuditLogged(AuditAction::ApprovalApproved, $approvalRequest)->properties['by_substitute']);
        Notification::assertSentTo($chair, ApprovalRequestUpdated::class, fn (ApprovalRequestUpdated $notification): bool => str_starts_with($notification->message, 'Sebagai pengganti Ketua:'));
    }

    public function test_reset_2fa_clears_the_secret_and_ends_every_session(): void
    {
        $chair = $this->chair();
        $user = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->startSessionFor($user);
        $approvalRequest = ApprovalRequest::factory()->about($user)->create();

        $this->decide($chair, $approvalRequest)->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertAuditLogged(AuditAction::TwoFactorReset, $user, ['ended_sessions' => 1, 'approval_request_id' => $approvalRequest->id], $chair);
    }

    public function test_deactivation_removes_roles_and_sessions_and_role_change_reactivates(): void
    {
        $chair = $this->chair();
        $user = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->startSessionFor($user);

        $this->decide($chair, ApprovalRequest::factory()->about($user)->ofType(ApprovalType::NonaktifkanAkun)->create())->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertFalse($user->is_active);
        $this->assertCount(0, $user->roles);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);

        // Kode 2FA yang sama tidak bisa dipakai dua kali (Google2FA memakai jam sistem, bukan waktu Carbon).
        $chair->forceFill(['two_factor_last_used_timestep' => null])->save();
        $this->decide($chair, ApprovalRequest::factory()->about($user)->roleChange([RoleSlug::AuditorSpi])->create())->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->is_active);
        $this->assertTrue($user->fresh()->hasRole(RoleSlug::AuditorSpi));
    }

    public function test_deactivating_the_last_super_admin_is_refused_at_approval(): void
    {
        $chair = $this->chair();
        $superAdmin = $this->userWithRole(RoleSlug::SuperAdmin);
        $approvalRequest = ApprovalRequest::factory()->about($superAdmin)->ofType(ApprovalType::NonaktifkanAkun)->create(['requested_by' => $superAdmin->id]);

        $this->decide($chair, $approvalRequest)->assertSessionHasErrors('decision');

        $this->assertTrue($superAdmin->fresh()->is_active);
    }

    public function test_owner_of_the_account_and_expired_requests_cannot_be_decided(): void
    {
        $chair = $this->chair();
        $member = $this->userWithRole(RoleSlug::DewanPengawas);
        $aboutMember = ApprovalRequest::factory()->about($member)->create();
        $expired = ApprovalRequest::factory()->create(['expires_at' => now()->subMinute()]);

        $this->decide($member, $aboutMember)->assertForbidden();
        $this->decide($chair, $expired)->assertForbidden();
        $this->decide($this->userWithRole(RoleSlug::KepalaSpi), ApprovalRequest::factory()->create())->assertForbidden();
    }

    public function test_rejection_requires_a_reason_and_changes_nothing(): void
    {
        $chair = $this->chair();
        $user = $this->userWithRole(RoleSlug::AuditorSpi);
        $approvalRequest = ApprovalRequest::factory()->about($user)->create();

        $this->decide($chair, $approvalRequest, 'tolak')->assertSessionHasErrors(['reason' => 'Alasan penolakan wajib diisi.']);
        $this->travel(1)->minutes();
        $this->decide($chair, $approvalRequest, 'tolak', 'Ajukan setelah verifikasi identitas.')->assertSessionHasNoErrors();

        $this->assertSame(ApprovalStatus::Ditolak, $approvalRequest->fresh()->status);
        $this->assertNotNull($user->fresh()->two_factor_secret);
    }
}
