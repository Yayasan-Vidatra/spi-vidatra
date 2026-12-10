<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\User;
use App\Notifications\SensitiveActionAlert;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsAuditLog;
use Tests\TestCase;

class AssignInitialRoleTest extends TestCase
{
    use AssertsAuditLog;
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{RoleSlug, string, bool}>
     */
    public static function bootstrapRoles(): array
    {
        return [
            'super admin' => [RoleSlug::SuperAdmin, 'super-admin', false],
            'ketua dewan pengawas' => [RoleSlug::DewanPengawas, 'dewan-pengawas:ketua', true],
        ];
    }

    #[DataProvider('bootstrapRoles')]
    public function test_assigns_first_holder_of_a_bootstrap_role_and_logs_it(RoleSlug $roleSlug, string $argument, bool $isChair): void
    {
        Log::spy();

        $this->artisan('akun:tetapkan-peran', ['email' => 'Admin@Vidatra.sch.id', 'peran' => $argument])
            ->assertSuccessful();

        $user = User::query()->where('email', 'admin@vidatra.sch.id')->sole();
        $this->assertTrue($user->hasRole($roleSlug));
        $this->assertCount(1, $user->roles);
        $this->assertSame($isChair, $user->isOversightChair());
        Log::shouldHaveReceived('notice')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => str_contains($message, 'akun:tetapkan-peran')
                && $context['email'] === 'admin@vidatra.sch.id'
                && $context['peran'] === $argument);
    }

    public function test_first_bootstrap_is_written_to_the_audit_chain_by_the_system_even_without_alert_recipients(): void
    {
        Notification::fake();

        $this->artisan('akun:tetapkan-peran', ['email' => 'admin@vidatra.sch.id', 'peran' => 'super-admin'])->assertSuccessful();

        $user = User::query()->where('email', 'admin@vidatra.sch.id')->sole();
        $log = $this->assertAuditLogged(AuditAction::AccountRolesChanged, $user);
        $this->assertNull($log->user_id);
        $this->assertSame('akun:tetapkan-peran', $log->properties['source']);
        $this->assertSame('', $log->properties['from']);
        $this->assertSame('super-admin', $log->properties['to']);
        $this->assertSame(0, $log->properties['removed_notifications']);
        Notification::assertNothingSent();
    }

    public function test_bootstrap_alerts_oversight_and_spi_team_and_removes_notifications_the_new_role_may_not_receive(): void
    {
        $overseer = User::factory()->withRole(RoleSlug::DewanPengawas)->create();
        $auditor = User::factory()->withRole(RoleSlug::AuditorSpi)->create();
        $user = User::factory()->create(['email' => 'admin@vidatra.sch.id']);
        $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => SensitiveActionAlert::class, 'data' => ['message' => 'Super Admin masuk dari IP 10.0.0.1.']]);
        Notification::fake();

        $this->artisan('akun:tetapkan-peran', ['email' => 'admin@vidatra.sch.id', 'peran' => 'super-admin'])->assertSuccessful();

        $this->assertSame(1, $this->assertAuditLogged(AuditAction::AccountRolesChanged, $user)->properties['removed_notifications']);
        $this->assertSame(0, $user->notifications()->count());
        Notification::assertSentTo([$overseer, $auditor], SensitiveActionAlert::class, fn (SensitiveActionAlert $alert): bool => str_contains($alert->toArray($overseer)['message'], 'admin@vidatra.sch.id'));
        Notification::assertNotSentTo($user, SensitiveActionAlert::class);
    }

    public function test_assigns_role_to_existing_account_without_role(): void
    {
        $user = User::factory()->create(['email' => 'admin@vidatra.sch.id']);

        $this->artisan('akun:tetapkan-peran', ['email' => 'admin@vidatra.sch.id', 'peran' => 'super-admin'])
            ->assertSuccessful();

        $this->assertTrue($user->fresh()->hasRole(RoleSlug::SuperAdmin));
    }

    #[DataProvider('bootstrapRoles')]
    public function test_refuses_when_the_role_already_has_a_holder(RoleSlug $roleSlug, string $argument, bool $isChair): void
    {
        User::factory()->withRole($roleSlug, $isChair)->create();
        Log::spy();

        $this->artisan('akun:tetapkan-peran', ['email' => 'kedua@vidatra.sch.id', 'peran' => $argument])
            ->expectsOutputToContain('Perubahan peran harus lewat persetujuan Dewan Pengawas (US-22).')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'kedua@vidatra.sch.id']);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_refuses_to_change_the_role_of_an_account_that_already_has_one(): void
    {
        $user = User::factory()->withRole(RoleSlug::AuditorSpi)->create(['email' => 'auditor@vidatra.sch.id']);

        $this->artisan('akun:tetapkan-peran', ['email' => 'auditor@vidatra.sch.id', 'peran' => 'super-admin'])
            ->expectsOutputToContain('Perubahan peran harus lewat persetujuan Dewan Pengawas (US-22).')
            ->assertFailed();

        $this->assertTrue($user->fresh()->hasRole(RoleSlug::AuditorSpi));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonBootstrapRoles(): array
    {
        return [
            'auditor spi' => [RoleSlug::AuditorSpi->value],
            'kepala spi' => [RoleSlug::KepalaSpi->value],
            'kepala spi and auditor spi' => ['kepala-spi+auditor-spi'],
            'pic unit' => [RoleSlug::PicUnit->value],
            'pengurus yayasan' => [RoleSlug::PengurusYayasan->value],
            'peninjau tamu' => [RoleSlug::PeninjauTamu->value],
            'unknown role' => ['root'],
        ];
    }

    #[DataProvider('nonBootstrapRoles')]
    public function test_refuses_roles_other_than_super_admin_and_dewan_pengawas(string $role): void
    {
        Log::spy();

        $this->artisan('akun:tetapkan-peran', ['email' => 'siti@vidatra.sch.id', 'peran' => $role])
            ->expectsOutputToContain('Perintah ini hanya untuk peran super-admin dan dewan-pengawas:ketua.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
        Log::shouldHaveReceived('warning')->once();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidRoleArguments(): array
    {
        return [
            'dewan pengawas without the chair marker' => ['dewan-pengawas', 'tulis peran dewan-pengawas:ketua'],
            'chair marker on super admin' => ['super-admin:ketua', 'Penanda ketua hanya untuk peran dewan-pengawas.'],
            'super admin combined with dewan pengawas' => ['super-admin+dewan-pengawas:ketua', 'Kombinasi peran dewan-pengawas+super-admin tidak diizinkan'],
            'dewan pengawas combined with kepala spi' => ['dewan-pengawas+kepala-spi', 'Kombinasi peran dewan-pengawas+kepala-spi tidak diizinkan'],
        ];
    }

    #[DataProvider('invalidRoleArguments')]
    public function test_refuses_invalid_role_arguments_with_a_clear_message(string $argument, string $expectedMessage): void
    {
        $this->artisan('akun:tetapkan-peran', ['email' => 'siti@vidatra.sch.id', 'peran' => $argument])
            ->expectsOutputToContain($expectedMessage)
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_refuses_email_outside_the_foundation_domain(): void
    {
        $this->artisan('akun:tetapkan-peran', ['email' => 'admin@gmail.com', 'peran' => 'super-admin'])
            ->expectsOutputToContain('Email harus akun @vidatra.sch.id.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
