<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\ActiveSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Daftar sesi aktif per pengguna dan pencabutannya (US-04), dipakai H-12 di panel (Super Admin) dan halaman Sesi Aktif
 * (Dewan Pengawas). Pencabutan wajib beralasan, tercatat di log, dan diperingatkan ke Dewan Pengawas dan tim SPI (US-23).
 * Sesi yang sedang dipakai pencabut tidak bisa dicabut.
 */
class ActiveSessions
{
    public function __construct(private AuditLogger $auditLogger, private SensitiveActionAlerts $alerts) {}

    /**
     * Pengguna yang punya sesi aktif, beserta sesinya (terbaru dulu).
     *
     * @return Builder<User>
     */
    public function usersQuery(): Builder
    {
        return User::query()
            ->whereHas('activeSessions')
            ->with(['roles', 'activeSessions' => fn ($query) => $query->orderByDesc('last_activity')]);
    }

    /**
     * @param  string|null  $sessionKey  publicKey() of one session, or null for all of the user's sessions
     *
     * @throws ValidationException when there is nothing to revoke
     */
    public function revoke(User $actor, User $user, ?string $sessionKey, string $reason, string $currentSessionId): int
    {
        $sessions = $user->activeSessions()->get()
            ->when($sessionKey !== null, fn (Collection $sessions) => $sessions->filter(fn (ActiveSession $session): bool => hash_equals($session->publicKey(), $sessionKey)))
            ->reject(fn (ActiveSession $session): bool => $session->id === $currentSessionId);

        if ($sessions->isEmpty()) {
            throw ValidationException::withMessages(['reason' => $sessionKey === null
                ? 'Tidak ada sesi lain yang bisa dicabut. Sesi yang sedang Anda pakai tidak bisa dicabut dari sini.'
                : 'Sesi ini sudah berakhir, atau sesi yang sedang Anda pakai.']);
        }

        DB::transaction(function () use ($actor, $user, $sessionKey, $reason, $sessions): void {
            ActiveSession::query()->whereKey($sessions->modelKeys())->delete();

            $this->auditLogger->record(AuditAction::SessionRevoked, $user, [
                'scope' => $sessionKey === null ? 'semua' : 'satu',
                'sessions' => $sessions->count(),
                'ip_addresses' => $sessions->pluck('ip_address')->filter()->unique()->values()->all(),
                'reason' => $reason,
            ], $actor);
        });

        $scope = $sessionKey === null ? "semua sesi ({$sessions->count()})" : 'satu sesi';
        $this->alerts->send(AuditAction::SessionRevoked, "Pencabutan {$scope} milik {$user->name} ({$user->email}). Alasan: {$reason}", $actor);

        return $sessions->count();
    }
}
