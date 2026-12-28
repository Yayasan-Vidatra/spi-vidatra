<?php

namespace Tests\Feature\Seeders;

use App\Enums\HolidayType;
use App\Models\ConfidentialityStatement;
use App\Models\Folder;
use App\Models\FolderTemplate;
use App\Models\Holiday;
use App\Models\Role;
use App\Models\Unit;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

/**
 * update.sh menjalankan db:seed --force di setiap deploy, jadi seeder tidak boleh menimpa atau memunculkan lagi
 * data yang diubah dari H-13.
 */
class DatabaseSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_re_running_keeps_changes_made_from_settings(): void
    {
        $this->seed();
        Unit::query()->where('code', 'SD')->update(['name' => 'SD Vidatra']);
        Unit::query()->where('code', 'PH')->delete();
        FolderTemplate::query()->where('sort_order', 7)->delete();
        FolderTemplate::query()->where('sort_order', 1)->update(['name' => '01 Persiapan']);
        Holiday::query()->whereDate('date', '2027-12-24')->delete();
        Holiday::query()->whereDate('date', '2027-01-01')->update(['description' => 'Tahun Baru']);
        $newStatement = ConfidentialityStatement::query()->create(['body' => 'Teks versi baru dari H-13.']);

        $this->seed();

        $this->assertSame('SD Vidatra', Unit::query()->where('code', 'SD')->value('name'));
        $this->assertFalse(Unit::query()->where('code', 'PH')->exists());
        $this->assertSame(7, FolderTemplate::query()->count());
        $this->assertSame('01 Persiapan', FolderTemplate::query()->where('sort_order', 1)->value('name'));
        $this->assertFalse(Holiday::query()->whereDate('date', '2027-12-24')->exists());
        $this->assertSame('Tahun Baru', Holiday::query()->whereDate('date', '2027-01-01')->value('description'));
        $this->assertTrue(ConfidentialityStatement::current()->is($newStatement));
        $this->assertSame(2, ConfidentialityStatement::query()->count());
        $this->assertSame(7, Role::query()->count());
        $this->assertSame(2, Folder::query()->whereNull('assignment_id')->whereNull('parent_id')->count());
    }

    public function test_fills_default_divisions_once_and_keeps_changes_made_by_kepala_spi(): void
    {
        $this->seed();
        $unit = Unit::query()->where('code', 'PH')->sole();
        $this->assertSame(['Ketua Harian', 'Sarpras', 'Pendidikan', 'Keuangan'], $unit->divisions()->orderBy('id')->pluck('name')->all());
        $this->assertSame(['Ketua Harian'], $unit->divisions()->where('is_head', true)->pluck('name')->all());
        $unit->divisions()->where('name', 'Sarpras')->update(['name' => 'Sarana']);
        $unit->divisions()->where('name', 'Keuangan')->delete();

        $this->seed();

        $this->assertSame(['Ketua Harian', 'Sarana', 'Pendidikan'], $unit->divisions()->orderBy('id')->pluck('name')->all());
        foreach (['SD', 'SMP', 'SMA'] as $code) {
            $this->assertSame(
                ['Kepala Sekolah', 'Sarpras', 'Pendidikan', 'Bendahara'],
                Unit::query()->where('code', $code)->sole()->divisions()->orderBy('id')->pluck('name')->all(),
            );
        }
    }

    public function test_fills_holidays_for_a_year_that_has_none(): void
    {
        Holiday::query()->delete();
        Holiday::query()->create(['date' => '2026-12-31', 'type' => HolidayType::CutiBersama, 'description' => 'Tambahan dari H-13']);

        $this->seed();

        $this->assertTrue(Holiday::query()->whereDate('date', '2027-03-10')->exists());
        $this->assertFalse(Holiday::query()->whereDate('date', '2026-12-25')->exists());
    }
}
