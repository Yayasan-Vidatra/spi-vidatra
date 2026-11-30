<?php

namespace App\Enums;

/**
 * Status berbagi (UC-09, UC-10): berbagi Rahasia ke luar tim SPI Menunggu persetujuan Dewan Pengawas, yang lain
 * langsung Aktif sampai tanggal kedaluwarsa, dicabut, atau ditolak.
 */
enum ShareStatus: string
{
    case Menunggu = 'menunggu';
    case Aktif = 'aktif';
    case Ditolak = 'ditolak';
    case Dicabut = 'dicabut';
    case Kedaluwarsa = 'kedaluwarsa';

    public function label(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu persetujuan',
            self::Aktif => 'Aktif',
            self::Ditolak => 'Ditolak',
            self::Dicabut => 'Dicabut',
            self::Kedaluwarsa => 'Kedaluwarsa',
        };
    }

    public function isOpen(): bool
    {
        return $this === self::Menunggu || $this === self::Aktif;
    }
}
