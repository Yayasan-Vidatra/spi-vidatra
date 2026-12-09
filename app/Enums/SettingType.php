<?php

namespace App\Enums;

/**
 * Pengaturan H-13 yang berlaku setelah pengajuan ubah_pengaturan disetujui Dewan Pengawas (US-29, r2 6.8, log deviasi).
 * Unit dan hari libur diubah langsung oleh Super Admin, jadi tidak ada di sini.
 */
enum SettingType: string
{
    case Kerahasiaan = 'kerahasiaan';
    case Unggahan = 'unggahan';
    case Templat = 'templat';

    public function label(): string
    {
        return match ($this) {
            self::Kerahasiaan => 'teks pernyataan kerahasiaan',
            self::Unggahan => 'jenis berkas dan batas ukuran unggahan',
            self::Templat => 'templat subfolder penugasan',
        };
    }
}
