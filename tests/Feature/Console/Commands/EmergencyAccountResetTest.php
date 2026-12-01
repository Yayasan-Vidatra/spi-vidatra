<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\User;
use App\Notifications\SensitiveActionAlert;
use App\Services\TwoFactorAuthenticator;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\PendingCommand;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\AssertsAuditLog;
use Tests\TestCase;

/**
 * Reset darurat lewat server oleh dua orang (r2 6.8 butir 7, P2).
 */
class EmergencyAccountResetTest extends TestCase
{
    use AssertsAuditLog;
    use LazilyRefreshDatabase;

    private User $adminIt;

    private User $overseer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminIt = User::factory()->withRole(RoleSlug::SuperAdmin)->withTwoFactor()->create(['email' => 'admin@vidatra.sch.id']);
        $this->overseer = User::factory()->withRole(RoleSlug::DewanPengawas)->withTwoFactor()->create(['email' => 'pengawas@vidatra.sch.id']);
    }

    private function codeFor(User $user): string
    {
        return (new Google2FA)->getCurrentOtp($user->two_factor_secret);
    }

    private function runReset(string $email, string $option, ?string $adminCode = null, ?string $overseerCode = null, string $overseerEmail = 'pengawas@vidatra.sch.id'): PendingCommand
    {
        return $this->artisan('akun:reset-darurat', ['email' => $email, $option => true])
            ->expectsQuestion('Surel Admin IT', 'admin@vidatra.sch.id')
            ->expectsQuestion('Kode 2FA Admin IT, diketik sendiri oleh pemiliknya', $adminCode ?? $this->codeFor($this->adminIt))
            ->expectsQuestion('Surel anggota Dewan Pengawas', $overseerEmail)
            ->expectsQuestion('Kode 2FA anggota Dewan Pengawas (atau kode cadangan), diketik sendiri oleh pemiliknya', $overseerCode ?? $this->codeFor($this->overseer));
    }

    public function test_two_people_reset_another_accounts_2fa_which_is_logged_and_alerted(): void
    {
        Notification::fake();
        $target = User::factory()->withRole(RoleSlug::DewanPengawas, isChair: true)->withTwoFactor()->create(['email' => 'ketua@vidatra.sch.id']);

        $this->runReset('ketua@vidatra.sch.id', '--2fa')->assertSuccessful();

        $this->assertNull($target->fresh()->two_factor_secret);
        $log = $this->assertAuditLogged(AuditAction::TwoFactorReset, $target, user: $this->overseer);
        $this->assertTrue($log->properties['emergency_reset']);
        $this->assertSame($this->adminIt->id, $log->properties['super_admin_id']);
        $this->assertSame($this->overseer->id, $log->properties['dewan_pengawas_id']);
        $this->assertArrayNotHasKey('code', $log->properties);
        Notification::assertSentTo($this->overseer, SensitiveActionAlert::class, fn (SensitiveActionAlert $alert): bool => $alert->ipAddress === null
            && $alert->actorName === "Admin IT {$this->adminIt->name} dan anggota Dewan Pengawas {$this->overseer->name}");
    }

    public function test_overseer_may_use_a_recovery_code(): void
    {
        $target = User::factory()->withRole(RoleSlug::AuditorSpi)->create(['email' => 'auditor@vidatra.sch.id']);
        $recoveryCode = app(TwoFactorAuthenticator::class)->regenerateRecoveryCodes($this->overseer)[0];

        $this->runReset('auditor@vidatra.sch.id', '--nonaktif', overseerCode: $recoveryCode)->assertSuccessful();

        $this->assertFalse($target->fresh()->is_active);
        $this->assertCount(0, $target->fresh()->roles);
    }

    public function test_wrong_code_is_refused_and_three_failures_lock_the_command(): void
    {
        $target = User::factory()->withRole(RoleSlug::AuditorSpi)->withTwoFactor()->create(['email' => 'auditor@vidatra.sch.id']);

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            // Kode Admin IT yang sama tidak bisa dipakai ulang; Google2FA memakai jam sistem.
            User::query()->whereKey($this->adminIt->id)->update(['two_factor_last_used_timestep' => null]);
            $this->runReset('auditor@vidatra.sch.id', '--2fa', overseerCode: '000000')
                ->expectsOutputToContain('Identitas anggota Dewan Pengawas tidak terverifikasi.')
                ->assertFailed();
        }

        $this->artisan('akun:reset-darurat', ['email' => 'auditor@vidatra.sch.id', '--2fa' => true])
            ->expectsOutputToContain('Terlalu banyak kegagalan.')
            ->assertFailed();
        $this->assertNotNull($target->fresh()->two_factor_secret);
    }

    public function test_the_two_people_cannot_reset_their_own_accounts(): void
    {
        $this->runReset('admin@vidatra.sch.id', '--2fa')
            ->expectsOutputToContain('tidak boleh akun Admin IT atau anggota Dewan Pengawas')
            ->assertFailed();

        $this->assertNotNull($this->adminIt->fresh()->two_factor_secret);
    }

    public function test_admin_it_cannot_stand_in_for_the_overseer(): void
    {
        User::factory()->withRole(RoleSlug::AuditorSpi)->withTwoFactor()->create(['email' => 'auditor@vidatra.sch.id']);

        $this->runReset('auditor@vidatra.sch.id', '--2fa', overseerCode: $this->codeFor($this->adminIt), overseerEmail: 'admin@vidatra.sch.id')
            ->expectsOutputToContain('Identitas anggota Dewan Pengawas tidak terverifikasi.')
            ->assertFailed();
    }

    public function test_requires_exactly_one_option_and_an_interactive_terminal(): void
    {
        $this->artisan('akun:reset-darurat', ['email' => 'x@vidatra.sch.id'])->expectsOutputToContain('Pilih tepat satu')->assertFailed();
        $this->artisan('akun:reset-darurat', ['email' => 'x@vidatra.sch.id', '--2fa' => true, '--no-interaction' => true])
            ->expectsOutputToContain('hanya bisa dijalankan interaktif')
            ->assertFailed();
    }
}
