<?php

namespace Tests\Feature\Http\Controllers;

use App\Actions\ReopenAssignment;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Http\Middleware\ApplyActiveRole;
use App\Http\Middleware\EnsureTwoFactorIsVerified;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\File;
use App\Models\Folder;
use App\Models\Role;
use App\Models\Share;
use App\Models\User;
use App\Notifications\AssignmentStatusChanged;
use App\Notifications\ShareUpdated;
use App\Services\AuditChainVerifier;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithGoogleLogin;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * H-20 Pilih Peran dan hak akses menurut peran aktif (US-55 sampai US-57).
 */
class ActiveRoleControllerTest extends TestCase
{
    use AssertsAuditLog;
    use InteractsWithGoogleLogin;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    public function test_a_holder_of_two_roles_chooses_one_before_any_other_page_opens(): void
    {
        $user = $this->internalAuditor();
        $assignment = Assignment::factory()->create();

        $this->actingAsVerified($user)->get(route('penugasan.show', $assignment))->assertRedirect(route('peran.show'));
        $this->get(route('peran.show'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Keamanan/PilihPeran')
            ->where('auth.user', null)
            ->where('auth.can', [])
            ->where('roles', [
                ['slug' => 'kepala-spi', 'name' => 'Kepala SPI', 'is_active' => false],
                ['slug' => 'auditor-spi', 'name' => 'Auditor SPI', 'is_active' => false],
            ]));

        // Pilihan pertama melanjutkan ke halaman yang dituju.
        $this->post(route('peran.store'), ['role' => 'kepala-spi'])->assertRedirect(route('penugasan.show', $assignment));
        $this->get(route('penugasan.show', $assignment))->assertOk();
    }

    public function test_the_choice_comes_after_two_factor_and_the_confidentiality_statement(): void
    {
        $user = $this->internalAuditor();
        $this->actingAs($user)->get(route('peran.show'))->assertRedirect(route('dua-faktor.verifikasi'));
        $this->post(route('peran.store'), ['role' => 'kepala-spi'])->assertRedirect(route('dua-faktor.verifikasi'));

        $user->confidentialityAcceptances()->delete();
        $this->actingAsVerified($user)->get(route('peran.show'))->assertRedirect(route('kerahasiaan.show'));
        $this->assertNull(session(ApplyActiveRole::SessionKey));
    }

    public function test_an_account_with_one_role_goes_straight_to_the_dashboard(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);

        $this->actingAsVerified($auditor)->get(route('dasbor'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.user.role', 'Auditor SPI')
            ->where('auth.user.roles', []));
        $this->get(route('peran.show'))->assertRedirect(route('dasbor'));
        $this->post(route('peran.store'), ['role' => 'auditor-spi'])->assertForbidden();
    }

    public function test_only_a_held_role_can_be_chosen(): void
    {
        $this->actingAsVerified($this->internalAuditor())
            ->post(route('peran.store'), ['role' => 'dewan-pengawas'])
            ->assertSessionHasErrors(['role' => 'Pilih salah satu peran Anda.']);
        $this->post(route('peran.store'))->assertSessionHasErrors('role');

        $this->assertNull(session(ApplyActiveRole::SessionKey));
        $this->assertDatabaseMissing('audit_logs', ['action' => AuditAction::ActiveRoleChosen->value]);
    }

    public function test_a_role_put_in_the_session_without_being_held_does_not_apply(): void
    {
        $this->actingAsRole($this->internalAuditor(), RoleSlug::DewanPengawas)->get(route('persetujuan.index'))->assertRedirect(route('peran.show'));
        $this->actingAsRole($this->userWithRole(RoleSlug::PicUnit), RoleSlug::KepalaSpi)->get(route('penugasan.index'))->assertForbidden();
    }

    public function test_switching_changes_menu_and_access_at_once_and_returns_to_the_dashboard(): void
    {
        $user = $this->internalAuditor();
        $own = Assignment::factory()->withAuditor($user)->create();
        $other = Assignment::factory()->create();

        $this->actingAsRole($user, RoleSlug::KepalaSpi)->get(route('penugasan.create'))->assertOk();
        $this->get(route('penugasan.show', $other))->assertOk();

        $this->post(route('peran.store'), ['role' => 'auditor-spi'])->assertRedirect(route('dasbor'))->assertInertiaFlash('success', 'Anda sekarang bekerja sebagai Auditor SPI.');

        $this->get(route('dasbor'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.user.role', 'Auditor SPI')
            ->where('auth.user.roles.0.is_active', false)
            ->where('auth.user.roles.1.is_active', true)
            ->has('assignments', 1)
            ->has('awaitingReview')
            ->missing('followUps'));
        $this->get(route('penugasan.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('assignments', fn ($assignments): bool => collect($assignments)->pluck('id')->all() === [$own->id]));
        $this->get(route('penugasan.show', $own))->assertOk();
        $this->get(route('penugasan.show', $other))->assertForbidden();
        $this->get(route('penugasan.create'))->assertForbidden();
        $this->post(route('penugasan.penutupan.store', $own))->assertForbidden();

        $this->post(route('peran.store'), ['role' => 'kepala-spi'])->assertRedirect(route('dasbor'));
        $this->get(route('penugasan.show', $other))->assertOk();
    }

    /**
     * Isi Rahasia, pencarian, unduhan, dan log ikut peran aktif, juga lewat alamat langsung.
     */
    public function test_as_auditor_everything_outside_the_own_assignments_is_closed(): void
    {
        $user = $this->internalAuditor();
        $own = Assignment::factory()->withAuditor($user)->create();
        $other = Assignment::factory()->create();
        $ownFile = File::factory()->for(Folder::factory()->for($own))->withVersion()->create(['original_name' => 'Kas milik sendiri.pdf']);
        $otherFile = File::factory()->for(Folder::factory()->for($other))->withVersion()->create(['original_name' => 'Kas orang lain.pdf']);
        $confidential = File::factory()->for(Folder::factory()->for($own)->confidential())->withVersion()->create(['original_name' => 'Kas rahasia.pdf']);

        $this->actingAsRole($user, RoleSlug::KepalaSpi);
        foreach ([$ownFile, $otherFile, $confidential] as $file) {
            $this->get(route('berkas.show', $file))->assertOk();
        }

        $this->actingAsRole($user, RoleSlug::AuditorSpi);
        $this->get(route('berkas.show', $ownFile))->assertOk();
        foreach ([$otherFile, $confidential] as $file) {
            $this->get(route('berkas.show', $file))->assertForbidden();
            $this->get(route('berkas.versi.unduh', [$file, $file->current_version_id]))->assertForbidden();
        }
        $this->get('/cari?q=Kas')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('results.data', fn ($files): bool => collect($files)->pluck('id')->all() === [$ownFile->id]));
    }

    public function test_shares_for_a_role_follow_the_role_in_use(): void
    {
        $user = $this->internalAuditor();
        $folder = Folder::factory()->for(Assignment::factory())->create();
        $share = Share::factory()->of($folder)->toRole(RoleSlug::AuditorSpi)->create();

        $this->assertTrue(Share::query()->receivedBy($user->asRole(RoleSlug::AuditorSpi))->whereKey($share)->exists());
        $this->assertFalse(Share::query()->receivedBy($user->asRole(RoleSlug::KepalaSpi))->whereKey($share)->exists());
        $this->assertTrue($share->recipients()->contains($user));

        $this->actingAsRole($user, RoleSlug::AuditorSpi)->get(route('dibagikan.index'))->assertOk();
    }

    /**
     * Peran aktif Auditor SPI tidak menghilangkan notifikasi untuk Kepala SPI; hanya halamannya yang menunggu pergantian peran.
     */
    public function test_notifications_for_both_roles_still_arrive_and_name_the_role_that_opens_them(): void
    {
        $user = $this->internalAuditor();
        $assignment = Assignment::factory()->closed()->create();
        $overseer = $this->userWithRole(RoleSlug::DewanPengawas);
        $user->useRole(RoleSlug::AuditorSpi);

        app(ReopenAssignment::class)->handle($assignment, $overseer, 'Bukti baru.');
        $folder = Folder::factory()->for(Assignment::factory())->create();
        $share = Share::factory()->of($folder)->toRole(RoleSlug::AuditorSpi)->create();
        Notification::send($share->recipients(), new ShareUpdated($share, AuditAction::ShareCreated, 'Folder dibagikan kepada Anda.'));
        $forHead = $user->notifications()->where('type', AssignmentStatusChanged::class)->sole();
        $forAuditor = $user->notifications()->where('type', ShareUpdated::class)->sole();
        $find = fn ($notifications, string $id): array => collect($notifications)->firstWhere('id', $id);

        $this->actingAsRole($user, RoleSlug::AuditorSpi)->get(route('dasbor'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.user.unread_notification_count', 2)
            ->has('notifications', 2)
            ->where('notifications', fn ($notifications): bool => $find($notifications, $forHead->id)['url'] === null
                && $find($notifications, $forHead->id)['other_role'] === 'Kepala SPI'
                && $find($notifications, $forAuditor->id)['url'] === route('notifikasi.buka', $forAuditor->id)
                && $find($notifications, $forAuditor->id)['other_role'] === null));
        $this->actingAsRole($user, RoleSlug::KepalaSpi)->get(route('dasbor'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('notifications', 2)
            ->where('notifications', fn ($notifications): bool => $find($notifications, $forHead->id)['url'] !== null
                && $find($notifications, $forAuditor->id)['other_role'] === 'Auditor SPI'));
    }

    public function test_error_page_mentions_the_role_in_use_only_to_holders_of_two_roles(): void
    {
        $other = Assignment::factory()->create();

        $this->actingAsRole($this->internalAuditor(), RoleSlug::AuditorSpi)->get(route('penugasan.show', $other))
            ->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Galat')->where('activeRole', 'Auditor SPI'));
        $this->actingAsVerified($this->userWithRole(RoleSlug::AuditorSpi))->get(route('penugasan.show', $other))
            ->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Galat')->where('activeRole', null));
    }

    public function test_every_choice_and_every_action_is_logged_with_the_role_in_use(): void
    {
        $user = $this->internalAuditor();
        $assignment = Assignment::factory()->withAuditor($user)->create();
        $folder = Folder::factory()->for($assignment)->create();

        $this->actingAsVerified($user)->post(route('peran.store'), ['role' => 'auditor-spi']);
        $this->post(route('penugasan.folder.store', $assignment), ['name' => 'KKA Kas', 'parent_id' => $folder->id])->assertSessionHasNoErrors();
        $this->post(route('peran.store'), ['role' => 'kepala-spi']);
        $this->post(route('peran.store'), ['role' => 'kepala-spi'])->assertRedirect(route('dasbor'));
        $this->post(route('penugasan.penutupan.store', $assignment))->assertRedirect();

        $choices = AuditLog::query()->where('action', AuditAction::ActiveRoleChosen)->orderBy('id')->get();
        $this->assertEquals([
            ['from' => null, 'to' => 'auditor-spi', 'active_role' => 'auditor-spi'],
            ['from' => 'auditor-spi', 'to' => 'kepala-spi', 'active_role' => 'kepala-spi'],
        ], $choices->pluck('properties')->all());
        $this->assertSame([$user->id, $user->id], $choices->pluck('user_id')->all());
        $this->assertSame('auditor-spi', AuditLog::query()->where('action', AuditAction::FolderCreated)->sole()->properties['active_role']);
        $this->assertSame('kepala-spi', AuditLog::query()->where('action', AuditAction::AssignmentClosed)->sole()->properties['active_role']);
        $this->assertTrue(app(AuditChainVerifier::class)->verify()['is_valid']);
    }

    public function test_dewan_pengawas_sees_the_role_in_the_audit_log_and_its_export(): void
    {
        $user = $this->internalAuditor();
        $this->actingAsVerified($user)->post(route('peran.store'), ['role' => 'auditor-spi']);
        $log = AuditLog::query()->where('action', AuditAction::ActiveRoleChosen)->sole();

        $this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))->get(route('log-audit.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('logs.data', fn ($logs): bool => collect($logs)->firstWhere('id', $log->id)['active_role'] === 'Auditor SPI'
                && collect($logs)->firstWhere('action', AuditAction::LogGenesis->value)['active_role'] === null));
        $csv = $this->get(route('log-audit.ekspor'))->streamedContent();
        $this->assertStringContainsString(';"User agent";"Peran aktif";Properti;', $csv);
        $this->assertStringContainsString(';"Auditor SPI";', $csv);
    }

    public function test_revoking_a_role_ends_the_choice_and_leaves_the_remaining_role(): void
    {
        $user = $this->internalAuditor();
        $other = Assignment::factory()->create();
        $this->actingAsRole($user, RoleSlug::KepalaSpi)->get(route('penugasan.show', $other))->assertOk();

        $user->roles()->detach(Role::query()->where('slug', RoleSlug::KepalaSpi)->value('id'));

        $this->actingAsRole($user->fresh(), RoleSlug::KepalaSpi)->get(route('penugasan.show', $other))->assertForbidden();
        $this->get(route('dasbor'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.role', 'Auditor SPI')->where('auth.user.roles', []));
    }

    public function test_the_role_is_chosen_again_at_every_login(): void
    {
        $user = $this->internalAuditor();

        $this->withSession([ApplyActiveRole::SessionKey => 'kepala-spi', EnsureTwoFactorIsVerified::SessionKey => true]);
        $this->loginWithGoogle($this->googleUser($user->email, $user->google_id));

        $this->assertAuthenticatedAs($user);
        $this->assertFalse(session()->has(ApplyActiveRole::SessionKey));
    }

    #[DataProvider('chosenRoles')]
    public function test_two_factor_keeps_following_every_role_held(RoleSlug $chosen): void
    {
        Role::query()->where('slug', $chosen)->update(['requires_two_factor' => false]);
        $user = User::factory()->withRole(RoleSlug::KepalaSpi)->withRole(RoleSlug::AuditorSpi)->acceptedConfidentiality()->create();

        $this->actingAs($user)->withSession([ApplyActiveRole::SessionKey => $chosen->value])->get(route('dasbor'))->assertRedirect(route('dua-faktor.aktivasi'));
    }

    /**
     * @return array<string, array{RoleSlug}>
     */
    public static function chosenRoles(): array
    {
        return ['kepala spi' => [RoleSlug::KepalaSpi], 'auditor spi' => [RoleSlug::AuditorSpi]];
    }
}
