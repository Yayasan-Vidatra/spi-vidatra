<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Enums\ShareStatus;
use App\Models\Share;
use App\Models\User;
use App\Notifications\ShareUpdated;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Keputusan Dewan Pengawas atas pengajuan berbagi Rahasia (US-20, UC-10). Disetujui: share Aktif dan penerima diberi
 * tahu. Ditolak: pengaju diberi tahu beserta alasannya. Keputusan pengganti Ketua dikirim juga ke Ketua.
 */
class DecideShare
{
    public function __construct(private AuditLogger $auditLogger, private CreateShare $createShare) {}

    public function handle(User $decider, Share $share, bool $approves, ?string $reason): void
    {
        $bySubstitute = $share->needsSubstituteReason($decider);
        $action = $approves ? AuditAction::ShareApproved : AuditAction::ShareRejected;

        DB::transaction(function () use ($decider, $share, $approves, $reason, $bySubstitute, $action): void {
            $share->forceFill([
                'status' => $approves ? ShareStatus::Aktif : ShareStatus::Ditolak,
                'decided_by' => $decider->id,
                'decided_at' => now(),
                'decision_reason' => $reason,
            ])->save();

            $this->auditLogger->record($action, $share, [
                ...$share->auditProperties(),
                'reason' => $reason,
                'by_substitute' => $bySubstitute,
            ]);
        });

        $verdict = $approves ? 'menyetujui' : 'menolak';
        $summary = "{$decider->name} {$verdict} pengajuan berbagi {$share->shareableName()} kepada {$share->recipientLabel()}.";
        $summaryWithReason = $reason === null ? $summary : "{$summary} Alasan: {$reason}";

        $share->sharer->notify(new ShareUpdated($share, $action, $summaryWithReason));

        if ($bySubstitute) {
            Notification::send(
                User::query()->activeWithRole(RoleSlug::DewanPengawas)->get()->filter->isOversightChair(),
                new ShareUpdated($share, $action, "Sebagai pengganti Ketua: {$summaryWithReason}"),
            );
        }

        if ($approves) {
            $this->createShare->notifyRecipients($share, $share->sharer);
        }
    }
}
