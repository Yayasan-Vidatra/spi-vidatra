<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * Unit yayasan (Rancangan 9.2). Kode singkat dipakai di kode penugasan.
 *
 * Hanya mengisi tabel yang masih kosong: unit diubah dan dihapus dari H-13, jadi menjalankan ulang seeder tidak boleh
 * menimpa nama atau memunculkan lagi unit yang sudah dihapus.
 */
class UnitSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (Unit::query()->exists()) {
            return;
        }

        $units = [
            'SD' => 'SD YPVDP',
            'SMP' => 'SMP YPVDP',
            'SMA' => 'SMA YPVDP',
            'PH' => 'Pelaksana Harian',
            'YYS' => 'Yayasan',
        ];

        foreach ($units as $code => $name) {
            Unit::query()->create(['code' => $code, 'name' => $name]);
        }
    }
}
