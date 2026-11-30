<?php

namespace Tests\Feature\Policies;

use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class AssignmentPolicyTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    public function test_kepala_spi_can_view_create_and_manage_every_active_assignment_including_rahasia(): void
    {
        $headOfSpi = User::factory()->withRole(RoleSlug::KepalaSpi)->create();
        $assignment = Assignment::factory()->create();

        $this->assertTrue($headOfSpi->can('viewAny', Assignment::class));
        $this->assertTrue($headOfSpi->can('create', Assignment::class));
        $this->assertTrue($headOfSpi->can('view', $assignment));
        $this->assertTrue($headOfSpi->can('close', $assignment));
        $this->assertFalse($headOfSpi->can('reopen', $assignment));
        $this->assertTrue($headOfSpi->can('manageMembers', $assignment));
        $this->assertTrue($headOfSpi->can('manageFolders', $assignment));
        $this->assertTrue($headOfSpi->can('conduct', $assignment));
        $this->assertTrue($headOfSpi->can('accessConfidential', $assignment));
    }

    public function test_kepala_spi_cannot_reopen_or_change_a_closed_assignment(): void
    {
        $headOfSpi = User::factory()->withRole(RoleSlug::KepalaSpi)->withRole(RoleSlug::AuditorSpi)->create();
        $assignment = Assignment::factory()->closed()->withAuditor($headOfSpi)->create();

        $this->assertTrue($headOfSpi->can('view', $assignment));
        $this->assertFalse($headOfSpi->can('reopen', $assignment));
        $this->assertFalse($headOfSpi->can('close', $assignment));
        $this->assertFalse($headOfSpi->can('manageMembers', $assignment));
        $this->assertFalse($headOfSpi->can('manageFolders', $assignment));
        $this->assertFalse($headOfSpi->can('conduct', $assignment));
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function oversightOperationalSwitch(): array
    {
        return [
            'hak operasional aktif' => [true],
            'hak operasional nonaktif' => [false],
        ];
    }

    #[DataProvider('oversightOperationalSwitch')]
    public function test_dewan_pengawas_oversees_every_assignment_and_manages_folders_only_while_the_switch_is_on(bool $isOperational): void
    {
        config(['peran.dewan_pengawas_operasional' => $isOperational]);
        $dewanPengawas = User::factory()->withRole(RoleSlug::DewanPengawas)->create();
        $assignment = Assignment::factory()->create();

        $this->assertTrue($dewanPengawas->can('viewAny', Assignment::class));
        $this->assertTrue($dewanPengawas->can('view', $assignment));
        $this->assertTrue($dewanPengawas->can('accessConfidential', $assignment));
        $this->assertSame($isOperational, $dewanPengawas->can('manageFolders', $assignment));
        $this->assertFalse($dewanPengawas->can('create', Assignment::class));
        $this->assertFalse($dewanPengawas->can('close', $assignment));
        $this->assertFalse($dewanPengawas->can('manageMembers', $assignment));
        $this->assertFalse($dewanPengawas->can('conduct', $assignment));
    }

    public function test_dewan_pengawas_reopens_only_a_closed_assignment(): void
    {
        $dewanPengawas = User::factory()->withRole(RoleSlug::DewanPengawas)->create();

        $this->assertTrue($dewanPengawas->can('reopen', Assignment::factory()->closed()->create()));
        $this->assertFalse($dewanPengawas->can('reopen', Assignment::factory()->create()));
        $this->assertFalse($dewanPengawas->can('manageFolders', Assignment::factory()->closed()->create()));
    }

    public function test_assigned_auditor_can_view_and_manage_folders_but_not_create_close_or_manage_members(): void
    {
        $auditor = User::factory()->withRole(RoleSlug::AuditorSpi)->create();
        $assignment = Assignment::factory()->withAuditor($auditor)->create();

        $this->assertTrue($auditor->can('viewAny', Assignment::class));
        $this->assertTrue($auditor->can('view', $assignment));
        $this->assertTrue($auditor->can('manageFolders', $assignment));
        $this->assertTrue($auditor->can('conduct', $assignment));
        $this->assertFalse($auditor->can('create', Assignment::class));
        $this->assertFalse($auditor->can('close', $assignment));
        $this->assertFalse($auditor->can('manageMembers', $assignment));
        $this->assertFalse($auditor->can('accessConfidential', $assignment));
    }

    public function test_auditor_given_confidential_access_can_access_confidential_folders(): void
    {
        $auditor = User::factory()->withRole(RoleSlug::AuditorSpi)->create();
        $assignment = Assignment::factory()->withAuditor($auditor, canAccessConfidential: true)->create();

        $this->assertTrue($auditor->can('accessConfidential', $assignment));
    }

    public function test_auditor_cannot_view_an_assignment_they_are_not_assigned_to(): void
    {
        $auditor = User::factory()->withRole(RoleSlug::AuditorSpi)->create();
        $assignment = Assignment::factory()->withAuditor(User::factory()->withRole(RoleSlug::AuditorSpi)->create())->create();

        $this->assertFalse($auditor->can('view', $assignment));
        $this->assertFalse($auditor->can('manageFolders', $assignment));
    }

    public function test_assigned_auditor_cannot_manage_folders_of_a_closed_assignment(): void
    {
        $auditor = User::factory()->withRole(RoleSlug::AuditorSpi)->create();
        $assignment = Assignment::factory()->closed()->withAuditor($auditor)->create();

        $this->assertTrue($auditor->can('view', $assignment));
        $this->assertFalse($auditor->can('manageFolders', $assignment));
        $this->assertFalse($auditor->can('reopen', $assignment));
    }

    #[DataProvider('rolesWithoutAssignmentAccess')]
    public function test_other_roles_have_no_access_to_assignments(RoleSlug $roleSlug): void
    {
        $user = User::factory()->withRole($roleSlug)->create();
        $assignment = Assignment::factory()->create();

        $this->assertFalse($user->can('viewAny', Assignment::class));
        $this->assertFalse($user->can('create', Assignment::class));
        $this->assertFalse($user->can('view', $assignment));
        $this->assertFalse($user->can('close', $assignment));
        $this->assertFalse($user->can('manageMembers', $assignment));
        $this->assertFalse($user->can('manageFolders', $assignment));
        $this->assertFalse($user->can('accessConfidential', $assignment));
    }
}
