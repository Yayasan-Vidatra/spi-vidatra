<?php

namespace App\Policies;

use App\Enums\RoleSlug;
use App\Models\User;

/**
 * H-11 Log Audit (US-24 sampai US-27, r2 Bagian 4). Isi yang terlihat dibatasi AuditLog::scopeVisibleTo; tidak ada
 * fitur ubah atau hapus log untuk siapa pun.
 */
class AuditLogPolicy
{
    /**
     * Dewan Pengawas, Kepala SPI, Auditor SPI, dan Super Admin; ekspor CSV memakai hak yang sama.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleSlug::DewanPengawas)
            || $user->isSpiTeamMember()
            || $user->hasRole(RoleSlug::SuperAdmin);
    }

    /**
     * Verifikasi rantai dan catatan tinjauan log admin Google hanya oleh Dewan Pengawas.
     */
    public function oversee(User $user): bool
    {
        return $user->hasRole(RoleSlug::DewanPengawas);
    }
}
