<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\RoleSlug;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AssignInitialRoleTest extends TestCase
{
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

    public function test_assigns_role_to_existing_account_without_role(): void
    {
        $user = User::factory()->create(['email' => 'admin@vidatra.sch.id']);

        $this->artisan('akun:tetapkan-peran', ['email' => 'admin@vidatra.sch.id', 'peran' => 'super-admin'])
            ->assertSuccessful();

        $this->assertTrue($user->fresh()->hasRole(RoleSlug::SuperAdmin));
    }

    #[DataProvider('bootstrapRoles')]
    public function test_refuses_when_the_role_already_has_a_holder(RoleSlug $roleSlug, string $argument): void
    {
        User::factory()->withRole($roleSlug)->create();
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
