<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\Unit;
use App\Models\UnitDivision;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Pemegang bidang di H-18 (US-35): hanya PIC aktif dari unit bidang itu. Hak akses diuji di UnitDivisionControllerTest.
 */
class UnitDivisionHolderControllerTest extends TestCase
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

    private function division(string $name = 'Sarpras'): UnitDivision
    {
        return $this->unit()->divisions()->where('name', $name)->sole();
    }

    public function test_one_pic_holds_several_divisions_and_one_division_has_several_holders(): void
    {
        $kepalaSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        [$first, $second] = User::factory()->picOf($this->unit())->count(2)->create();
        $this->actingAsVerified($kepalaSpi);

        $this->post(route('bidang-pic.pemegang.store', $this->division()), ['user_id' => $first->id])->assertRedirect(route('bidang-pic.index'))->assertSessionHasNoErrors();
        $this->post(route('bidang-pic.pemegang.store', $this->division()), ['user_id' => $second->id])->assertSessionHasNoErrors();
        $this->post(route('bidang-pic.pemegang.store', $this->division('Bendahara')), ['user_id' => $first->id])->assertSessionHasNoErrors();

        $this->assertSame(['Sarpras', 'Bendahara'], $first->divisions()->orderBy('unit_divisions.id')->pluck('name')->all());
        $this->assertSame(2, $this->division()->users()->count());
        $this->assertAuditLogged(AuditAction::DivisionHolderAdded, $this->division('Bendahara'), [
            'name' => 'Bendahara', 'unit' => 'SMP', 'user_id' => $first->id, 'email' => $first->email, 'automatic' => false,
        ], $kepalaSpi);
    }

    public function test_rejects_everyone_but_active_pics_of_the_same_unit(): void
    {
        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi));
        $rejected = [
            'PIC unit lain' => User::factory()->picOf($this->unit('SD'))->create(),
            'PIC tidak aktif' => User::factory()->picOf($this->unit())->inactive()->create(),
            'bukan PIC' => User::factory()->withRole(RoleSlug::AuditorSpi)->create(['unit_id' => $this->unit()->id]),
        ];

        foreach ($rejected as $label => $user) {
            $this->post(route('bidang-pic.pemegang.store', $this->division()), ['user_id' => $user->id])
                ->assertSessionHasErrors(['user_id' => 'Hanya PIC aktif dari unit ini yang bisa dipilih.']);
            $this->assertFalse($user->divisions()->exists(), $label);
        }
    }

    public function test_rejects_a_current_holder_and_an_inactive_division(): void
    {
        $pic = User::factory()->picOf($this->unit())->create();
        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi));
        $this->post(route('bidang-pic.pemegang.store', $this->division()), ['user_id' => $pic->id])->assertSessionHasNoErrors();
        $this->division('Bendahara')->update(['is_active' => false]);

        $this->post(route('bidang-pic.pemegang.store', $this->division()), ['user_id' => $pic->id])
            ->assertSessionHasErrors(['user_id' => 'PIC ini sudah memegang bidang ini.']);
        $this->post(route('bidang-pic.pemegang.store', $this->division('Bendahara')), ['user_id' => $pic->id])
            ->assertSessionHasErrors(['user_id' => 'Bidang ini nonaktif. Aktifkan dulu untuk menambah pemegang.']);
    }

    public function test_releases_a_holder_and_returns_404_for_someone_who_is_not_a_holder(): void
    {
        $kepalaSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        [$holder, $other] = User::factory()->picOf($this->unit())->count(2)->create();
        $division = $this->division();
        $division->users()->attach($holder);
        $this->actingAsVerified($kepalaSpi);

        $this->delete(route('bidang-pic.pemegang.destroy', [$division, $other]))->assertNotFound();
        $this->delete(route('bidang-pic.pemegang.destroy', [$division, $holder]))->assertRedirect(route('bidang-pic.index'));

        $this->assertFalse($division->users()->exists());
        $this->assertAuditLogged(AuditAction::DivisionHolderRemoved, $division, user: $kepalaSpi);
    }
}
