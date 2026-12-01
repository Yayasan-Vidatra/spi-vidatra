<?php

namespace App\Jobs;

use App\Actions\VerifyAuditChain;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Verifikasi rantai log audit dari tombol H-11 (US-24), dijalankan di antrean agar halaman tidak menunggu pemeriksaan
 * seluruh rantai. Selama berjalan, status disimpan di cache dan ditampilkan H-11; hasilnya tercatat di log audit dan
 * rantai yang putus diperingatkan, sama seperti log:verifikasi.
 */
class VerifyAuditChainInBackground implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const string RunningCacheKey = 'log-audit:verifikasi-berjalan';

    /**
     * Status "sedang memverifikasi" hilang sendiri bila worker mati di tengah jalan.
     */
    public const int RunningTtlMinutes = 30;

    public int $tries = 1;

    /**
     * Di bawah retry_after antrean (90 detik).
     */
    public int $timeout = 80;

    public function __construct(public int $userId) {}

    public function handle(VerifyAuditChain $verifyAuditChain): void
    {
        try {
            $verifyAuditChain->handle(User::query()->find($this->userId));
        } finally {
            Cache::forget(self::RunningCacheKey);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Cache::forget(self::RunningCacheKey);
    }
}
