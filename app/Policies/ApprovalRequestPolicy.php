<?php

namespace App\Policies;

use App\Enums\RoleSlug;
use App\Models\ApprovalRequest;
use App\Models\User;

/**
 * Memutuskan pengajuan di H-09 (Langkah 4a): anggota Dewan Pengawas selain pengaju dan selain pemilik akun yang
 * diajukan, selama pengajuan belum lewat 7 hari. Anggota selain Ketua memutuskan sebagai pengganti dengan alasan wajib
 * (ApprovalRequest::needsSubstituteReason).
 */
class ApprovalRequestPolicy
{
    public function decide(User $user, ApprovalRequest $approvalRequest): bool
    {
        return $approvalRequest->isAwaitingDecision()
            && $user->hasRole(RoleSlug::DewanPengawas)
            && $approvalRequest->requested_by !== $user->id
            && ! ($approvalRequest->subject instanceof User && $approvalRequest->subject->is($user));
    }
}
