<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use App\Services\Reports\ReportPdf;
use App\Services\Reports\RequestBatchReport;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman H-19. Yang tidak boleh mengekspor, yaitu Pengurus Yayasan, membaca dengan watermark identitasnya (US-60).
 *
 * @phpstan-import-type Report from RequestBatchReport
 */
trait RendersReports
{
    /**
     * @param  Report  $report
     * @param  array{back: array{href: string, label: string}, exportUrl: string|null}  $page
     */
    private function renderReport(array $report, User $user, array $page): Response
    {
        return Inertia::render('Laporan/Show', [
            'report' => $report,
            ...$page,
            'watermark' => $page['exportUrl'] === null ? "{$user->name} · {$user->email} · ".ReportPdf::timestamp() : null,
        ]);
    }

    /**
     * Laporan yang terlalu besar untuk satu PDF tetap bisa dibaca di layar.
     *
     * @param  Report  $report
     */
    private function redirectIfTooLarge(array $report, string $reportUrl): ?RedirectResponse
    {
        $rowCount = ReportPdf::rowCount($report);

        if ($rowCount <= ReportPdf::MaxRows) {
            return null;
        }

        Inertia::flash('warning', "Laporan ini berisi {$rowCount} baris, terlalu banyak untuk satu PDF (batasnya ".ReportPdf::MaxRows.'). Laporannya tetap bisa dibaca di halaman ini.');

        return redirect()->to($reportUrl);
    }
}
