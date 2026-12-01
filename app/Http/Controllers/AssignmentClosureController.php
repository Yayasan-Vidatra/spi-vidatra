<?php

namespace App\Http\Controllers;

use App\Enums\AssignmentStatus;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Enums\ShareStatus;
use App\Http\Requests\ReopenAssignmentRequest;
use App\Models\Assignment;
use App\Models\Share;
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
 * Menutup penugasan oleh Kepala SPI, dengan Dewan Pengawas diberi tahu dan akses Peninjau Tamu dicabut (US-08, UC-13),
 * dan membuka kembali oleh Dewan Pengawas dengan alasan wajib, dengan Kepala SPI diberi tahu (sementara sampai
 * Langkah 4, log deviasi).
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

            $this->revokeGuestReviewerShares($request, $assignment);
        });

        Notification::send(
            User::query()->activeWithRole(RoleSlug::DewanPengawas)->get(),
            new AssignmentStatusChanged($assignment, AuditAction::AssignmentClosed, $request->user()),
        );

        Inertia::flash('success', 'Penugasan ditutup. Semua folder kini baca saja, akses Peninjau Tamu dicabut, dan penugasan pindah ke Arsip.');

        return redirect()->route('penugasan.show', $assignment);
    }

    /**
     * Share Peninjau Tamu di penugasan ini dicabut dan tidak dipulihkan saat penugasan dibuka kembali. Share lain tetap,
     * agar laporan final tetap bisa dibaca; hak unggah dan kelola tidak berlaku karena folder terkunci.
     */
    private function revokeGuestReviewerShares(Request $request, Assignment $assignment): void
    {
        Share::query()
            ->open()
            ->withinAssignment($assignment)
            ->whereNotNull('recipient_user_id')
            ->with(['shareable', 'recipientUser.roles'])
            ->get()
            ->filter->isForGuestReviewer()
            ->each(function (Share $share) use ($request): void {
                $share->end(ShareStatus::Dicabut, $request->user());

                $this->auditLogger->record(AuditAction::ShareRevoked, $share, [...$share->auditProperties(), 'reason' => 'penugasan_ditutup']);
            });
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
