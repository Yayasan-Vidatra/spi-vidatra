<?php

namespace App\Policies;

use App\Enums\RoleSlug;
use App\Models\User;

/**
 * H-18 Bidang PIC (US-35, US-36): hanya Kepala SPI, dan hanya selama config('peran.kepala_spi_atur_bidang') aktif karena
 * A-7 menunggu persetujuan pimpinan.
 */
class UnitDivisionPolicy
{
    public function manage(User $user): bool
    {
        return config('peran.kepala_spi_atur_bidang') && $user->hasRole(RoleSlug::KepalaSpi);
    }
}
