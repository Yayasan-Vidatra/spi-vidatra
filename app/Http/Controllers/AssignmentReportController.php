<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Controllers\Concerns\RendersReports;
use App\Models\Assignment;
use App\Services\AuditLogger;
use App\Services\Reports\AssignmentReport;
use App\Services\Reports\ReportPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H-19 laporan satu penugasan (US-59, US-60), dan daftarnya untuk Pengurus Yayasan, yang tidak membuka H-04.
 */
class AssignmentReportController extends Controller
{
    use RendersReports;

    public function __construct(private AssignmentReport $report, private AuditLogger $auditLogger) {}

    public function index(): Response
    {
        Gate::authorize('viewReportList', Assignment::class);

        return Inertia::render('Laporan/Penugasan', [
            'assignments' => Assignment::query()
                ->with('unit')
                ->orderBy('status')
                ->orderByDesc('year')
                ->orderByDesc('sequence_number')
                ->get()
                ->map(fn (Assignment $assignment): array => [
                    'id' => $assignment->id,
                    'code' => $assignment->code,
                    'title' => $assignment->title,
                    'unit' => $assignment->unit->name,
                    'status' => $assignment->status->value,
                    'status_label' => $assignment->status->label(),
                    'start_date' => $assignment->start_date->toDateString(),
                ]),
        ]);
    }

    public function show(Request $request, Assignment $assignment): Response
    {
        Gate::authorize('viewReport', $assignment);

        $user = $request->user();
        $report = $this->report->build($assignment, $user);
        $this->auditLogger->record(AuditAction::AssignmentReportViewed, $assignment, ['code' => $assignment->code]);

        return $this->renderReport($report, $user, [
            'back' => $user->can('view', $assignment)
                ? ['href' => route('penugasan.show', $assignment), 'label' => 'Kembali ke penugasan']
                : ['href' => route('laporan.penugasan.index'), 'label' => 'Kembali ke Laporan Penugasan'],
            'exportUrl' => $user->can('exportReport', $assignment) ? route('penugasan.laporan.pdf', $assignment) : null,
        ]);
    }

    public function export(Request $request, Assignment $assignment, ReportPdf $pdf): HttpResponse|RedirectResponse
    {
        Gate::authorize('exportReport', $assignment);

        $report = $this->report->build($assignment, $request->user());

        if ($redirect = $this->redirectIfTooLarge($report, route('penugasan.laporan', $assignment))) {
            return $redirect;
        }

        $contents = $pdf->render($report, $request->user());
        $this->auditLogger->record(AuditAction::AssignmentReportExported, $assignment, ['code' => $assignment->code]);

        return $pdf->download($contents, "Laporan {$assignment->code}");
    }
}
