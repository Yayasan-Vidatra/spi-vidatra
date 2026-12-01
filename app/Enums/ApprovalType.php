<?php

namespace App\Enums;

/**
 * Jenis pengajuan yang disetujui Dewan Pengawas di H-09 (Langkah 4a). Perubahan akun diajukan Super Admin (US-22);
 * buka kunci, hapus permanen, dan hapus berkas milik orang lain menggantikan alur sementara Langkah 2b.
 */
enum ApprovalType: string
{
    case PerubahanPeran = 'perubahan_peran';
    case ResetDuaFaktor = 'reset_2fa';
    case NonaktifkanAkun = 'nonaktifkan_akun';
    case BukaKunciPenugasan = 'buka_kunci_penugasan';
    case HapusPermanen = 'hapus_permanen';
    case HapusBerkas = 'hapus_berkas';

    public function label(): string
    {
        return match ($this) {
            self::PerubahanPeran => 'Perubahan peran',
            self::ResetDuaFaktor => 'Reset 2FA',
            self::NonaktifkanAkun => 'Nonaktifkan akun',
            self::BukaKunciPenugasan => 'Buka kunci penugasan',
            self::HapusPermanen => 'Hapus permanen',
            self::HapusBerkas => 'Hapus berkas milik orang lain',
        };
    }

    /**
     * Perubahan akun adalah aksi sensitif yang diperingatkan ke Dewan Pengawas dan tim SPI (US-23).
     */
    public function isAccountChange(): bool
    {
        return in_array($this, [self::PerubahanPeran, self::ResetDuaFaktor, self::NonaktifkanAkun], true);
    }
}
