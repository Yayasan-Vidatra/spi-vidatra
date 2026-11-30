<?php

namespace App\Services;

use App\Enums\RoleSlug;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Penerima eskalasi tenggat Piagam (F-21, UC-17): diteruskan ke Dewan Pengawas, dan Kepala SPI diberi tahu.
 */
class EscalationRecipients
{
    /**
     * Semua Dewan Pengawas aktif: pengawas SPI yang menerima eskalasi.
     *
     * @return Collection<int, User>
     */
    public function overseers(): Collection
    {
        return User::query()->activeWithRole(RoleSlug::DewanPengawas)->get();
    }

    /**
     * Kepala SPI aktif yang diberi tahu setiap eskalasi (UC-17 langkah 2).
     *
     * @return Collection<int, User>
     */
    public function headsOfSpi(): Collection
    {
        return User::query()->activeWithRole(RoleSlug::KepalaSpi)->get();
    }

    /**
     * Dewan Pengawas dan Kepala SPI, tanpa duplikat bila satu orang memegang keduanya.
     *
     * @return Collection<int, User>
     */
    public function all(): Collection
    {
        return $this->overseers()->merge($this->headsOfSpi())->unique('id')->values();
    }
}
