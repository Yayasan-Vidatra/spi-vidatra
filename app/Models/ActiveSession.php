<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Baris tabel sessions milik driver sesi database (US-04). Hanya dibaca dan dihapus lewat ActiveSessions; ID sesi tidak
 * pernah dikirim ke browser karena bisa dipakai membajak sesi, jadi tampilan memakai publicKey().
 *
 * @property string $id
 * @property int|null $user_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property int $last_activity
 */
class ActiveSession extends Model
{
    protected $table = 'sessions';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Sesi pengguna yang masih dalam batas tidak aktif (SESSION_LIFETIME, 30 menit); baris yang lebih lama sudah tidak
     * berlaku walau belum dibersihkan.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNotNull('user_id')->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp());
    }

    public function publicKey(): string
    {
        return hash('sha256', $this->id);
    }

    public function lastActivityAt(): Carbon
    {
        return Carbon::createFromTimestamp($this->last_activity);
    }

    /**
     * Peramban dan sistem operasi dari user agent, misalnya "Chrome di Windows".
     */
    public function deviceLabel(): string
    {
        $userAgent = (string) $this->user_agent;

        // shortcut: pencocokan sederhana untuk peramban umum; tampilkan user agent lengkap bila perlu rincian.
        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'OPR/') => 'Opera',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'Peramban lain',
        };
        $system = match (true) {
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'iPhone'), str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Mac OS') => 'macOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'sistem tidak dikenal',
        };

        return "{$browser} di {$system}";
    }
}
