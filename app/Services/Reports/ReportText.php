<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Penulisan tanggal, sel, dan jumlah yang sama di semua laporan gabungan, untuk layar maupun PDF.
 */
class ReportText
{
    /**
     * Tanggal kalender, misalnya tenggat, yang tidak bergantung zona waktu: "24 Desember 2026".
     */
    public static function date(?CarbonInterface $date): string
    {
        return $date === null ? '-' : $date->locale('id')->translatedFormat('j F Y');
    }

    /**
     * Tanggal suatu kejadian menurut zona waktu kerja yayasan.
     */
    public static function day(?CarbonInterface $moment): string
    {
        return $moment === null ? '-' : self::date($moment->toImmutable()->setTimezone(config('app.business_timezone')));
    }

    /**
     * Banyaknya hari kalender dari tenggat ke suatu waktu: 1 untuk sehari sesudahnya.
     */
    public static function daysAfter(CarbonInterface $dueDate, CarbonInterface $moment): int
    {
        $day = $moment->toImmutable()->setTimezone(config('app.business_timezone'))->toDateString();

        return (int) CarbonImmutable::parse($dueDate->toDateString())->diffInDays(CarbonImmutable::parse($day));
    }

    /**
     * Satu sel tabel: teks utama, keterangan kecil di bawahnya, warna status, dan tautan yang hanya ada di layar.
     *
     * @param  list<string|null>  $notes
     * @return array{text: string, notes: list<string>, tone: string|null, url: string|null}
     */
    public static function cell(string|int|null $text, array $notes = [], ?string $tone = null, ?string $url = null): array
    {
        return [
            'text' => $text === null || $text === '' ? '-' : (string) $text,
            'notes' => array_values(array_filter($notes)),
            'tone' => $tone,
            'url' => $url,
        ];
    }

    /**
     * @return array{label: string, value: string}
     */
    public static function fact(string $label, string|int|null $value): array
    {
        return ['label' => $label, 'value' => $value === null || $value === '' ? '-' : (string) $value];
    }
}
