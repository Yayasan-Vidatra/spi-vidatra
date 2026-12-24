<?php

namespace App\Providers;

use App\Models\ApprovalRequest;
use App\Models\Assignment;
use App\Models\File;
use App\Models\FileLink;
use App\Models\Folder;
use App\Models\FollowUp;
use App\Models\Holiday;
use App\Models\RequestBatch;
use App\Models\Share;
use App\Models\Unit;
use App\Models\UnitDivision;
use App\Models\User;
use App\Services\Encryption\FileCipher;
use App\Services\Scanning\ClamAvScanner;
use App\Services\Scanning\LocalScanner;
use App\Services\Scanning\VirusScanner;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(VirusScanner::class, fn (Application $app): VirusScanner => match (config('berkas.scanner')) {
            'clamav' => new ClamAvScanner(config('berkas.clamav.socket'), config('berkas.clamav.timeout')),
            'lokal' => new LocalScanner($app->environment()),
        });

        $this->app->bind(FileCipher::class, fn (): FileCipher => new FileCipher(config('berkas.encryption.key_path')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        // Nama objek yang stabil di log audit, tidak bergantung pada nama class PHP.
        Relation::morphMap([
            'penugasan' => Assignment::class,
            'folder' => Folder::class,
            'berkas' => File::class,
            'tautan' => FileLink::class,
            'pengguna' => User::class,
            'berbagi' => Share::class,
            'pengajuan' => ApprovalRequest::class,
            'unit' => Unit::class,
            'bidang' => UnitDivision::class,
            'hari-libur' => Holiday::class,
            'tindak-lanjut' => FollowUp::class,
            'permintaan' => RequestBatch::class,
        ]);
    }

    /**
     * Rate limit login, verifikasi 2FA, unggah, unduh, dan render baca saja (NF-01).
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('two-factor', fn (Request $request): Limit => Limit::perMinute(5)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('berkas-unggah', fn (Request $request): Limit => Limit::perMinute(30)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('berkas-unduh', fn (Request $request): Limit => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        // Setiap halaman baca saja menjalankan Ghostscript; cukup untuk menggulir laporan biasa (US-21).
        RateLimiter::for('baca-saja', fn (Request $request): Limit => Limit::perMinute(90)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }
}
