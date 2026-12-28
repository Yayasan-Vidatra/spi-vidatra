<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya jalur penulisan log audit berantai hash (US-24).
 *
 * Panggil di dalam transaksi aksi yang dicatat: jika aksi gagal, log ikut batal,
 * dan jika penulisan log gagal, exception-nya membatalkan aksi.
 */
class AuditLogger
{
    public function __construct(private Request $request) {}

    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(AuditAction $action, ?Model $subject = null, array $properties = [], ?User $user = null): AuditLog
    {
        $actor = $this->actor($user);
        // Peran yang dipakai pelaku (US-57). Disimpan di rincian, bukan kolom baru, agar rantai hash tidak berubah.
        $activeRole = $actor?->activeRole();
        $properties += $activeRole === null ? [] : [AuditLog::ActiveRoleProperty => $activeRole->value];

        return DB::transaction(function () use ($action, $subject, $properties, $actor): AuditLog {
            // Mengunci baris pertama sampai transaksi selesai, sehingga penulisan bersamaan bergiliran dan tidak memakai
            // hash sebelumnya yang sama. Mengunci baris terakhir saja tidak cukup: kunci itu mencakup celah sesudahnya,
            // sehingga transaksi yang menulis dua log bisa saling mengunci dengan transaksi yang menunggu giliran.
            AuditLog::query()->oldest('id')->lockForUpdate()->value('id');
            $previousHash = AuditLog::query()->latest('id')->lockForUpdate()->value('hash');

            $log = (new AuditLog)->forceFill([
                'occurred_at' => now()->startOfSecond(),
                'user_id' => $actor?->getKey(),
                'action' => $action,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                // Turunan untuk penyaringan H-11 (US-26); tidak ikut di-hash.
                'assignment_id' => AuditLog::assignmentIdFor($subject),
                'ip_address' => $this->request->ip(),
                'user_agent' => $this->request->userAgent(),
                'properties' => $properties === [] ? null : $properties,
                'previous_hash' => $previousHash,
            ]);

            $log->forceFill(['hash' => $log->calculateHash()])->save();

            return $log;
        });
    }

    /**
     * Pengguna yang sedang masuk dipakai langsung, karena hanya padanya peran aktif terpasang.
     */
    private function actor(?User $user): ?User
    {
        $signedInUser = $this->request->user();

        return $user === null || $user->is($signedInUser) ? $signedInUser : $user;
    }
}
