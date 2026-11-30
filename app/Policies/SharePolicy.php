<?php

namespace App\Policies;

use App\Enums\RoleSlug;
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
     * Pembaginya sendiri, Kepala SPI, dan Dewan Pengawas, selama share masih Menunggu atau Aktif.
     */
    public function revoke(User $user, Share $share): bool
    {
        return $share->status->isOpen() && ($share->shared_by === $user->id || $user->seesAllAssignments());
    }
}
