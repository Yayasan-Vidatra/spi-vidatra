<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\UnitDivision;
use App\Models\User;
use App\Notifications\PicWithoutDivision;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Satu-satunya jalur perubahan pemegang bidang (US-35), sehingga setiap perubahan tercatat di log audit dalam transaksi
 * yang sama.
 */
class DivisionHolders
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * @param  bool  $isAutomatic  dilakukan aplikasi karena perubahan akun atau pembaruan, bukan dipilih di H-18
     */
    public function add(UnitDivision $division, User $user, ?User $actor = null, bool $isAutomatic = false): void
    {
        DB::transaction(function () use ($division, $user, $actor, $isAutomatic): void {
            if ($division->users()->syncWithoutDetaching([$user->id])['attached'] !== []) {
                $this->record(AuditAction::DivisionHolderAdded, $division, $user, $actor, $isAutomatic);
            }
        });
    }

    public function remove(UnitDivision $division, User $user, ?User $actor = null, bool $isAutomatic = false): void
    {
        DB::transaction(function () use ($division, $user, $actor, $isAutomatic): void {
            if ($division->users()->detach($user->id) > 0) {
                $this->record(AuditAction::DivisionHolderRemoved, $division, $user, $actor, $isAutomatic);
            }
        });
    }

    /**
     * Menyesuaikan bidang dengan peran dan unit akun yang baru disimpan: bidang di luar unitnya dilepas, termasuk semua
     * bidang akun yang bukan PIC aktif lagi. PIC tanpa bidang memegang bidang kepala unit selama Kepala SPI belum mengatur
     * bidang (A-7); setelah itu Kepala SPI diberi tahu untuk memilihkannya.
     */
    public function syncWithAccount(User $user, ?User $actor = null): void
    {
        DB::transaction(function () use ($user, $actor): void {
            $isPic = $user->is_active && $user->unit_id !== null && $user->hasRole(RoleSlug::PicUnit);

            $user->divisions()->get()
                ->reject(fn (UnitDivision $division): bool => $isPic && $division->unit_id === $user->unit_id)
                ->each(fn (UnitDivision $division) => $this->remove($division, $user, $actor, isAutomatic: true));
            $user->unsetRelation('divisions')->unsetRelation('unit');

            if (! $isPic || $user->divisions()->exists()) {
                return;
            }

            if (config('peran.kepala_spi_atur_bidang')) {
                Notification::send(User::query()->activeWithRole(RoleSlug::KepalaSpi)->get(), new PicWithoutDivision($user));
            } elseif ($user->unit->headDivision !== null) {
                $this->add($user->unit->headDivision, $user, $actor, isAutomatic: true);
            }
        });
    }

    private function record(AuditAction $action, UnitDivision $division, User $user, ?User $actor, bool $isAutomatic): void
    {
        $this->auditLogger->record($action, $division, [
            'name' => $division->name,
            'unit' => $division->unit->code,
            'user_id' => $user->id,
            'email' => $user->email,
            'automatic' => $isAutomatic,
        ], $actor);
    }
}
