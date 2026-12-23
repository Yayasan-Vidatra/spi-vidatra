<?php

namespace Tests\Feature\Seeders;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\DocumentRequestReceived;
use App\Notifications\SensitiveActionAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\AssertsAuditLog;
use Tests\TestCase;

class DemoAccountSeederTest extends TestCase
{
    use AssertsAuditLog;

    /*
     * Bukan LazilyRefreshDatabase: migrasi harus berjalan sebelum test mengubah APP_ENV
     * ke production, karena migrate:fresh di production meminta konfirmasi.
     */
    use RefreshDatabase;

    private function runSeederIn(string $environment, string $accounts): void
    {
        $this->app->detectEnvironment(fn (): string => $environment);
        config(['demo.accounts' => $accounts]);

        $this->artisan('db:seed', ['--class' => 'DemoAccountSeeder', '--force' => true])->run();
    }

    public function test_refuses_to_run_in_production(): void
    {
        try {
            $this->runSeederIn('production', 'auditor@vidatra.sch.id:auditor-spi');
            $this->fail('DemoAccountSeeder seharusnya menolak berjalan di production.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('DemoAccountSeeder ditolak', $exception->getMessage());
            $this->assertStringContainsString('APP_ENV saat ini "production"', $exception->getMessage());
        }

        $this->assertDatabaseMissing('users', ['email' => 'auditor@vidatra.sch.id']);
        $this->assertAuditLogCount(0);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allowedEnvironments(): array
    {
        return [
            'local' => ['local'],
            'staging' => ['staging'],
        ];
    }

    #[DataProvider('allowedEnvironments')]
    public function test_creates_listed_accounts_with_their_roles_and_logs_each_assignment(string $environment): void
    {
        $this->runSeederIn($environment, 'auditor@vidatra.sch.id:auditor-spi, Ketua.DP@vidatra.sch.id:dewan-pengawas');

        $auditor = User::query()->where('email', 'auditor@vidatra.sch.id')->sole();
        $dewanPengawas = User::query()->where('email', 'ketua.dp@vidatra.sch.id')->sole();
        $this->assertTrue($auditor->hasRole(RoleSlug::AuditorSpi));
        $this->assertTrue($dewanPengawas->hasRole(RoleSlug::DewanPengawas));
        $this->assertAuditLogged(AuditAction::DemoRoleAssigned, $auditor, [
            'email' => 'auditor@vidatra.sch.id',
            'from' => null,
            'to' => 'auditor-spi',
            'from_unit' => null,
            'to_unit' => null,
            'source' => 'DemoAccountSeeder',
            'environment' => $environment,
            'removed_notifications' => 0,
        ]);
        $this->assertAuditLogged(AuditAction::DemoRoleAssigned, $dewanPengawas);
    }

    public function test_assigns_a_role_to_an_existing_account_and_logs_the_previous_role_and_unit(): void
    {
        $user = User::factory()->picOf($this->unit('SD'))->create(['email' => 'siti@vidatra.sch.id']);

        $this->runSeederIn('local', 'siti@vidatra.sch.id:auditor-spi');

        $user->refresh();
        $this->assertTrue($user->hasRole(RoleSlug::AuditorSpi));
        $this->assertNull($user->unit_id);
        $this->assertAuditLogged(AuditAction::DemoRoleAssigned, $user, [
            'email' => 'siti@vidatra.sch.id',
            'from' => 'pic-unit',
            'to' => 'auditor-spi',
            'from_unit' => 'SD',
            'to_unit' => null,
            'source' => 'DemoAccountSeeder',
            'environment' => 'local',
            'removed_notifications' => 0,
        ]);
    }

    public function test_assigns_pic_units_to_the_unit_given_by_its_code(): void
    {
        $this->runSeederIn('local', 'tu.smp@vidatra.sch.id:pic-unit:smp, kepala.smp@vidatra.sch.id:pic-unit:SMP');

        $staff = User::query()->where('email', 'tu.smp@vidatra.sch.id')->sole();
        $principal = User::query()->where('email', 'kepala.smp@vidatra.sch.id')->sole();
        $this->assertTrue($staff->hasRole(RoleSlug::PicUnit));
        $this->assertSame($this->unit('SMP')->id, $staff->unit_id);
        $this->assertSame($this->unit('SMP')->id, $principal->unit_id);
        $this->assertTrue($staff->canSignIn());
        $this->assertAuditLogged(AuditAction::DemoRoleAssigned, $staff, [
            'email' => 'tu.smp@vidatra.sch.id',
            'from' => null,
            'to' => 'pic-unit',
            'from_unit' => null,
            'to_unit' => 'SMP',
            'source' => 'DemoAccountSeeder',
            'environment' => 'local',
            'removed_notifications' => 0,
        ]);
    }

    public function test_moving_a_pic_unit_to_another_unit_logs_the_unit_change(): void
    {
        $user = User::factory()->picOf($this->unit('SD'))->create(['email' => 'siti@vidatra.sch.id']);

        $this->runSeederIn('local', 'siti@vidatra.sch.id:pic-unit:SMA');

        $this->assertSame($this->unit('SMA')->id, $user->fresh()->unit_id);
        $this->assertAuditLogged(AuditAction::DemoUnitAssigned, $user, [
            'email' => 'siti@vidatra.sch.id',
            'role' => 'pic-unit',
            'from_unit' => 'SD',
            'to_unit' => 'SMA',
            'source' => 'DemoAccountSeeder',
            'environment' => 'local',
            'removed_notifications' => 0,
        ]);
        $this->assertDatabaseMissing('audit_logs', ['action' => AuditAction::DemoRoleAssigned->value]);
    }

    public function test_changing_the_role_removes_notifications_the_new_role_may_not_receive(): void
    {
        $user = User::factory()->withRole(RoleSlug::DewanPengawas)->create(['email' => 'siti@vidatra.sch.id']);
        $ownUnitRequest = DocumentRequest::factory()->for(Assignment::factory()->state(['unit_id' => $this->unit('SMP')->id]))->create();
        $otherUnitRequest = DocumentRequest::factory()->for(Assignment::factory()->state(['unit_id' => $this->unit('SD')->id]))->create();
        $notify = fn (string $type, array $data) => $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => $type, 'data' => $data]);
        $notify(SensitiveActionAlert::class, ['message' => 'Super Admin masuk dari IP 10.0.0.1.']);
        $notify(DocumentRequestReceived::class, ['document_request_id' => $otherUnitRequest->id, 'message' => 'Permintaan SD']);
        $kept = $notify(DocumentRequestReceived::class, ['document_request_id' => $ownUnitRequest->id, 'message' => 'Permintaan SMP']);

        $this->runSeederIn('local', 'siti@vidatra.sch.id:pic-unit:SMP');

        $this->assertSame(2, $this->assertAuditLogged(AuditAction::DemoRoleAssigned, $user)->properties['removed_notifications']);
        $this->assertSame([$kept->id], $user->notifications()->pluck('id')->all());
    }

    public function test_running_again_does_not_log_an_unchanged_role_or_unit_twice(): void
    {
        $this->runSeederIn('local', 'auditor@vidatra.sch.id:auditor-spi,tu@vidatra.sch.id:pic-unit:SD');

        $this->runSeederIn('local', 'auditor@vidatra.sch.id:auditor-spi,tu@vidatra.sch.id:pic-unit:SD');

        $this->assertAuditLogCount(3); // Dua peran dan satu bidang kepala unit untuk PIC.
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidEntries(): array
    {
        return [
            'unknown role' => ['auditor@vidatra.sch.id:auditor-spi,baru@vidatra.sch.id:root', 'Peran harus salah satu dari'],
            'email outside the foundation domain' => ['luar@gmail.com:auditor-spi', 'Email harus akun @vidatra.sch.id'],
            'entry without a role' => ['auditor@vidatra.sch.id', 'Peran harus salah satu dari'],
            'pic unit without a unit' => ['auditor@vidatra.sch.id:auditor-spi,tu@vidatra.sch.id:pic-unit', 'wajib memakai format email:pic-unit:kode-unit'],
            'pic unit with an unknown unit' => ['tu@vidatra.sch.id:pic-unit:SMK', 'kode unit salah satu dari: SD, SMP, SMA, PH'],
            'unit for a role other than pic unit' => ['auditor@vidatra.sch.id:auditor-spi:SD', 'Kode unit hanya untuk peran pic-unit'],
            'unknown role in a combination' => ['kepala@vidatra.sch.id:kepala-spi+root', 'Peran harus salah satu dari'],
            'dewan pengawas with kepala spi' => ['dp@vidatra.sch.id:dewan-pengawas+kepala-spi', 'Kombinasi peran dewan-pengawas+kepala-spi tidak diizinkan. Satu akun hanya memegang satu peran, kecuali kepala-spi+auditor-spi'],
            'auditor spi with pic unit' => ['tu@vidatra.sch.id:auditor-spi+pic-unit:SD', 'Kombinasi peran auditor-spi+pic-unit tidak diizinkan'],
            'kepala spi with pengurus yayasan' => ['k@vidatra.sch.id:kepala-spi+pengurus-yayasan', 'Kombinasi peran kepala-spi+pengurus-yayasan tidak diizinkan'],
            'chair marker on another role' => ['kepala@vidatra.sch.id:kepala-spi:ketua', 'Penanda ketua hanya untuk peran dewan-pengawas'],
            'two chairs' => ['a@vidatra.sch.id:dewan-pengawas:ketua,b@vidatra.sch.id:dewan-pengawas:ketua', 'hanya satu akun yang boleh bertanda ketua'],
        ];
    }

    #[DataProvider('invalidEntries')]
    public function test_rejects_invalid_entries_before_changing_anything(string $accounts, string $expectedMessage): void
    {
        try {
            $this->runSeederIn('local', $accounts);
            $this->fail('DemoAccountSeeder seharusnya menolak entri yang tidak valid.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($expectedMessage, $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertAuditLogCount(0);
    }

    public function test_refuses_the_super_admin_role_before_changing_anything(): void
    {
        $existingUser = User::factory()->withRole(RoleSlug::PicUnit)->create(['email' => 'siti@vidatra.sch.id']);

        try {
            $this->runSeederIn('local', 'auditor@vidatra.sch.id:auditor-spi,siti@vidatra.sch.id:super-admin');
            $this->fail('DemoAccountSeeder seharusnya menolak peran super-admin.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Peran super-admin tidak bisa ditetapkan lewat DemoAccountSeeder', $exception->getMessage());
            $this->assertStringContainsString('akun:tetapkan-peran', $exception->getMessage());
        }

        $this->assertTrue($existingUser->fresh()->hasRole(RoleSlug::PicUnit));
        $this->assertDatabaseMissing('users', ['email' => 'auditor@vidatra.sch.id']);
        $this->assertAuditLogCount(0);
    }

    public function test_refuses_to_change_the_role_of_an_existing_super_admin_before_changing_anything(): void
    {
        $superAdmin = User::factory()->withRole(RoleSlug::SuperAdmin)->create(['email' => 'admin@vidatra.sch.id']);

        try {
            $this->runSeederIn('local', 'auditor@vidatra.sch.id:auditor-spi,admin@vidatra.sch.id:auditor-spi');
            $this->fail('DemoAccountSeeder seharusnya menolak mengubah peran Super Admin.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('admin@vidatra.sch.id saat ini Super Admin', $exception->getMessage());
        }

        $this->assertTrue($superAdmin->fresh()->hasRole(RoleSlug::SuperAdmin));
        $this->assertDatabaseMissing('users', ['email' => 'auditor@vidatra.sch.id']);
        $this->assertAuditLogCount(0);
    }

    public function test_assigns_the_example_accounts_including_dual_roles_and_the_oversight_chair(): void
    {
        $this->runSeederIn('local', implode(',', [
            'salsa@vidatra.sch.id:dewan-pengawas:ketua',
            'adminyayasan1@vidatra.sch.id:auditor-spi',
            'adminyayasan2@vidatra.sch.id:auditor-spi+kepala-spi',
            'adminyayasan3@vidatra.sch.id:pic-unit:SMP',
        ]));

        $chair = User::query()->where('email', 'salsa@vidatra.sch.id')->sole();
        $headOfSpi = User::query()->where('email', 'adminyayasan2@vidatra.sch.id')->sole();
        $this->assertTrue($chair->isOversightChair());
        $this->assertFalse(User::query()->where('email', 'adminyayasan1@vidatra.sch.id')->sole()->isOversightChair());
        $this->assertTrue($headOfSpi->hasRole(RoleSlug::KepalaSpi));
        $this->assertTrue($headOfSpi->hasRole(RoleSlug::AuditorSpi));
        $this->assertCount(2, $headOfSpi->roles);
        $this->assertSame($this->unit('SMP')->id, User::query()->where('email', 'adminyayasan3@vidatra.sch.id')->sole()->unit_id);
        $this->assertSame('dewan-pengawas:ketua', $this->assertAuditLogged(AuditAction::DemoRoleAssigned, $chair)->properties['to']);
        $this->assertSame('kepala-spi+auditor-spi', $this->assertAuditLogged(AuditAction::DemoRoleAssigned, $headOfSpi)->properties['to']);

        $this->runSeederIn('local', 'salsa@vidatra.sch.id:dewan-pengawas:ketua,adminyayasan2@vidatra.sch.id:kepala-spi+auditor-spi');

        $this->assertAuditLogCount(5); // Empat peran dan satu bidang kepala unit untuk PIC.
    }

    public function test_changing_from_one_role_to_the_dual_role_replaces_the_roles_and_logs_both(): void
    {
        $user = User::factory()->withRole(RoleSlug::AuditorSpi)->create(['email' => 'auditor@vidatra.sch.id']);

        $this->runSeederIn('local', 'auditor@vidatra.sch.id:kepala-spi+auditor-spi');

        $this->assertEqualsCanonicalizing(['kepala-spi', 'auditor-spi'], $user->fresh()->roles->map(fn ($role) => $role->slug->value)->all());
        $log = $this->assertAuditLogged(AuditAction::DemoRoleAssigned, $user);
        $this->assertSame('auditor-spi', $log->properties['from']);
        $this->assertSame('kepala-spi+auditor-spi', $log->properties['to']);
    }

    public function test_refuses_a_second_oversight_chair_before_changing_anything(): void
    {
        User::factory()->withRole(RoleSlug::DewanPengawas, isChair: true)->create(['email' => 'ketua@vidatra.sch.id']);

        try {
            $this->runSeederIn('local', 'auditor@vidatra.sch.id:auditor-spi,dp@vidatra.sch.id:dewan-pengawas:ketua');
            $this->fail('DemoAccountSeeder seharusnya menolak Ketua kedua.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ketua@vidatra.sch.id sudah menjadi Ketua Dewan Pengawas', $exception->getMessage());
        }

        $this->assertDatabaseMissing('users', ['email' => 'dp@vidatra.sch.id']);
        $this->assertDatabaseMissing('users', ['email' => 'auditor@vidatra.sch.id']);
    }

    private function unit(string $code): Unit
    {
        return Unit::query()->where('code', $code)->sole();
    }

    public function test_is_not_part_of_the_default_database_seeder(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        config(['demo.accounts' => 'auditor@vidatra.sch.id:auditor-spi']);

        $this->artisan('db:seed', ['--force' => true]);

        $this->assertDatabaseMissing('users', ['email' => 'auditor@vidatra.sch.id']);
    }
}
