<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\RoleSlug;
use App\Models\Assignment;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\BuildsRequestBatches;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Alamat lama H-07 dan H-08 dialihkan dengan pemeriksaan akses yang sama seperti halaman tujuannya.
 */
class LegacyRequestUrlControllerTest extends TestCase
{
    use BuildsRequestBatches;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    public function test_old_addresses_lead_to_the_new_pages(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($auditor)->create();
        $room = $this->room($this->requestBatch($auditor, ['SMP' => ['Bendahara']], assignment: $assignment));
        $roomUrl = route('permintaan-dokumen.ruang.show', $this->roomRoute($room));

        $this->actingAsVerified($auditor);
        $this->get(route('penugasan.permintaan.index', $assignment))->assertRedirect(route('permintaan-dokumen.index', ['penugasan' => $assignment->id]));
        $this->get(route('penugasan.permintaan.create', $assignment))->assertRedirect(route('permintaan-dokumen.create', ['penugasan' => $assignment->id]));
        $this->get(route('penugasan.permintaan.show', [$assignment, $room]))->assertRedirect($roomUrl);

        $this->actingAsVerified($this->picOf('SMP', 'Bendahara'));
        $this->get(route('permintaan-unit.index'))->assertRedirect(route('permintaan-dokumen.index'));
        $this->get(route('permintaan-unit.show', $room))->assertRedirect($roomUrl);
    }

    public function test_old_addresses_reveal_nothing_to_those_without_access(): void
    {
        $assignment = Assignment::factory()->create();
        $room = $this->room($this->requestBatch($this->userWithRole(RoleSlug::KepalaSpi), ['SMP' => ['Bendahara']], assignment: $assignment));

        foreach ([$this->picOf('SMP', 'Sarpras'), $this->picOf('SD'), $this->userWithRole(RoleSlug::AuditorSpi), $this->userWithRole(RoleSlug::SuperAdmin)] as $user) {
            $this->actingAsVerified($user)->get(route('permintaan-unit.show', $room))->assertNotFound();
            $this->actingAsVerified($user)->get(route('penugasan.permintaan.show', [$assignment, $room]))->assertNotFound();
            $this->actingAsVerified($user)->get(route('penugasan.permintaan.index', $assignment))->assertForbidden();
            $this->actingAsVerified($user)->get(route('penugasan.permintaan.create', $assignment))->assertForbidden();
        }

        $this->actingAsVerified($this->userWithRole(RoleSlug::SuperAdmin))->get(route('permintaan-unit.index'))->assertNotFound();
        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi))
            ->get(route('penugasan.permintaan.show', [Assignment::factory()->create(), $room]))
            ->assertNotFound();
    }
}
