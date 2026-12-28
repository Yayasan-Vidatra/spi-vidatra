<?php

namespace App\Policies;

use App\Enums\Classification;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Models\File;
use App\Models\FileVersion;
use App\Models\Folder;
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
     * Berkas di ruang permintaan dokumen tidak diungkap keberadaannya kepada yang tidak berhak (US-40), kecuali kepada
     * penerima share lama yang membacanya di H-10.
     */
    public function before(User $user, string $ability, mixed $file = null): ?Response
    {
        return $file instanceof File
            && $file->folder->isRequestFolder()
            && ! $this->canSee($user, $file)
            && ! $this->isListedForReader($user, $file)
            && $this->shareAccess->sharesCoveringFile($user, $file)->isEmpty()
                ? Response::denyAsNotFound()
                : null;
    }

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
     * Melihat nama dan status berkas di daftar. Lebih luas dari view: Pengurus Yayasan tidak membuka H-06 dan tidak mengunduh
     * (US-48).
     */
    public function browse(User $user, File $file): bool
    {
        return $this->view($user, $file) || $this->isListedForReader($user, $file);
    }

    /**
     * Mode baca saja ber-watermark (US-21) untuk penerima share di luar tim SPI, yaitu Pengurus Yayasan, PIC Unit, dan
     * Peninjau Tamu, serta Pengurus Yayasan yang memantau Permintaan Dokumen (US-48). Hanya versi terkini yang lolos pemindaian, dan hanya PDF atau gambar.
     */
    public function readShared(User $user, File $file): Response
    {
        $isReader = $this->isListedForReader($user, $file) || $this->shareAccess->sharesCoveringFile($user, $file)->isNotEmpty();

        if ($user->isSpiTeamMember() || $user->seesAllAssignments() || ! $isReader) {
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
     * penugasan ditutup. PIC Unit mengunduh dokumen unitnya di Permintaan Dokumen, termasuk yang berlabel Rahasia
     * (log deviasi). Penerima share di luar tim SPI hanya mengunduh bila pembagi mengizinkannya (Peninjau Tamu, US-19).
     */
    public function download(User $user, File $file, FileVersion $version): Response
    {
        $canReach = $this->view($user, $file) || $this->receivesDownloadableShare($user, $file);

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
     * Folder terkunci, terarsip, atau penugasan yang ditutup menolak versi baru, begitu juga dokumen permintaan yang
     * sudah Diterima.
     */
    public function uploadVersion(User $user, File $file): bool
    {
        return $this->view($user, $file)
            && Gate::forUser($user)->allows('uploadFile', $file->folder)
            && $file->requestItem?->status !== RequestItemStatus::Diterima;
    }

    /**
     * Mengubah nama atau memindahkan unggahan sendiri di ruang permintaan dokumen selama belum Diterima (US-42).
     */
    public function tidy(User $user, File $file): bool
    {
        return $file->folder->isRequestFolder() && $this->uploadVersion($user, $file) && $file->isUntouchedUploadOf($user);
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
     * menurunkan dari Rahasia hanya oleh Kepala SPI dan Dewan Pengawas. Label dokumen permintaan diatur tim SPI, bukan
     * unit yang mengunggahnya.
     */
    public function changeLabel(User $user, File $file, ?Classification $newClassification = null): bool
    {
        if (! $this->uploadVersion($user, $file)) {
            return false;
        }

        if ($file->folder->isRequestFolder() && Gate::forUser($user)->denies('conduct', $file->folder->documentRequest)) {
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
     * terarsip dan di penugasan yang ditutup (US-13, KF-13). Dokumen permintaan yang pernah Diterima dan berkas
     * yang ditautkan sebagai bukti tidak dihapus (US-52).
     */
    public function delete(User $user, File $file): bool
    {
        return $this->uploadVersion($user, $file)
            && $file->isUntouchedUploadOf($user)
            && ! $file->links()->exists();
    }

    /**
     * Mengajukan hapus berkas milik orang lain (Langkah 4a): Kepala SPI dan auditor yang menjalankan penugasannya, untuk
     * berkas yang tidak bisa ia hapus sendiri. Berkas baru dipindah ke Tempat Sampah setelah disetujui Dewan Pengawas.
     * Tidak untuk dokumen permintaan: unitnya yang menghapus unggahannya sendiri (US-42).
     */
    public function requestDeletion(User $user, File $file): bool
    {
        if ($file->folder->isRequestFolder() || ! $this->uploadVersion($user, $file) || $this->delete($user, $file)) {
            return false;
        }

        $assignment = $file->folder->assignment;

        return $assignment === null
            ? $user->hasRole(RoleSlug::KepalaSpi)
            : Gate::forUser($user)->allows('conduct', $assignment);
    }

    /**
     * Kepala SPI dan Dewan Pengawas memulihkan berkas dari Tempat Sampah (Rancangan r2 Bagian 4). Berkas dari
     * penugasan yang ditutup tetap di Tempat Sampah sampai penugasan dibuka kembali. Dokumen permintaan hanya dipulihkan
     * Kepala SPI, karena di sana Dewan Pengawas hanya melihat (PRD r3 Bagian 5).
     */
    public function restore(User $user, File $file): bool
    {
        return $file->trashed()
            && $this->managesTrashOf($user, $file)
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
            && $this->managesTrashOf($user, $file)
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
     * Folder yang terkunci, terarsip, atau milik penugasan yang ditutup tidak menerima berkas yang dipulihkan,
     * terlepas dari peran pemulih.
     */
    private function folderAcceptsChanges(Folder $folder): bool
    {
        return ! $folder->is_locked
            && ! $folder->isArchived()
            && ! (bool) $folder->relatedAssignment()?->isClosed();
    }

    private function managesTrashOf(User $user, File $file): bool
    {
        return $file->folder->isRequestFolder() ? $user->hasRole(RoleSlug::KepalaSpi) : $user->seesAllAssignments();
    }

    private function receivesDownloadableShare(User $user, File $file): bool
    {
        return $this->shareAccess->sharesCoveringFile($user, $file)->contains('allow_download', true);
    }

    /**
     * Berkas yang namanya tampil bagi Pengurus Yayasan di Permintaan Dokumen; yang Rahasia tidak tampil sama sekali.
     */
    private function isListedForReader(User $user, File $file): bool
    {
        return $user->isRequestReader()
            && ! $file->trashed()
            && $file->folder->isRequestFolder()
            && $file->classification !== Classification::Rahasia
            && Gate::forUser($user)->allows('browse', $file->folder);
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
