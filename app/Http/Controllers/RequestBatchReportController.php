<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Controllers\Concerns\RendersReports;
use App\Models\RequestBatch;
use App\Services\AuditLogger;
use App\Services\Reports\ReportPdf;
use App\Services\Reports\RequestBatchReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Response;

/**
 * H-19 laporan satu permintaan dokumen (US-58, US-60).
 */
class RequestBatchReportController extends Controller
{
    use RendersReports;

    public function __construct(private RequestBatchReport $report, private AuditLogger $auditLogger) {}

    public function show(Request $request, RequestBatch $batch): Response
    {
        Gate::authorize('viewReport', $batch);

        $user = $request->user();
        $report = $this->report->build($batch, $user);
        $this->auditLogger->record(AuditAction::RequestReportViewed, $batch, ['name' => $batch->name]);

        return $this->renderReport($report, $user, [
            'back' => ['href' => route('permintaan-dokumen.show', $batch), 'label' => 'Kembali ke permintaan'],
            'exportUrl' => $user->can('exportReport', $batch) ? route('permintaan-dokumen.laporan.pdf', $batch) : null,
        ]);
    }

    public function export(Request $request, RequestBatch $batch, ReportPdf $pdf): HttpResponse|RedirectResponse
    {
        Gate::authorize('exportReport', $batch);

        $report = $this->report->build($batch, $request->user());

        if ($redirect = $this->redirectIfTooLarge($report, route('permintaan-dokumen.laporan', $batch))) {
            return $redirect;
        }

        $contents = $pdf->render($report, $request->user());
        $this->auditLogger->record(AuditAction::RequestReportExported, $batch, ['name' => $batch->name]);

        return $pdf->download($contents, "Laporan {$batch->name}");
    }
}
