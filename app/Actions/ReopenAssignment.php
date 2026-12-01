<?php

namespace App\Actions;

use App\Enums\AssignmentStatus;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\User;
use App\Notifications\AssignmentStatusChanged;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Membuka kembali penugasan yang ditutup setelah pengajuan Kepala SPI disetujui Dewan Pengawas (r2 Bagian 4,
 * Langkah 4a): folder tidak lagi terkunci, tercatat di log, dan Kepala SPI diberi tahu. Share Peninjau Tamu yang dicabut
 * saat penutupan tidak dipulihkan.
 */
class ReopenAssignment
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function handle(Assignment $assignment, User $approver, string $reason): void
    {
        DB::transaction(function () use ($assignment, $approver, $reason): void {
            $assignment->forceFill([
                'status' => AssignmentStatus::Aktif,
                'closed_at' => null,
                'closed_by' => null,
            ])->save();

            $assignment->folders()->update(['is_locked' => false]);

            $this->auditLogger->record(AuditAction::AssignmentReopened, $assignment, ['code' => $assignment->code, 'reason' => $reason], $approver);
        });

        DB::afterCommit(fn () => Notification::send(
            User::query()->activeWithRole(RoleSlug::KepalaSpi)->get(),
            new AssignmentStatusChanged($assignment, AuditAction::AssignmentReopened, $approver, $reason),
        ));
    }
}
