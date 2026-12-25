<?php

namespace App\Services\Reports;

use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;

/**
 * PDF laporan gabungan (US-60) dengan nama pengekspor dan waktunya di setiap halaman. Dibuat saat diminta dan tidak disimpan
 * di server.
 *
 * @phpstan-import-type Report from RequestBatchReport
 */
class ReportPdf
{
    /**
     * Baris tabel terbanyak dalam satu PDF. Seluruh dokumen disusun di memori: 600 baris memakai sekitar 200 MB, sedangkan
     * batas PHP di server 256 MB (deploy/install.sh).
     */
    public const int MaxRows = 600;

    private const int FooterFontSize = 7;

    /**
     * Tepi kiri dan kanan di templat (42px) dalam poin.
     */
    private const float SideMargin = 31.5;

    /**
     * @param  Report  $report
     */
    public function render(array $report, User $exporter): string
    {
        // Tempat metrik huruf disimpan; hilang bila cache framework dibersihkan.
        File::ensureDirectoryExists(config('dompdf.options.font_dir'), 0700);

        $exportedAt = self::timestamp();
        $pdf = Pdf::loadView('laporan.pdf', [
            'report' => $report,
            'exporter' => $exporter,
            'exportedAt' => $exportedAt,
            'logo' => 'data:image/png;base64,'.base64_encode(File::get(public_path('images/logo-vidatra.png'))),
        ]);
        $pdf->render();

        $canvas = $pdf->getDomPDF()->getCanvas();
        $font = $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans');
        $bottom = $canvas->get_height() - 32;
        $pageNumber = 'Halaman {PAGE_NUM} dari {PAGE_COUNT}';
        $pageCount = (string) $canvas->get_page_count();
        $pageNumberWidth = $pdf->getDomPDF()->getFontMetrics()->getTextWidth(strtr($pageNumber, ['{PAGE_NUM}' => $pageCount, '{PAGE_COUNT}' => $pageCount]), $font, self::FooterFontSize);
        $canvas->page_text(self::SideMargin, $bottom, "Diekspor oleh {$exporter->name} ({$exporter->email}) pada {$exportedAt}", $font, self::FooterFontSize, [0.35, 0.39, 0.45]);
        $canvas->page_text($canvas->get_width() - self::SideMargin - $pageNumberWidth, $bottom, $pageNumber, $font, self::FooterFontSize, [0.35, 0.39, 0.45]);

        return $pdf->output();
    }

    /**
     * @param  Report  $report
     */
    public static function rowCount(array $report): int
    {
        return array_sum(array_map(fn (array $section): int => array_sum(array_map(fn (array $table): int => count($table['rows']), $section['tables'])), $report['sections']));
    }

    public function download(string $contents, string $name): Response
    {
        // Nama permintaan ditulis pengguna, jadi karakter yang tidak aman untuk nama berkas dibuang.
        $fileName = trim((string) preg_replace('/[^\pL\pN._ -]+/u', ' ', $name)).' '.CarbonImmutable::now(config('app.business_timezone'))->format('Ymd-Hi').'.pdf';

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => response()->streamDownload(fn () => null, preg_replace('/ {2,}/', ' ', $fileName))->headers->get('Content-Disposition'),
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Waktu kerja yayasan, misalnya "25-12-2026 08:45 WITA"; dipakai juga di watermark layar.
     */
    public static function timestamp(): string
    {
        return CarbonImmutable::now(config('app.business_timezone'))->format('d-m-Y H:i T');
    }
}
