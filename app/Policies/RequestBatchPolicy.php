<?php

namespace App\Policies;

use App\Enums\RoleSlug;
use App\Models\DocumentRequest;
use App\Models\RequestBatch;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Hak atas permintaan dokumen secara keseluruhan (PRD r3 Bagian 5). Kepala SPI dan Auditor SPI membuat dan mengurusnya;
 * Dewan Pengawas hanya melihat, juga saat config('peran.dewan_pengawas_operasional') aktif. Pengurus Yayasan membaca yang
 * tidak Rahasia bila config('peran.pengurus_baca_permintaan') aktif. Super Admin dan Peninjau Tamu tidak punya akses. Yang tidak berhak mendapat 404.
 */
class RequestBatchPolicy
{
    public function viewAny(User $user): Response
    {
        return $user->seesAllAssignments() || $user->hasRole(RoleSlug::AuditorSpi) || $user->isUnitPic() || $user->isRequestReader()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * SQL counterpart: RequestBatch::scopeVisibleTo().
     */
    public function view(User $user, RequestBatch $batch): Response
    {
        $canView = $this->viewAsTeam($user, $batch)
            || $batch->documentRequests->contains(fn (DocumentRequest $documentRequest): bool => Gate::forUser($user)->allows('view', $documentRequest));

        return $canView ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Melihat kartu semua unit (H-17) sebagai pengawas atau tim SPI, bukan sebagai unit yang diminta.
     */
    public function viewAsTeam(User $user, RequestBatch $batch): bool
    {
        return $user->seesAllAssignments() || $this->isVisibleToAuditor($user, $batch);
    }

    /**
     * Isi Rahasia: Kepala SPI, Dewan Pengawas, dan auditor yang punya akses Rahasia di penugasan terkait. Tanpa penugasan
     * terkait, auditor tidak pernah membukanya, termasuk pembuatnya. Unit pemilik dokumen diatur DocumentRequestPolicy.
     */
    public function accessConfidential(User $user, RequestBatch $batch): bool
    {
        return $user->seesAllAssignments()
            || ($batch->assignment !== null && Gate::forUser($user)->allows('accessConfidential', $batch->assignment));
    }

    /**
     * Laporan gabungan (US-58): tim SPI dan Dewan Pengawas, serta Pengurus Yayasan yang membacanya di layar. PIC tidak.
     */
    public function viewReport(User $user, RequestBatch $batch): Response
    {
        return $this->viewAsTeam($user, $batch) || ($user->isRequestReader() && $this->view($user, $batch)->allowed())
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Ekspor PDF (US-60) tidak untuk Pengurus Yayasan.
     */
    public function exportReport(User $user, RequestBatch $batch): Response
    {
        return $this->viewAsTeam($user, $batch) ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->hasRole(RoleSlug::KepalaSpi) || $user->hasRole(RoleSlug::AuditorSpi);
    }

    /**
     * Menambah isi, memeriksa, dan mengubah tenggat: Kepala SPI, dan auditor untuk permintaan yang boleh ia lihat, selama
     * penugasan terkait belum ditutup.
     */
    public function conduct(User $user, RequestBatch $batch): bool
    {
        return ! $batch->isReadOnly()
            && ($user->hasRole(RoleSlug::KepalaSpi) || $this->isVisibleToAuditor($user, $batch));
    }

    /**
     * SQL counterpart: RequestBatch::scopeVisibleToAuditor().
     */
    private function isVisibleToAuditor(User $user, RequestBatch $batch): bool
    {
        return $user->hasRole(RoleSlug::AuditorSpi)
            && (config('peran.auditor_lihat_semua_permintaan')
                || $batch->created_by === $user->id
                || $batch->assignment?->memberFor($user) !== null);
    }
}
