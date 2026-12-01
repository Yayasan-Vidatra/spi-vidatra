<?php

namespace App\Enums;

/**
 * Status pengajuan di H-09 (US-22): Menunggu sampai disetujui, ditolak, atau batal karena lewat 7 hari.
 */
enum ApprovalStatus: string
{
    case Menunggu = 'menunggu';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';
    case Kedaluwarsa = 'kedaluwarsa';

    public function label(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu persetujuan',
            self::Disetujui => 'Disetujui',
            self::Ditolak => 'Ditolak',
            self::Kedaluwarsa => 'Batal (lewat 7 hari)',
        };
    }
}
