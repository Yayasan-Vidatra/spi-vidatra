<?php

namespace Tests\Concerns;

use App\Models\User;
use Inertia\Testing\AssertableInertia;

/**
 * Membaca laporan gabungan (H-19) sebagai teks: setiap sel ditulis "teks | keterangan".
 */
trait ReadsReports
{
    /**
     * @return array<string, mixed>
     */
    protected function report(string $url, User $reader): array
    {
        $report = [];
        $this->actingAsVerified($reader)->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$report): void {
            $page->component('Laporan/Show');
            $report = $page->toArray()['props']['report'];
        });

        return $report;
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, string>
     */
    protected function facts(array $report): array
    {
        return array_column($report['facts'], 'value', 'label');
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, string>
     */
    protected function totals(array $report): array
    {
        return array_column($report['totals'], 'value', 'label');
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<string|null>
     */
    protected function tableTitles(array $report, string $section): array
    {
        return array_column($this->section($report, $section)['tables'], 'title');
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<list<string>>
     */
    protected function rows(array $report, string $section, ?string $table = null): array
    {
        $tables = collect($this->section($report, $section)['tables']);
        $found = $tables->firstWhere('title', $table);
        $this->assertNotNull($found, "Tabel \"{$table}\" tidak ada di bagian \"{$section}\".");

        return $this->rowsOf($found);
    }

    /**
     * Seluruh isi laporan, untuk memastikan suatu nama tidak ada di mana pun.
     *
     * @param  array<string, mixed>  $report
     */
    protected function text(array $report): string
    {
        $text = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        foreach ($report['sections'] as $section) {
            foreach ($section['tables'] as $table) {
                $text .= "\n".implode("\n", array_map(fn (array $row): string => implode(' ; ', $row), $this->rowsOf($table)));
            }
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $table
     * @return list<list<string>>
     */
    private function rowsOf(array $table): array
    {
        return array_map(fn (array $row): array => array_map(fn (array $cell): string => implode(' | ', [$cell['text'], ...$cell['notes']]), $row), $table['rows']);
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function section(array $report, string $title): array
    {
        $section = collect($report['sections'])->firstWhere('title', $title);
        $this->assertNotNull($section, "Bagian \"{$title}\" tidak ada di laporan.");

        return $section;
    }
}
