<?php

namespace App\Enums;

/**
 * Jenis eskalasi tenggat Piagam ke Dewan Pengawas (F-21, UC-17): slot permintaan dokumen dan tindak lanjut (tanggapan
 * rancangan LHA, rencana aksi, temuan berisiko tinggi; Langkah 5a).
 */
enum EscalationType: string
{
    /**
     * Slot permintaan dokumen yang belum Diterima 10 hari kerja setelah tenggat (Piagam Pasal 17 ayat (2)).
     */
    case PermintaanDokumen = 'permintaan_dokumen';

    /**
     * Tindak lanjut yang melewati tenggatnya dan belum ditandai selesai Kepala SPI (Piagam Pasal 20 dan 22).
     */
    case TindakLanjut = 'tindak_lanjut';

    public function label(): string
    {
        return match ($this) {
            self::PermintaanDokumen => 'Permintaan dokumen',
            self::TindakLanjut => 'Tindak lanjut',
        };
    }
}
