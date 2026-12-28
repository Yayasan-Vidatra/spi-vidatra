<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Perubahan akun yang hanya berlaku setelah persetujuan Dewan Pengawas (US-22) atau lewat reset darurat dua orang
 * (r2 6.8 butir 7): ubah peran, reset 2FA, dan nonaktifkan akun. Aturan penolakan dicek saat diajukan dan dicek ulang
 * saat diterapkan, karena keadaan bisa berubah selama pengajuan menunggu.
 */
class AccountChanges
{
    public function __construct(private AuditLogger $auditLogger, private StaleNotifications $staleNotifications, private DivisionHolders $divisionHolders) {}

    /**
     * @param  list<RoleSlug>  $roleSlugs
     */
    public function roleChangeRefusal(User $user, array $roleSlugs, bool $isChair, ?int $unitId): ?string
    {
        if ($roleSlugs === []) {
            return 'Pilih minimal satu peran. Untuk mencabut semua peran, ajukan nonaktifkan akun.';
        }

        if (($refusal = RoleSlug::combinationRefusal($roleSlugs)) !== null) {
            return $refusal;
        }

        if ($isChair && $roleSlugs !== [RoleSlug::DewanPengawas]) {
            return 'Penanda Ketua hanya untuk peran Dewan Pengawas.';
        }

        if (in_array(RoleSlug::PicUnit, $roleSlugs, true) && ($unitId === null || ! Unit::query()->whereKey($unitId)->exists())) {
            return 'PIC Unit wajib memiliki unit.';
        }

        if ($user->isOversightChair() && ! $isChair) {
            return 'Akun ini Ketua Dewan Pengawas satu-satunya. Tetapkan Ketua baru lebih dulu lewat pengajuan untuk anggota lain.';
        }

        if ($this->isLastActiveSuperAdmin($user) && ! in_array(RoleSlug::SuperAdmin, $roleSlugs, true)) {
            return 'Akun ini Super Admin aktif terakhir. Tetapkan Super Admin lain lebih dulu.';
        }

        return null;
    }

    public function deactivationRefusal(User $user): ?string
    {
        return match (true) {
            ! $user->is_active => 'Akun ini sudah tidak aktif.',
            $user->isOversightChair() => 'Akun ini Ketua Dewan Pengawas satu-satunya. Tetapkan Ketua baru lebih dulu lewat pengajuan untuk anggota lain.',
            $this->isLastActiveSuperAdmin($user) => 'Akun ini Super Admin aktif terakhir. Tetapkan Super Admin lain lebih dulu.',
            default => null,
        };
    }

    /**
     * Mengganti semua peran akun. Penanda Ketua dipindah: Ketua lama kehilangan penandanya, sehingga Ketua selalu satu.
     * Akun yang tidak aktif diaktifkan kembali. Notifikasi yang tidak lagi berhak diterima peran barunya dihapus,
     * dan bidang PIC disesuaikan dengan unit barunya.
     *
     * @param  list<RoleSlug>  $roleSlugs
     */
    public function changeRoles(User $user, array $roleSlugs, bool $isChair, ?int $unitId, ?User $actor = null): void
    {
        DB::transaction(function () use ($user, $roleSlugs, $isChair, $unitId, $actor): void {
            $before = $this->roleLabel($user);

            if ($isChair) {
                DB::table('role_user')->where('is_chair', true)->where('user_id', '!=', $user->id)->update(['is_chair' => false]);
            }

            $roleIds = Role::query()->whereIn('slug', $roleSlugs)->pluck('id');
            $user->roles()->sync($roleIds->mapWithKeys(fn (int $roleId): array => [$roleId => ['is_chair' => $isChair]])->all());
            $user->forceFill([
                'is_active' => true,
                'unit_id' => in_array(RoleSlug::PicUnit, $roleSlugs, true) ? $unitId : null,
            ])->save();
            $user->load('roles');

            $this->auditLogger->record(AuditAction::AccountRolesChanged, $user, [
                'from' => $before,
                'to' => $this->roleLabel($user),
                'unit_id' => $user->unit_id,
                'removed_notifications' => $this->staleNotifications->remove($user),
            ], $actor);
            $this->divisionHolders->syncWithAccount($user, $actor);
        });
    }

    /**
     * Menghapus kunci 2FA dan kode cadangan serta mengeluarkan semua sesi; pengguna mengaktifkan 2FA lagi saat masuk.
     */
    public function resetTwoFactor(User $user, ?User $actor = null, array $auditProperties = []): void
    {
        DB::transaction(function () use ($user, $actor, $auditProperties): void {
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_last_used_timestep' => null,
            ])->save();
            $endedSessions = $this->endSessions($user);

            $this->auditLogger->record(AuditAction::TwoFactorReset, $user, ['ended_sessions' => $endedSessions, ...$auditProperties], $actor);
        });
    }

    /**
     * Akun ditandai tidak aktif, semua perannya dicabut, semua sesinya dikeluarkan, semua
     * notifikasinya dihapus, dan semua bidangnya dilepas.
     */
    public function deactivate(User $user, ?User $actor = null, array $auditProperties = []): void
    {
        DB::transaction(function () use ($user, $actor, $auditProperties): void {
            $before = $this->roleLabel($user);
            $user->roles()->detach();
            $user->forceFill(['is_active' => false])->save();
            $endedSessions = $this->endSessions($user);
            $user->load('roles');
            $removedNotifications = $this->staleNotifications->remove($user);

            $this->auditLogger->record(AuditAction::AccountDeactivated, $user, ['roles' => $before, 'ended_sessions' => $endedSessions, 'removed_notifications' => $removedNotifications, ...$auditProperties], $actor);
            $this->divisionHolders->syncWithAccount($user, $actor);
        });
    }

    /**
     * "kepala-spi+auditor-spi", "dewan-pengawas:ketua", atau "" untuk akun tanpa peran.
     */
    public function roleLabel(User $user): string
    {
        $roleSlugs = array_values(array_filter(RoleSlug::cases(), fn (RoleSlug $roleSlug): bool => $user->holdsRole($roleSlug)));

        return RoleSlug::combinationLabel($roleSlugs).($user->isOversightChair() ? ':ketua' : '');
    }

    private function isLastActiveSuperAdmin(User $user): bool
    {
        return $user->is_active
            && $user->holdsRole(RoleSlug::SuperAdmin)
            && ! User::query()->activeWithRole(RoleSlug::SuperAdmin)->whereKeyNot($user->id)->exists();
    }

    private function endSessions(User $user): int
    {
        return DB::table(config('session.table'))->where('user_id', $user->id)->delete();
    }
}
