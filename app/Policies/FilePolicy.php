<?php

namespace App\Policies;

use App\Enums\Classification;
use App\Enums\RoleSlug;
use App\Models\File;
use App\Models\FileVersion;
use App\Models\Folder;
use App\Models\RequestItem;
use App\Models\User;
use App\Services\ShareAccess;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Hak akses berkas (US-09 sampai US-14) mengikuti FolderPolicy: berkas terlihat oleh yang boleh melihat
 * foldernya, dan berkas berlabel Rahasia hanya oleh yang punya akses Rahasia. Dicek di server di setiap
 * permintaan, termasuk lewat URL langsung dan signed URL.
 */
class FilePolicy
{
    public function __construct(private ShareAccess $shareAccess) {}

    /**
     * Pencarian berkas (US-14) dan Tempat Sampah (US-13): Dewan Pengawas, Kepala SPI, dan Auditor SPI.
     */
    public function viewAny(User $user): bool
    {
        return $user->seesAllAssignments() || $user->hasRole(RoleSlug::AuditorSpi);
    }

    /**
     * Berkas di Tempat Sampah tidak bisa dibuka atau diunduh, hanya dipulihkan. Auditor yang menerima share berkas
     * membuka H-06 (US-19); penerima di luar tim SPI hanya membaca lewat H-10.
     */
    public function view(User $user, File $file): bool
    {
        return ! $file->trashed()
            && ($this->canSee($user, $file) || ($user->isSpiTeamMember() && $this->shareAccess->sharesCoveringFile($user, $file)->isNotEmpty()));
    }

    /**
     * Mode baca saja ber-watermark di H-10 (US-21) untuk penerima share di luar tim SPI: Pengurus Yayasan, PIC Unit,
     * dan Peninjau Tamu. Hanya versi terkini yang lolos pemindaian, dan hanya PDF atau gambar.
     */
    public function readShared(User $user, File $file): Response
    {
        if ($user->isSpiTeamMember() || $user->seesAllAssignments() || $this->shareAccess->sharesCoveringFile($user, $file)->isEmpty()) {
            return Response::deny();
        }

        $version = $file->currentVersion;

        return match (true) {
            ! $version->hasPassedScan() => Response::deny('Berkas belum bisa dibuka karena belum dinyatakan bersih oleh pemindai antivirus.'),
            ! $version->isPreviewable() => Response::deny('Hanya PDF dan gambar yang bisa dibaca di sini. Minta SPI membagikan versi PDF-nya.'),
            default => Response::allow(),
        };
    }

    /**
     * Membagikan berkas (US-19) mengikuti aturan berbagi foldernya; berkas Rahasia hanya oleh Kepala SPI dan
     * Dewan Pengawas.
     */
    public function share(User $user, File $file): bool
    {
        return ! $file->trashed()
            && Gate::forUser($user)->allows('share', $file->folder)
            && ($user->seesAllAssignments() || ! $file->requiresEncryption());
    }

    /**
     * Isi berkas baru bisa diunduh setelah versinya lolos pemindaian antivirus. Tetap boleh saat
     * penugasan ditutup. PIC Unit juga boleh mengunduh berkas slot unitnya (US-16), termasuk yang berlabel
     * Rahasia karena itu dokumen unitnya sendiri (log deviasi), tanpa membuka H-06. Penerima share di luar tim SPI
     * hanya mengunduh bila pembagi mengizinkannya (Peninjau Tamu, US-19).
     */
    public function download(User $user, File $file, FileVersion $version): Response
    {
        $canReach = $this->view($user, $file) || $this->isSlotFileOfUsersUnit($user, $file) || $this->receivesDownloadableShare($user, $file);

        if ($version->file_id !== $file->id || ! $canReach) {
            return Response::deny();
        }

        return $version->hasPassedScan()
            ? Response::allow()
            : Response::deny('Berkas belum bisa dibuka karena belum dinyatakan bersih oleh pemindai antivirus.');
    }

    public function preview(User $user, File $file, FileVersion $version): Response
    {
        $download = $this->download($user, $file, $version);

        if ($download->denied()) {
            return $download;
        }

        return $version->isPreviewable()
            ? Response::allow()
            : Response::deny('Pratinjau hanya tersedia untuk PDF dan gambar.');
    }

    /**
     * Folder terkunci, terarsip, atau penugasan yang ditutup menolak versi baru.
     */
    public function uploadVersion(User $user, File $file): bool
    {
        return $this->view($user, $file) && Gate::forUser($user)->allows('uploadFile', $file->folder);
    }

    /**
     * Memulihkan berarti membuat versi baru dari isi versi lama yang bersih (US-10).
     */
    public function restoreVersion(User $user, File $file, FileVersion $version): bool
    {
        return $version->file_id === $file->id
            && $version->id !== $file->current_version_id
            && $version->hasPassedScan()
            && $this->uploadVersion($user, $file);
    }

    /**
     * Aturannya sama dengan label folder: label Rahasia hanya oleh yang punya akses Rahasia,
     * menurunkan dari Rahasia hanya oleh Kepala SPI dan Dewan Pengawas.
     */
    public function changeLabel(User $user, File $file, ?Classification $newClassification = null): bool
    {
        if (! $this->uploadVersion($user, $file)) {
            return false;
        }

        if ($newClassification === null) {
            return true;
        }

        if ($newClassification === Classification::Rahasia && ! Gate::forUser($user)->allows('accessConfidential', $file->folder)) {
            return false;
        }

        return ! $file->classification->isLoweredFromConfidential($newClassification)
            || $user->seesAllAssignments();
    }

    /**
     * Siapa pun yang boleh mengunggah ke foldernya hanya menghapus berkas yang semua versinya ia unggah
     * ("berkas miliknya", Rancangan r2 Bagian 4), agar pekerjaan orang lain tidak ikut terhapus. Menghapus berkas
     * milik orang lain lewat pengajuan (requestDeletion). Ditolak di folder terkunci atau
     * terarsip dan di penugasan yang ditutup (US-13, KF-13).
     */
    public function delete(User $user, File $file): bool
    {
        return $this->uploadVersion($user, $file)
            && ! $file->versions()->where('uploaded_by', '!=', $user->id)->exists();
    }

    /**
     * Mengajukan hapus berkas milik orang lain (Langkah 4a): Kepala SPI dan auditor yang menjalankan penugasannya, untuk
     * berkas yang tidak bisa ia hapus sendiri. Berkas baru dipindah ke Tempat Sampah setelah disetujui Dewan Pengawas.
     */
    public function requestDeletion(User $user, File $file): bool
    {
        if (! $this->uploadVersion($user, $file) || $this->delete($user, $file)) {
            return false;
        }

        $assignment = $file->folder->assignment;

        return $assignment === null
            ? $user->hasRole(RoleSlug::KepalaSpi)
            : Gate::forUser($user)->allows('conduct', $assignment);
    }

    /**
     * Kepala SPI dan Dewan Pengawas memulihkan berkas dari Tempat Sampah (Rancangan r2 Bagian 4). Berkas dari
     * penugasan yang ditutup tetap di Tempat Sampah sampai penugasan dibuka kembali.
     */
    public function restore(User $user, File $file): bool
    {
        return $file->trashed()
            && $user->seesAllAssignments()
            && $this->canSee($user, $file)
            && $this->folderAcceptsChanges($file->folder);
    }

    /**
     * Mengajukan hapus permanen (F-12 r2, Langkah 4a): Kepala SPI atau Dewan Pengawas, baru setelah 30 hari di Tempat
     * Sampah, dan tidak untuk berkas penugasan yang ditutup (KF-13). Berkas baru dihapus setelah disetujui Dewan Pengawas
     * selain pengaju di H-09.
     */
    public function forceDelete(User $user, File $file): bool
    {
        return $file->isReadyForPurge()
            && $user->seesAllAssignments()
            && $this->canSee($user, $file)
            && $this->folderAcceptsChanges($file->folder);
    }

    /**
     * Riwayat akses dari audit_logs di H-06 hanya untuk Dewan Pengawas.
     */
    public function viewAccessHistory(User $user, File $file): bool
    {
        return $user->hasRole(RoleSlug::DewanPengawas) && $this->view($user, $file);
    }

    /**
     * Hanya berkas slot itu sendiri; berkas lain di folder 02 dan salinan di 04 mengikuti aturan biasa.
     */
    private function isSlotFileOfUsersUnit(User $user, File $file): bool
    {
        if ($file->trashed() || ! $user->hasRole(RoleSlug::PicUnit) || $user->unit_id === null) {
            return false;
        }

        return RequestItem::query()
            ->where('file_id', $file->id)
            ->whereRelation('documentRequest', 'unit_id', $user->unit_id)
            ->exists();
    }

    /**
     * Folder yang terkunci, terarsip, atau milik penugasan yang ditutup tidak menerima berkas yang dipulihkan,
     * terlepas dari peran pemulih.
     */
    private function folderAcceptsChanges(Folder $folder): bool
    {
        return ! $folder->is_locked
            && ! $folder->isArchived()
            && ! $folder->isRequestFolder()
            && ! (bool) $folder->assignment?->isClosed();
    }

    private function receivesDownloadableShare(User $user, File $file): bool
    {
        return $this->shareAccess->sharesCoveringFile($user, $file)->contains('allow_download', true);
    }

    private function canSee(User $user, File $file): bool
    {
        if (! Gate::forUser($user)->allows('view', $file->folder)) {
            return false;
        }

        return $file->classification !== Classification::Rahasia
            || Gate::forUser($user)->allows('accessConfidential', $file->folder);
    }
}
