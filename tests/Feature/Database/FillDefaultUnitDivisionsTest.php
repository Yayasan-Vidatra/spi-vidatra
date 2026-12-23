<?php

namespace Tests\Feature\Database;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\UnitDivision;
use App\Models\User;
use App\Services\AuditChainVerifier;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

/**
 * Bidang bawaan untuk database yang sudah berisi unit, dan PIC lama menjadi pemegang bidang kepala unit (US-37).
 */
class FillDefaultUnitDivisionsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function runMigration(): void
    {
        (require database_path('migrations/2026_12_23_050740_fill_default_unit_divisions.php'))->up();
    }

    public function test_existing_pic_becomes_unit_head_and_still_views_and_uploads_even_when_the_feature_is_on(): void
    {
        config(['peran.kepala_spi_atur_bidang' => true]);
        UnitDivision::query()->delete();
        $unit = Unit::query()->where('code', 'SMP')->sole();
        $pic = User::factory()->picOf($unit)->create();
        $auditor = User::factory()->withRole(RoleSlug::AuditorSpi)->create();
        $documentRequest = DocumentRequest::factory()->create(['unit_id' => $unit->id]);
        $item = RequestItem::factory()->for($documentRequest)->create();

        $this->runMigration();
        $this->runMigration();

        $this->assertSame(4, $unit->divisions()->count());
        $this->assertSame(['Kepala Sekolah'], $pic->divisions()->pluck('name')->all());
        $this->assertTrue($pic->fresh()->isUnitHead());
        $this->assertFalse($auditor->divisions()->exists());
        $this->assertTrue($pic->fresh()->can('viewForUnit', $documentRequest));
        $this->assertTrue($pic->fresh()->can('upload', $item));
        $log = AuditLog::query()->where('action', AuditAction::DivisionHolderAdded)->sole();
        $this->assertEquals(['name' => 'Kepala Sekolah', 'unit' => 'SMP', 'user_id' => $pic->id, 'email' => $pic->email, 'automatic' => true], $log->properties);
        $this->assertTrue(app(AuditChainVerifier::class)->verify()['is_valid']);
    }

    public function test_does_nothing_on_a_new_installation_without_units(): void
    {
        Unit::query()->delete();

        $this->runMigration();

        $this->assertDatabaseEmpty('unit_divisions');
    }
}
