<?php

namespace App\Policies;

use App\Enums\Classification;
use App\Enums\RoleSlug;
use App\Enums\SharePermission;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Services\ShareAccess;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Hak akses folder (US-07): RBAC ditambah label klasifikasi, dicek di server di setiap permintaan.
 */
class FolderPolicy
{
    public function __construct(private ShareAccess $shareAccess) {}

    /**
     * Folder di ruang permintaan dokumen tidak diungkap keberadaannya kepada yang tidak berhak (US-40).
     */
    public function before(User $user, string $ability, mixed $folder = null): ?Response
    {
        return $folder instanceof Folder && $folder->isRequestFolder() && ! $this->browse($user, $folder)
            ? Response::denyAsNotFound()
            : null;
    }

    /**
     * Folder Rahasia, termasuk semua isinya, hanya terlihat oleh Dewan Pengawas, Kepala SPI, dan
     * auditor yang diberi akses Rahasia, ditambah auditor yang menerima share folder itu (US-19).
     */
    public function view(User $user, Folder $folder): bool
    {
        return $this->viewsDirectly($user, $folder) || $this->sharedPermission($user, $folder) !== null;
    }

    /**
     * Melihat daftar isi folder. Lebih luas dari view, yang juga membuka isi berkasnya: Pengurus Yayasan hanya melihat nama dan
     * status di ruang permintaan yang tidak Rahasia (US-48).
     */
    public function browse(User $user, Folder $folder): bool
    {
        return $this->view($user, $folder)
            || ($folder->isRequestFolder()
                && Gate::forUser($user)->allows('viewAsReader', $folder->documentRequest)
                && ! $folder->isWithinConfidential());
    }

    /**
     * Membagikan folder (US-19) oleh yang melihatnya tanpa lewat share, sehingga penerima tidak membagikan ulang.
     * Isi Rahasia hanya dibagikan Kepala SPI dan Dewan Pengawas, yang mengendalikan akses Rahasia (UC-04). Isi ruang
     * permintaan dokumen tidak dibagikan; share lama yang menunjuk langsung ke sana tetap berlaku.
     */
    public function share(User $user, Folder $folder): bool
    {
        if ($folder->isRequestFolder() || $folder->isArchived() || ! $this->viewsDirectly($user, $folder)) {
            return false;
        }

        return $user->seesAllAssignments() || ! $folder->isWithinConfidential();
    }

    private function viewsDirectly(User $user, Folder $folder): bool
    {
        if ($folder->isRequestFolder()) {
            return Gate::forUser($user)->allows('viewAsTeam', $folder->documentRequest)
                || $this->representsFolderDivision($user, $folder);
        }

        if ($folder->isGeneral()) {
            return $user->seesAllAssignments()
                || ($user->hasRole(RoleSlug::AuditorSpi) && ! $folder->isWithinConfidential());
        }

        if (! Gate::forUser($user)->allows('view', $folder->assignment)) {
            return false;
        }

        return ! $folder->isWithinConfidential()
            || Gate::forUser($user)->allows('accessConfidential', $folder->assignment);
    }

    public function createSubfolder(User $user, Folder $parent): bool
    {
        return $this->canModify($user, $parent);
    }

    public function rename(User $user, Folder $folder): bool
    {
        return ! $folder->isProtected() && $this->canModify($user, $folder) && $this->mayTidy($user, $folder);
    }

    public function move(User $user, Folder $folder): bool
    {
        return ! $folder->isProtected() && $this->canModify($user, $folder) && $this->mayTidy($user, $folder);
    }

    /**
     * Memindahkan folder keluar dari induk Rahasia sama dengan menurunkan klasifikasinya,
     * karena isinya menjadi terlihat oleh auditor tanpa akses Rahasia; hanya Kepala SPI dan Dewan Pengawas.
     */
    public function moveTo(User $user, Folder $folder, Folder $target): bool
    {
        if (! $this->move($user, $folder) || ! $this->createSubfolder($user, $target)) {
            return false;
        }

        // Di ruang permintaan, folder hanya berpindah di dalam bidang yang sama (US-42).
        if ($folder->document_request_id !== $target->document_request_id || $folder->unit_division_id !== $target->unit_division_id) {
            return false;
        }

        $leavesConfidentialParent = $folder->classification !== Classification::Rahasia
            && $folder->isWithinConfidential()
            && ! $target->isWithinConfidential();

        return ! $leavesConfidentialParent || $user->seesAllAssignments();
    }

    /**
     * Di ruang permintaan hanya folder yang belum pernah berisi, agar tidak ada berkas unit yang ikut tersembunyi.
     */
    public function archive(User $user, Folder $folder): bool
    {
        if ($folder->isProtected() || ! $this->canModify($user, $folder)) {
            return false;
        }

        return ! $folder->isRequestFolder()
            || ($folder->created_by === $user->id
                && ! $folder->children()->whereNull('archived_at')->exists()
                && ! $folder->files()->withTrashed()->exists());
    }

    /**
     * Without a target label this answers whether the user may change the label at all.
     * Auditor tanpa akses Rahasia tidak bisa memberi label Rahasia, dan hanya Kepala SPI dan Dewan Pengawas
     * yang bisa menurunkan label Rahasia. Label ruang permintaan mengikuti folder 02 penugasannya dan tidak diubah.
     */
    public function changeLabel(User $user, Folder $folder, ?Classification $newClassification = null): bool
    {
        if ($folder->isRequestFolder() || ! $this->canModify($user, $folder)) {
            return false;
        }

        if ($newClassification === null) {
            return true;
        }

        return $this->canApplyLabel($user, $folder, $folder->classification, $newClassification);
    }

    /**
     * Whether the user may give a folder under the given parent the requested label.
     */
    public function applyLabelUnder(User $user, Folder $parent, Classification $newClassification): bool
    {
        return $this->canApplyLabel($user, $parent, $parent->classification, $newClassification);
    }

    private function canApplyLabel(User $user, Folder $folder, Classification $currentClassification, Classification $newClassification): bool
    {
        if ($newClassification === Classification::Rahasia && ! $this->accessConfidential($user, $folder)) {
            return false;
        }

        return ! $currentClassification->isLoweredFromConfidential($newClassification)
            || $user->seesAllAssignments();
    }

    /**
     * Regulasi dan Pedoman serta Templat: dilihat Dewan Pengawas, Kepala SPI, dan Auditor SPI.
     */
    public function viewAnyGeneral(User $user): bool
    {
        return $user->seesAllAssignments() || $user->hasRole(RoleSlug::AuditorSpi);
    }

    /**
     * Mengunggah berkas mengikuti aturan perubahan folder (US-09).
     */
    public function uploadFile(User $user, Folder $folder): bool
    {
        return $this->canModify($user, $folder, SharePermission::Unggah);
    }

    /**
     * Whether the user may see content labelled Rahasia in this folder: Dewan Pengawas and Kepala SPI, or in an
     * assignment an auditor given confidential access.
     */
    public function accessConfidential(User $user, Folder $folder): bool
    {
        if ($folder->isRequestFolder()) {
            return Gate::forUser($user)->allows('accessConfidential', $folder->documentRequest->batch)
                || $this->representsFolderDivision($user, $folder)
                || $this->receivesConfidentialShare($user, $folder);
        }

        if ($folder->isGeneral()) {
            return $user->seesAllAssignments() || $this->receivesConfidentialShare($user, $folder);
        }

        return Gate::forUser($user)->allows('accessConfidential', $folder->assignment)
            || $this->receivesConfidentialShare($user, $folder);
    }

    /**
     * Share folder Rahasia membuka isi Rahasia di dalamnya; share folder lain tidak pernah mencakup folder Rahasia.
     */
    private function receivesConfidentialShare(User $user, Folder $folder): bool
    {
        return $folder->isWithinConfidential() && $this->sharedPermission($user, $folder) !== null;
    }

    /**
     * Hanya penerima di tim SPI yang membuka folder lewat halaman penugasan; penerima lain membaca lewat H-10.
     */
    private function sharedPermission(User $user, Folder $folder): ?SharePermission
    {
        return $user->isSpiTeamMember() ? $this->shareAccess->folderPermission($user, $folder) : null;
    }

    /**
     * Folder terkunci, folder terarsip, dan penugasan yang ditutup menolak semua perubahan. Penerima share dengan hak
     * unggah boleh mengunggah, dan dengan hak kelola boleh mengubah seperti auditor yang ditunjuk (US-19).
     * Folder umum di luar penugasan dikelola Kepala SPI, dan Dewan Pengawas selama hak operasionalnya aktif. Ruang
     * permintaan dokumen diisi tim SPI dan PIC bidangnya, di dalam folder bidang; share tidak memberi hak mengubahnya.
     */
    private function canModify(User $user, Folder $folder, SharePermission $sharedPermissionNeeded = SharePermission::Kelola): bool
    {
        if ($folder->is_locked || $folder->isArchived() || ! $this->view($user, $folder)) {
            return false;
        }

        if ($folder->isRequestFolder()) {
            return $folder->unit_division_id !== null
                && Gate::forUser($user)->allows('contribute', [$folder->documentRequest, $folder->unit_division_id]);
        }

        $modifiesDirectly = $folder->isGeneral()
            ? $user->hasRole(RoleSlug::KepalaSpi) || $user->hasOversightOperationalRights()
            : Gate::forUser($user)->allows('manageFolders', $folder->assignment);

        return $modifiesDirectly || ($this->sharedPermission($user, $folder)?->includes($sharedPermissionNeeded) ?? false);
    }

    private function representsFolderDivision(User $user, Folder $folder): bool
    {
        return Gate::forUser($user)->allows('representDivision', [$folder->documentRequest, $folder->unit_division_id]);
    }

    /**
     * Di ruang permintaan, folder hanya dirapikan pembuatnya, dan hanya bila semua isinya unggahannya sendiri yang belum
     * Diterima (US-42).
     */
    private function mayTidy(User $user, Folder $folder): bool
    {
        if (! $folder->isRequestFolder()) {
            return true;
        }

        return $folder->created_by === $user->id
            && $folder->selfAndDescendants()->every(fn (Folder $current): bool => $current->created_by === $user->id
                && $current->files()->with('requestItem')->get()->every(fn (File $file): bool => $file->isUntouchedUploadOf($user)));
    }
}
