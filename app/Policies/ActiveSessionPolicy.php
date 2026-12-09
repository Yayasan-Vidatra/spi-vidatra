<?php

namespace App\Policies;

use App\Enums\RoleSlug;
use App\Models\User;

/**
 * Daftar sesi aktif dan pencabutan sesi (US-04): Super Admin di H-12 dan Dewan Pengawas di halaman Sesi Aktif.
 */
class ActiveSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleSlug::SuperAdmin) || $user->hasRole(RoleSlug::DewanPengawas);
    }

    public function revoke(User $user): bool
    {
        return $this->viewAny($user);
    }
}
