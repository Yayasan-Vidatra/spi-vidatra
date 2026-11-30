<?php

namespace App\Http\Controllers;

use App\Enums\AssignmentStatus;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Http\Requests\ReopenAssignmentRequest;
use App\Models\Assignment;
use App\Models\User;
use App\Notifications\AssignmentStatusChanged;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;

/**
 * Menutup penugasan oleh Kepala SPI, dengan Dewan Pengawas diberi tahu (US-08, UC-13), dan membuka kembali oleh
 * Dewan Pengawas dengan alasan wajib, dengan Kepala SPI diberi tahu (sementara sampai Langkah 4, log deviasi).
 */
class AssignmentClosureController extends Controller
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function store(Request $request, Assignment $assignment): RedirectResponse
    {
        Gate::authorize('close', $assignment);

        DB::transaction(function () use ($request, $assignment): void {
            $assignment->forceFill([
                'status' => AssignmentStatus::Ditutup,
                'closed_at' => now(),
                'closed_by' => $request->user()->id,
            ])->save();

            $assignment->folders()->update(['is_locked' => true]);

            $this->auditLogger->record(AuditAction::AssignmentClosed, $assignment, ['code' => $assignment->code]);
        });

        Notification::send(
            User::query()->activeWithRole(RoleSlug::DewanPengawas)->get(),
            new AssignmentStatusChanged($assignment, AuditAction::AssignmentClosed, $request->user()),
        );

        Inertia::flash('success', 'Penugasan ditutup. Semua folder kini baca saja dan penugasan pindah ke Arsip.');

        return redirect()->route('penugasan.show', $assignment);
    }

    public function destroy(ReopenAssignmentRequest $request, Assignment $assignment): RedirectResponse
    {
        $reason = $request->validated('reason');

        DB::transaction(function () use ($assignment, $reason): void {
            $assignment->forceFill([
                'status' => AssignmentStatus::Aktif,
                'closed_at' => null,
                'closed_by' => null,
            ])->save();

            $assignment->folders()->update(['is_locked' => false]);

            $this->auditLogger->record(AuditAction::AssignmentReopened, $assignment, ['code' => $assignment->code, 'reason' => $reason]);
        });

        Notification::send(
            User::query()->activeWithRole(RoleSlug::KepalaSpi)->get(),
            new AssignmentStatusChanged($assignment, AuditAction::AssignmentReopened, $request->user(), $reason),
        );

        Inertia::flash('success', 'Penugasan dibuka kembali. Kepala SPI diberi tahu beserta alasannya.');

        return redirect()->route('penugasan.show', $assignment);
    }
}
