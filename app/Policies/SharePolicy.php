<?php

namespace App\Policies;

use App\Enums\RoleSlug;
use App\Enums\ShareStatus;
use App\Models\Share;
use App\Models\User;

/**
 * Hak atas share (US-19). Dewan Pengawas dan Kepala SPI tidak menerima share karena sudah melihat semuanya, dan
 * Super Admin tidak membuka isi folder (Rancangan r2 Bagian 4).
 */
class SharePolicy
{
    /**
     * H-10 Dibagikan kepada Saya.
     */
    public function viewSharedWithMe(User $user): bool
    {
        return ! $user->seesAllAssignments() && ! $user->hasRole(RoleSlug::SuperAdmin);
    }

    /**
     * H-09 Persetujuan: semua anggota Dewan Pengawas.
     */
    public function viewApprovals(User $user): bool
    {
        return $user->hasRole(RoleSlug::DewanPengawas);
    }

    /**
     * Menyetujui atau menolak pengajuan berbagi Rahasia (US-20) oleh Dewan Pengawas selain pengajunya, selama
     * pengajuan belum lewat tanggal kedaluwarsanya. Anggota selain Ketua memutuskan sebagai pengganti dengan alasan
     * wajib (Share::needsSubstituteReason).
     */
    public function decide(User $user, Share $share): bool
    {
        return $share->status === ShareStatus::Menunggu
            && $share->expires_on->toDateString() >= Share::today()
            && $user->hasRole(RoleSlug::DewanPengawas)
            && $share->shared_by !== $user->id;
    }

    /**
     * Pembaginya sendiri, Kepala SPI, dan Dewan Pengawas, selama share masih Menunggu atau Aktif.
     */
    public function revoke(User $user, Share $share): bool
    {
        return $share->status->isOpen() && ($share->shared_by === $user->id || $user->seesAllAssignments());
    }
}
