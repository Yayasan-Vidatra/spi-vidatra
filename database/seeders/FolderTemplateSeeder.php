<?php

namespace Database\Seeders;

use App\Enums\Classification;
use App\Enums\FolderPurpose;
use App\Models\FolderTemplate;
use Illuminate\Database\Seeder;

/**
 * Tujuh subfolder baku penugasan (Rancangan 9.1). Templat final dari SPI menyusul,
 * dan nanti bisa diubah dari Pengaturan (US-29).
 *
 * Hanya mengisi tabel yang masih kosong: templat ditambah, diubah, diurutkan ulang, dan dihapus dari H-13.
 */
class FolderTemplateSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (FolderTemplate::query()->exists()) {
            return;
        }

        $templates = [
            ['01 Perencanaan', 'Surat tugas, program kerja audit', null],
            ['02 Permintaan Dokumen', 'Permintaan ke unit yang terkait penugasan ini', FolderPurpose::PermintaanDokumen],
            ['03 Kertas Kerja', 'KKA, catatan auditor', null],
            ['04 Bukti Unit', 'Tautan ke dokumen unit yang sudah Diterima', FolderPurpose::BuktiUnit],
            ['05 Temuan dan Tanggapan', 'Temuan audit dan tanggapan unit', null],
            ['06 Daftar Keluaran Audit', 'Daftar keluaran dari audit ini', FolderPurpose::KeluaranAudit],
            ['07 Laporan', 'Draf dan laporan final', FolderPurpose::Laporan],
            ['08 Tindak Lanjut', 'Pemantauan rekomendasi', null],
        ];

        foreach ($templates as $index => [$name, $description, $purpose]) {
            $template = FolderTemplate::query()->create([
                'sort_order' => $index + 1,
                'name' => $name,
                'description' => $description,
                'default_classification' => Classification::Internal,
            ]);

            // Penanda dipakai aplikasi (FolderPurpose); tidak termasuk kolom yang bisa diubah di Pengaturan.
            $template->forceFill(['purpose' => $purpose])->save();
        }
    }
}
