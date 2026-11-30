<?php

namespace App\Enums;

/**
 * Slug peran yang tersimpan di tabel `roles`.
 *
 * Enum ini hanya dipakai untuk merujuk peran dari kode; atribut peran
 * (nama, kewajiban 2FA) tetap berasal dari basis data.
 */
enum RoleSlug: string
{
    case DewanPengawas = 'dewan-pengawas';
    case KepalaSpi = 'kepala-spi';
    case AuditorSpi = 'auditor-spi';
    case PicUnit = 'pic-unit';
    case PengurusYayasan = 'pengurus-yayasan';
    case PeninjauTamu = 'peninjau-tamu';
    case SuperAdmin = 'super-admin';

    /**
     * Baca "kepala-spi+auditor-spi" menjadi daftar peran berurutan seperti enum ini, tanpa duplikat; null bila
     * ada bagian yang bukan peran.
     *
     * @return list<self>|null
     */
    public static function tryFromCombination(string $value): ?array
    {
        $roleSlugs = array_map(fn (string $part): ?self => self::tryFrom(trim($part)), explode('+', $value));

        if (in_array(null, $roleSlugs, true)) {
            return null;
        }

        return array_values(array_filter(self::cases(), fn (self $case): bool => in_array($case, $roleSlugs, true)));
    }

    /**
     * Satu akun memegang satu peran, kecuali Auditor Internal yang sementara memegang Kepala SPI dan Auditor SPI
     * (Rancangan r2 Bagian 2). Dipakai DemoAccountSeeder, akun:tetapkan-peran, dan nanti pengajuan peran (US-22).
     *
     * @param  list<self>  $roleSlugs
     */
    public static function combinationRefusal(array $roleSlugs): ?string
    {
        if (count($roleSlugs) <= 1 || $roleSlugs === [self::KepalaSpi, self::AuditorSpi]) {
            return null;
        }

        return sprintf(
            'Kombinasi peran %s tidak diizinkan. Satu akun hanya memegang satu peran, kecuali %s (Auditor Internal, Rancangan r2 Bagian 2).',
            self::combinationLabel($roleSlugs),
            self::combinationLabel([self::KepalaSpi, self::AuditorSpi]),
        );
    }

    /**
     * @param  list<self>  $roleSlugs
     */
    public static function combinationLabel(array $roleSlugs): string
    {
        return implode('+', array_map(fn (self $roleSlug): string => $roleSlug->value, $roleSlugs));
    }
}
