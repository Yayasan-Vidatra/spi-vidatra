<?php

namespace App\Policies;

use App\Enums\RoleSlug;
use App\Models\User;

/**
 * Hak melihat eskalasi tenggat Piagam (UC-17): Dewan Pengawas sebagai penerimanya, dan Kepala SPI yang diberi tahu.
 */
class EscalationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleSlug::DewanPengawas) || $user->hasRole(RoleSlug::KepalaSpi);
    }
}
