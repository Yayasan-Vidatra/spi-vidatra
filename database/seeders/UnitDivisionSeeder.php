<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * Bidang bawaan setiap unit (PRD r3 M8).
 *
 * Hanya mengisi unit yang belum punya bidang: bidang diubah dan dihapus dari H-18, jadi menjalankan ulang seeder tidak
 * boleh memunculkan lagi bidang yang sudah diganti nama atau dihapus. Bidang kepala unit tidak bisa dihapus, sehingga
 * unit yang pernah diisi selalu dilewati.
 */
class UnitDivisionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Unit::query()->doesntHave('divisions')->get()->each->addDefaultDivisions();
    }
}
