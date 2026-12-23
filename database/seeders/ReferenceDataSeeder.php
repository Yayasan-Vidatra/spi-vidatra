<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Data baku yang dibutuhkan aplikasi dan test: peran, unit dan bidangnya, templat folder, folder umum, dan hari libur.
 */
class ReferenceDataSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            UnitSeeder::class,
            UnitDivisionSeeder::class,
            FolderTemplateSeeder::class,
            FolderSeeder::class,
            HolidaySeeder::class,
        ]);
    }
}
