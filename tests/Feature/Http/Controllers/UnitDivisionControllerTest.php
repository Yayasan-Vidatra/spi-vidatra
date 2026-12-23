<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\Unit;
use App\Models\UnitDivision;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DivisionHolders;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * H-18 Bidang PIC (US-35, US-36): hanya Kepala SPI, dan hanya selama konfigurasinya aktif.
 */
class UnitDivisionControllerTest extends TestCase
{
    use AssertsAuditLog;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['peran.kepala_spi_atur_bidang' => true]);
    }

    private function unit(string $code = 'SMP'): Unit
    {
        return Unit::query()->where('code', $code)->sole();
    }

    private function division(string $name, string $unitCode = 'SMP'): UnitDivision
    {
        return $this->unit($unitCode)->divisions()->where('name', $name)->sole();
    }

    private function assertEveryActionIsForbidden(User $user): void
    {
        $division = $this->division('Sarpras');
        $pic = User::factory()->picOf($this->unit())->create();
        app(DivisionHolders::class)->add($division, $pic);
        $this->actingAsVerified($user);

        $this->get(route('bidang-pic.index'))->assertForbidden();
        $this->post(route('bidang-pic.store'), ['unit_id' => $this->unit()->id, 'name' => 'Humas'])->assertForbidden();
        $this->patch(route('bidang-pic.update', $division), ['name' => 'Sarana'])->assertForbidden();
        $this->delete(route('bidang-pic.destroy', $division))->assertForbidden();
        $this->post(route('bidang-pic.pemegang.store', $division), ['user_id' => $pic->id])->assertForbidden();
        $this->delete(route('bidang-pic.pemegang.destroy', [$division, $pic]))->assertForbidden();
        $this->assertSame('Sarpras', $division->fresh()->name);
        $this->assertTrue($division->users()->whereKey($pic->id)->exists());
    }

    /**
     * @return array<string, array{RoleSlug}>
     */
    public static function rolesOtherThanKepalaSpi(): array
    {
        return collect(RoleSlug::cases())
            ->reject(fn (RoleSlug $roleSlug): bool => $roleSlug === RoleSlug::KepalaSpi)
            ->mapWithKeys(fn (RoleSlug $roleSlug): array => [$roleSlug->value => [$roleSlug]])
            ->all();
    }

    #[DataProvider('rolesOtherThanKepalaSpi')]
    public function test_forbids_roles_other_than_kepala_spi(RoleSlug $roleSlug): void
    {
        $this->assertEveryActionIsForbidden($this->userWithRole($roleSlug));
    }

    public function test_forbids_kepala_spi_and_hides_the_menu_while_the_feature_is_off(): void
    {
        config(['peran.kepala_spi_atur_bidang' => false]);
        $kepalaSpi = $this->userWithRole(RoleSlug::KepalaSpi);

        $this->assertEveryActionIsForbidden($kepalaSpi);
        $this->actingAsVerified($kepalaSpi)->get(route('dasbor'))->assertInertia(fn (Assert $page) => $page->where('auth.can.manageDivisions', false));
    }

    public function test_shows_divisions_holders_and_warnings_per_unit(): void
    {
        $head = User::factory()->picOf($this->unit())->create(['name' => 'Ani']);
        $onlyInactive = User::factory()->picOf($this->unit())->create(['name' => 'Budi']);
        app(DivisionHolders::class)->add($this->division('Kepala Sekolah'), $head);
        app(DivisionHolders::class)->add($this->division('Sarpras'), $onlyInactive);
        $this->division('Sarpras')->update(['is_active' => false]);

        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi))->get(route('bidang-pic.index'))->assertInertia(fn (Assert $page) => $page
            ->component('BidangPic/Index')
            ->where('auth.can.manageDivisions', true)
            ->has('units', 4)
            ->where('units.0.has_head', false)
            ->where('units.1.name', 'SMP YPVDP')
            ->where('units.1.has_head', true)
            ->where('units.1.divisions.0.name', 'Kepala Sekolah')
            ->where('units.1.divisions.0.is_head', true)
            ->where('units.1.divisions.0.holders.0.email', $head->email)
            ->where('units.1.divisions.1.is_active', false)
            ->where('units.1.divisions.1.holders.0.name', 'Budi')
            ->where('units.1.pics.0.has_active_division', true)
            ->where('units.1.pics.1.has_active_division', false));
    }

    public function test_adds_a_division_that_is_never_a_unit_head(): void
    {
        $kepalaSpi = $this->userWithRole(RoleSlug::KepalaSpi);

        $this->actingAsVerified($kepalaSpi)
            ->post(route('bidang-pic.store'), ['unit_id' => $this->unit()->id, 'name' => ' Humas  dan Media ', 'is_head' => true])
            ->assertRedirect(route('bidang-pic.index'))
            ->assertSessionHasNoErrors();

        $division = $this->division('Humas dan Media');
        $this->assertFalse($division->is_head);
        $this->assertTrue($division->is_active);
        $this->assertAuditLogged(AuditAction::DivisionCreated, $division, ['name' => 'Humas dan Media', 'unit' => 'SMP'], $kepalaSpi);
    }

    public function test_rejects_a_duplicate_name_in_the_same_unit_regardless_of_case_and_spacing(): void
    {
        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi));

        $this->post(route('bidang-pic.store'), ['unit_id' => $this->unit()->id, 'name' => 'KEPALA  sekolah'])->assertSessionHasErrors('name');
        $this->patch(route('bidang-pic.update', $this->division('Bendahara')), ['name' => 'sarpras'])->assertSessionHasErrors('name');
        $this->post(route('bidang-pic.store'), ['unit_id' => $this->unit()->id, 'name' => ' '])->assertSessionHasErrors('name');

        $this->assertSame(4, $this->unit()->divisions()->count());
    }

    public function test_allows_the_same_name_in_another_unit_and_a_change_of_case_of_its_own_name(): void
    {
        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi));
        $division = $this->division('Sarpras');

        $this->post(route('bidang-pic.store'), ['unit_id' => $this->unit('PH')->id, 'name' => 'Bendahara'])->assertSessionHasNoErrors();
        $this->patch(route('bidang-pic.update', $division), ['name' => 'SARPRAS'])->assertSessionHasNoErrors();

        $this->assertSame('SARPRAS', $division->fresh()->name);
        $this->assertAuditLogged(AuditAction::DivisionRenamed, $division, ['name' => 'SARPRAS', 'unit' => 'SMP', 'from' => 'Sarpras', 'to' => 'SARPRAS']);
    }

    public function test_deactivating_keeps_the_holders_and_activating_restores_the_division(): void
    {
        $division = $this->division('Sarpras');
        app(DivisionHolders::class)->add($division, User::factory()->picOf($this->unit())->create());
        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi));

        $this->patch(route('bidang-pic.update', $division), ['is_active' => '0'])->assertSessionHasNoErrors();

        $this->assertFalse($division->fresh()->is_active);
        $this->assertSame(1, $division->users()->count());
        $this->assertAuditLogged(AuditAction::DivisionDeactivated, $division, ['name' => 'Sarpras', 'unit' => 'SMP', 'holder_count' => 1]);

        $this->patch(route('bidang-pic.update', $division), ['is_active' => '1'])->assertSessionHasNoErrors();

        $this->assertTrue($division->fresh()->is_active);
        $this->assertAuditLogged(AuditAction::DivisionActivated, $division);
    }

    public function test_head_division_can_be_renamed_but_not_deactivated_or_deleted(): void
    {
        $division = $this->division('Kepala Sekolah');
        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi));

        $this->patch(route('bidang-pic.update', $division), ['is_active' => '0'])->assertSessionHasErrors('is_active');
        $this->delete(route('bidang-pic.destroy', $division))->assertSessionHasErrors('division');
        $this->patch(route('bidang-pic.update', $division), ['name' => 'Pimpinan Sekolah'])->assertSessionHasNoErrors();

        $division->refresh();
        $this->assertSame(['Pimpinan Sekolah', true, true], [$division->name, $division->is_head, $division->is_active]);
    }

    public function test_deletes_a_division_only_after_every_holder_is_released(): void
    {
        $division = $this->division('Sarpras');
        $pic = User::factory()->picOf($this->unit())->create();
        app(DivisionHolders::class)->add($division, $pic);
        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi));

        $this->delete(route('bidang-pic.destroy', $division))->assertSessionHasErrors('division');
        $this->assertModelExists($division);

        app(DivisionHolders::class)->remove($division, $pic);
        $this->delete(route('bidang-pic.destroy', $division))->assertSessionHasNoErrors();

        $this->assertModelMissing($division);
        $this->assertAuditLogged(AuditAction::DivisionDeleted, $division, ['name' => 'Sarpras', 'unit' => 'SMP']);
    }

    public function test_change_is_rolled_back_when_it_cannot_be_logged(): void
    {
        $this->mock(AuditLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('Log gagal.'));

        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi))
            ->post(route('bidang-pic.store'), ['unit_id' => $this->unit()->id, 'name' => 'Humas'])
            ->assertServerError();

        $this->assertFalse(UnitDivision::query()->where('name', 'Humas')->exists());
    }

    public function test_division_log_is_visible_to_dewan_pengawas_but_not_to_kepala_spi(): void
    {
        $kepalaSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $this->actingAsVerified($kepalaSpi)->post(route('bidang-pic.store'), ['unit_id' => $this->unit()->id, 'name' => 'Humas']);
        $url = route('log-audit.index', ['action' => AuditAction::DivisionCreated->value]);

        $this->get($url)->assertInertia(fn (Assert $page) => $page->has('logs.data', 0));
        $this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))->get($url)->assertInertia(fn (Assert $page) => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.subject.type', 'Bidang PIC')
            ->where('logs.data.0.subject.name', 'Humas'));
    }
}
