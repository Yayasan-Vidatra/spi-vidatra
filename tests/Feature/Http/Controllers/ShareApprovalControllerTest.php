<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Enums\ShareStatus;
use App\Models\File;
use App\Models\Share;
use App\Models\User;
use App\Notifications\ShareUpdated;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class ShareApprovalControllerTest extends TestCase
{
    use AssertsAuditLog;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private function chair(): User
    {
        return User::factory()->withRole(RoleSlug::DewanPengawas, isChair: true)->withTwoFactor()->acceptedConfidentiality()->create();
    }

    private function codeFor(User $user): string
    {
        return (new Google2FA)->getCurrentOtp($user->two_factor_secret);
    }

    /**
     * A pending share of a confidential file from the head of SPI to a Pengurus Yayasan.
     */
    private function pendingShare(?User $sharer = null, ?User $recipient = null): Share
    {
        return Share::factory()
            ->of(File::factory()->confidential()->withVersion()->create())
            ->toUser($recipient ?? $this->userWithRole(RoleSlug::PengurusYayasan))
            ->pending()
            ->create(['shared_by' => ($sharer ?? $this->userWithRole(RoleSlug::KepalaSpi))->id]);
    }

    public function test_pending_confidential_share_notifies_every_oversight_member_except_the_sharer(): void
    {
        Notification::fake();
        $chair = $this->chair();
        $member = $this->userWithRole(RoleSlug::DewanPengawas);
        $pengurus = $this->userWithRole(RoleSlug::PengurusYayasan);
        $file = File::factory()->confidential()->withVersion()->create();

        $this->actingAsVerified($member)->post(route('berkas.bagikan', $file), [
            'recipient_type' => 'pengguna',
            'recipient_user_id' => $pengurus->id,
            'permission' => 'baca',
            'expires_on' => now(config('app.business_timezone'))->addWeek()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertSame(ShareStatus::Menunggu, Share::query()->sole()->status);
        Notification::assertSentTo($chair, ShareUpdated::class);
        Notification::assertNotSentTo([$member, $pengurus], ShareUpdated::class);
    }

    public function test_queue_lists_pending_shares_and_who_may_decide_them(): void
    {
        $chair = $this->chair();
        $ownRequest = $this->pendingShare(sharer: $chair);
        $otherRequest = $this->pendingShare();
        Share::factory()->pending()->expiresOn(now(config('app.business_timezone'))->subDay()->toDateString())->create();
        Share::factory()->create();

        $response = $this->actingAsVerified($chair)->get(route('persetujuan.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Persetujuan/Index')
            ->has('shares', 2)
            ->where('shares.0.id', $ownRequest->id)
            ->where('shares.0.can_decide', false)
            ->where('shares.1.id', $otherRequest->id)
            ->where('shares.1.can_decide', true)
            ->where('shares.1.needs_substitute_reason', false));
    }

    #[DataProvider('rolesWithoutApprovals')]
    public function test_only_dewan_pengawas_opens_the_queue(RoleSlug $roleSlug): void
    {
        $this->actingAsVerified($this->userWithRole($roleSlug))->get(route('persetujuan.index'))->assertForbidden();
    }

    /**
     * @return array<string, array{RoleSlug}>
     */
    public static function rolesWithoutApprovals(): array
    {
        return [
            'kepala spi' => [RoleSlug::KepalaSpi],
            'auditor spi' => [RoleSlug::AuditorSpi],
            'super admin' => [RoleSlug::SuperAdmin],
            'pengurus yayasan' => [RoleSlug::PengurusYayasan],
        ];
    }

    public function test_chair_approves_with_a_2fa_code_and_the_recipient_gets_access(): void
    {
        Notification::fake();
        $chair = $this->chair();
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $pengurus = $this->userWithRole(RoleSlug::PengurusYayasan);
        $share = $this->pendingShare($headOfSpi, $pengurus);

        $response = $this->actingAsVerified($chair)->post(route('persetujuan.berbagi.store', $share), [
            'decision' => 'setujui',
            'code' => $this->codeFor($chair),
        ]);

        $response->assertRedirect(route('persetujuan.index'));
        $share->refresh();
        $this->assertSame(ShareStatus::Aktif, $share->status);
        $this->assertSame($chair->id, $share->decided_by);
        $this->assertNotNull($share->decided_at);
        $log = $this->assertAuditLogged(AuditAction::ShareApproved, $share, user: $chair);
        $this->assertFalse($log->properties['by_substitute']);
        Notification::assertSentTo($pengurus, ShareUpdated::class);
        Notification::assertSentTo($headOfSpi, ShareUpdated::class, fn (ShareUpdated $notification): bool => $notification->action === AuditAction::ShareApproved);
    }

    public function test_wrong_2fa_code_leaves_the_request_pending(): void
    {
        $chair = $this->chair();
        $share = $this->pendingShare();

        $response = $this->actingAsVerified($chair)->post(route('persetujuan.berbagi.store', $share), [
            'decision' => 'setujui',
            'code' => '000000',
        ]);

        $response->assertSessionHasErrors(['code' => 'Kode tidak valid.']);
        $this->assertSame(ShareStatus::Menunggu, $share->fresh()->status);
    }

    public function test_rejection_requires_a_reason_which_reaches_the_sharer(): void
    {
        Notification::fake();
        $chair = $this->chair();
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $share = $this->pendingShare($headOfSpi);

        $this->actingAsVerified($chair)->post(route('persetujuan.berbagi.store', $share), [
            'decision' => 'tolak',
            'code' => $this->codeFor($chair),
        ])->assertSessionHasErrors(['reason' => 'Alasan penolakan wajib diisi.']);

        $this->travel(1)->minutes();
        $this->actingAsVerified($chair)->post(route('persetujuan.berbagi.store', $share), [
            'decision' => 'tolak',
            'code' => $this->codeFor($chair),
            'reason' => 'Cukup ringkasan temuan.',
        ])->assertSessionHasNoErrors();

        $this->assertSame(ShareStatus::Ditolak, $share->fresh()->status);
        $this->assertSame('Cukup ringkasan temuan.', $share->fresh()->decision_reason);
        $this->assertAuditLogged(AuditAction::ShareRejected, $share, user: $chair);
        Notification::assertSentTo($headOfSpi, ShareUpdated::class, fn (ShareUpdated $notification): bool => str_ends_with($notification->message, 'Alasan: Cukup ringkasan temuan.'));
    }

    public function test_member_deciding_for_an_uninvolved_chair_must_give_a_reason_and_the_chair_is_told(): void
    {
        Notification::fake();
        $chair = $this->chair();
        $member = $this->userWithRole(RoleSlug::DewanPengawas);
        $share = $this->pendingShare();

        $this->actingAsVerified($member)->post(route('persetujuan.berbagi.store', $share), [
            'decision' => 'setujui',
            'code' => $this->codeFor($member),
        ])->assertSessionHasErrors('reason');

        $this->travel(1)->minutes();
        $this->actingAsVerified($member)->post(route('persetujuan.berbagi.store', $share), [
            'decision' => 'setujui',
            'code' => $this->codeFor($member),
            'reason' => 'Ketua sedang dinas luar.',
        ])->assertSessionHasNoErrors();

        $this->assertSame(ShareStatus::Aktif, $share->fresh()->status);
        $this->assertTrue($this->assertAuditLogged(AuditAction::ShareApproved, $share, user: $member)->properties['by_substitute']);
        Notification::assertSentTo($chair, ShareUpdated::class, fn (ShareUpdated $notification): bool => str_starts_with($notification->message, 'Sebagai pengganti Ketua:'));
    }

    public function test_member_decides_the_chairs_own_request_without_a_substitute_reason(): void
    {
        $chair = $this->chair();
        $member = $this->userWithRole(RoleSlug::DewanPengawas);
        $share = $this->pendingShare(sharer: $chair);

        $this->actingAsVerified($member)->post(route('persetujuan.berbagi.store', $share), [
            'decision' => 'setujui',
            'code' => $this->codeFor($member),
        ])->assertSessionHasNoErrors();

        $this->assertSame(ShareStatus::Aktif, $share->fresh()->status);
        $this->assertFalse($this->assertAuditLogged(AuditAction::ShareApproved, $share)->properties['by_substitute']);
    }

    public function test_sharer_cannot_decide_their_own_request(): void
    {
        $chair = $this->chair();
        $share = $this->pendingShare(sharer: $chair);

        $this->actingAsVerified($chair)->post(route('persetujuan.berbagi.store', $share), [
            'decision' => 'setujui',
            'code' => $this->codeFor($chair),
        ])->assertForbidden();

        $this->assertSame(ShareStatus::Menunggu, $share->fresh()->status);
    }

    public function test_decided_or_expired_requests_cannot_be_decided(): void
    {
        $chair = $this->chair();
        $active = Share::factory()->create();
        $expired = $this->pendingShare();
        $expired->forceFill(['expires_on' => now(config('app.business_timezone'))->subDay()->toDateString()])->save();

        foreach ([$active, $expired] as $share) {
            $this->actingAsVerified($chair)->post(route('persetujuan.berbagi.store', $share), [
                'decision' => 'setujui',
                'code' => $this->codeFor($chair),
            ])->assertForbidden();
        }
    }

    public function test_head_of_spi_cannot_approve(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $share = $this->pendingShare();

        $this->actingAsVerified($headOfSpi)->post(route('persetujuan.berbagi.store', $share), [
            'decision' => 'setujui',
            'code' => $this->codeFor($headOfSpi),
        ])->assertForbidden();
    }

    public function test_approval_notification_links_oversight_members_to_the_queue(): void
    {
        $chair = $this->chair();
        $chair->notify(new ShareUpdated($this->pendingShare(), AuditAction::ShareCreated, 'Menunggu.'));

        $this->actingAsVerified($chair)->get(route('notifikasi.buka', $chair->notifications()->sole()))
            ->assertRedirect(route('persetujuan.index'));
    }
}
