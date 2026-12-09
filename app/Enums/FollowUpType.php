<?php

namespace App\Enums;

use App\Services\WorkingCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Tindak lanjut bertenggat Piagam (F-21, Pasal 20 dan 22): tanggapan atas rancangan LHA 10 hari kerja, rencana aksi atas
 * LHA final 30 hari kalender, dan tindak lanjut temuan berisiko tinggi 10 hari kerja sejak temuan disampaikan ke unit.
 */
enum FollowUpType: string
{
    case TanggapanRancanganLha = 'tanggapan_rancangan_lha';
    case RencanaAksi = 'rencana_aksi';
    case TemuanRisikoTinggi = 'temuan_risiko_tinggi';

    public function label(): string
    {
        return match ($this) {
            self::TanggapanRancanganLha => 'Tanggapan rancangan LHA',
            self::RencanaAksi => 'Rencana aksi atas LHA final',
            self::TemuanRisikoTinggi => 'Tindak lanjut temuan berisiko tinggi',
        };
    }

    /**
     * Label tanggal yang dicatat Kepala SPI.
     */
    public function deliveredLabel(): string
    {
        return match ($this) {
            self::TanggapanRancanganLha => 'Rancangan LHA disampaikan',
            self::RencanaAksi => 'LHA final disampaikan',
            self::TemuanRisikoTinggi => 'Temuan disampaikan ke unit',
        };
    }

    /**
     * deliveredLabel() di tengah kalimat ("... sejak rancangan LHA disampaikan"), singkatan tetap kapital.
     */
    public function deliveredPhrase(): string
    {
        return match ($this) {
            self::TanggapanRancanganLha => 'rancangan LHA disampaikan',
            self::RencanaAksi => 'LHA final disampaikan',
            self::TemuanRisikoTinggi => 'temuan disampaikan ke unit',
        };
    }

    public function termLabel(): string
    {
        return match ($this) {
            self::TanggapanRancanganLha, self::TemuanRisikoTinggi => '10 hari kerja',
            self::RencanaAksi => '30 hari kalender',
        };
    }

    public function dueOn(CarbonInterface $deliveredOn, WorkingCalendar $calendar): CarbonImmutable
    {
        return match ($this) {
            self::TanggapanRancanganLha, self::TemuanRisikoTinggi => $calendar->addWorkingDays($deliveredOn, 10),
            self::RencanaAksi => CarbonImmutable::parse($deliveredOn->toDateString())->addDays(30),
        };
    }
}
