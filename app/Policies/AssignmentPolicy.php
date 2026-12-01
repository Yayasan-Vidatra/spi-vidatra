<?php

namespace App\Policies;

use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\User;
use App\Services\ShareAccess;

/**
 * Hak akses penugasan sesuai Rancangan r2 Bagian 4 (P1): Kepala SPI memiliki ruang kerja SPI dan melihat semua
 * penugasan termasuk yang Rahasia; Auditor SPI hanya penugasan tempat ia ditunjuk; Dewan Pengawas mengawasi
 * semua penugasan. Hak operasional Dewan Pengawas mengikuti config('peran.dewan_pengawas_operasional').
 * Super Admin, Pengurus Yayasan, PIC Unit, dan Peninjau Tamu belum punya akses ke penugasan.
 */
class AssignmentPolicy
{
    public function __construct(private ShareAccess $shareAccess) {}

    public function viewAny(User $user): bool
    {
        return $user->seesAllAssignments() || $user->hasRole(RoleSlug::AuditorSpi);
    }

    /**
     * Auditor hanya melihat penugasan tempat ia ditunjuk (US-06).
     */
    public function view(User $user, Assignment $assignment): bool
    {
        return $user->seesAllAssignments() || $this->isAssignedAuditor($user, $assignment);
    }

    /**
     * Auditor yang menerima share folder penugasan ini membuka H-05 dengan pohon folder terbatas pada yang dibagikan,
     * tanpa daftar auditor dan permintaan dokumen (US-19).
     */
    public function viewShared(User $user, Assignment $assignment): bool
    {
        return $user->isSpiTeamMember() && $this->shareAccess->hasFolderShareInAssignment($user, $assignment->id);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(RoleSlug::KepalaSpi);
    }

    public function close(User $user, Assignment $assignment): bool
    {
        return $user->hasRole(RoleSlug::KepalaSpi) && ! $assignment->isClosed();
    }

    /**
     * Untuk sementara Dewan Pengawas membuka kembali langsung dengan alasan wajib, dan Kepala SPI diberi tahu
     * (log deviasi). Di Langkah 4 menjadi pengajuan Kepala SPI yang disetujui Dewan Pengawas.
     */
    public function reopen(User $user, Assignment $assignment): bool
    {
        return $user->hasRole(RoleSlug::DewanPengawas) && $assignment->isClosed();
    }

    /**
     * Menunjuk, mencabut, dan mengatur akses Rahasia auditor (US-06, US-07, UC-04).
     */
    public function manageMembers(User $user, Assignment $assignment): bool
    {
        return $user->hasRole(RoleSlug::KepalaSpi) && ! $assignment->isClosed();
    }

    /**
     * Kepala SPI dan Dewan Pengawas melihat semua isi Rahasia; auditor hanya jika diberi akses oleh Kepala SPI.
     */
    public function accessConfidential(User $user, Assignment $assignment): bool
    {
        return $user->seesAllAssignments()
            || ($this->isAssignedAuditor($user, $assignment) && (bool) $assignment->memberFor($user)?->can_access_confidential);
    }

    /**
     * Menjalankan penugasan aktif: Kepala SPI dan auditor yang ditunjuk. Dipakai untuk memeriksa slot dan
     * mengubah tenggat permintaan dokumen (Rancangan r2 Bagian 11), yang tidak lagi dilakukan Dewan Pengawas.
     */
    public function conduct(User $user, Assignment $assignment): bool
    {
        return ! $assignment->isClosed()
            && ($user->hasRole(RoleSlug::KepalaSpi) || $this->isAssignedAuditor($user, $assignment));
    }

    /**
     * Mengelola folder dan berkas di dalam penugasan aktif: yang menjalankan penugasan, ditambah Dewan Pengawas
     * selama hak operasionalnya aktif.
     */
    public function manageFolders(User $user, Assignment $assignment): bool
    {
        return $this->conduct($user, $assignment)
            || (! $assignment->isClosed() && $user->hasOversightOperationalRights());
    }

    private function isAssignedAuditor(User $user, Assignment $assignment): bool
    {
        return $user->hasRole(RoleSlug::AuditorSpi) && $assignment->memberFor($user) !== null;
    }
}
