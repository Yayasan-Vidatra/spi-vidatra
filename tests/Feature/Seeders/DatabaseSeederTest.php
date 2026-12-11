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
        Unit::query()->where('code', 'YYS')->delete();
        FolderTemplate::query()->where('sort_order', 7)->delete();
        FolderTemplate::query()->where('sort_order', 1)->update(['name' => '01 Persiapan']);
        Holiday::query()->whereDate('date', '2027-12-24')->delete();
        Holiday::query()->whereDate('date', '2027-01-01')->update(['description' => 'Tahun Baru']);
        $newStatement = ConfidentialityStatement::query()->create(['body' => 'Teks versi baru dari H-13.']);

        $this->seed();

        $this->assertSame('SD Vidatra', Unit::query()->where('code', 'SD')->value('name'));
        $this->assertFalse(Unit::query()->where('code', 'YYS')->exists());
        $this->assertSame(6, FolderTemplate::query()->count());
        $this->assertSame('01 Persiapan', FolderTemplate::query()->where('sort_order', 1)->value('name'));
        $this->assertFalse(Holiday::query()->whereDate('date', '2027-12-24')->exists());
        $this->assertSame('Tahun Baru', Holiday::query()->whereDate('date', '2027-01-01')->value('description'));
        $this->assertTrue(ConfidentialityStatement::current()->is($newStatement));
        $this->assertSame(2, ConfidentialityStatement::query()->count());
        $this->assertSame(7, Role::query()->count());
        $this->assertSame(2, Folder::query()->whereNull('assignment_id')->whereNull('parent_id')->count());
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
