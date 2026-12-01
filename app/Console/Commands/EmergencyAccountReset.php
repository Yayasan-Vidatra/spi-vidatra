<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\User;
use App\Services\AccountChanges;
use App\Services\SensitiveActionAlerts;
use App\Services\TwoFactorAuthenticator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Reset darurat akun atau 2FA lewat server oleh dua orang (Rancangan r2 6.8 butir 7, P2), untuk keadaan ketika
 * persetujuan di H-09 tidak bisa dipakai. Dijalankan Admin IT lewat SSH dan hanya interaktif: Admin IT (Super Admin aktif)
 * dan seorang anggota Dewan Pengawas yang hadir masing-masing mengetik sendiri kode 2FA-nya (anggota Dewan Pengawas boleh
 * memakai kode cadangan) di input tersembunyi, sehingga kode tidak masuk riwayat shell maupun log. Akun yang direset
 * bukan akun keduanya. Hasilnya dicatat di log audit dan log aplikasi, lalu diperingatkan ke Dewan Pengawas dan tim SPI.
 * Tiga kegagalan mengunci perintah selama 15 menit.
 */
#[Signature('akun:reset-darurat {email : Surel akun yang direset} {--2fa : Reset 2FA dan keluarkan semua sesi} {--nonaktif : Nonaktifkan akun, cabut semua peran, dan keluarkan semua sesi}')]
#[Description('Reset darurat 2FA atau nonaktifkan akun oleh Admin IT dan anggota Dewan Pengawas')]
class EmergencyAccountReset extends Command
{
    private const string FailureCacheKey = 'akun:reset-darurat:gagal';

    private const int MaxFailures = 3;

    private const int LockMinutes = 15;

    /**
     * Execute the console command.
     */
    public function handle(TwoFactorAuthenticator $twoFactor, AccountChanges $accountChanges, SensitiveActionAlerts $alerts): int
    {
        if (! $this->input->isInteractive()) {
            return $this->refuse('Perintah ini hanya bisa dijalankan interaktif, karena kedua orang mengetik sendiri kodenya.', countsAsFailure: false);
        }

        if ((int) Cache::get(self::FailureCacheKey, 0) >= self::MaxFailures) {
            return $this->refuse('Terlalu banyak kegagalan. Coba lagi setelah '.self::LockMinutes.' menit.', countsAsFailure: false);
        }

        if ($this->option('2fa') === $this->option('nonaktif')) {
            return $this->refuse('Pilih tepat satu: --2fa atau --nonaktif.', countsAsFailure: false);
        }

        $target = User::query()->where('email', Str::lower(trim((string) $this->argument('email'))))->first();

        if ($target === null) {
            return $this->refuse('Akun yang akan direset tidak ditemukan.', countsAsFailure: false);
        }

        $this->components->info("Reset darurat untuk {$target->name} ({$target->email}). Dibutuhkan Admin IT dan seorang anggota Dewan Pengawas.");

        $adminIt = $this->authenticate($twoFactor, 'Admin IT', RoleSlug::SuperAdmin, allowRecoveryCode: false);

        if ($adminIt === null) {
            return $this->refuse('Identitas Admin IT tidak terverifikasi.');
        }

        $overseer = $this->authenticate($twoFactor, 'anggota Dewan Pengawas', RoleSlug::DewanPengawas, allowRecoveryCode: true);

        if ($overseer === null || $overseer->is($adminIt)) {
            return $this->refuse('Identitas anggota Dewan Pengawas tidak terverifikasi.');
        }

        if ($target->is($adminIt) || $target->is($overseer)) {
            return $this->refuse('Akun yang direset tidak boleh akun Admin IT atau anggota Dewan Pengawas yang menjalankan reset ini.');
        }

        if ($this->option('nonaktif') && ($refusal = $accountChanges->deactivationRefusal($target)) !== null) {
            return $this->refuse($refusal, countsAsFailure: false);
        }

        $context = [
            'emergency_reset' => true,
            'super_admin_id' => $adminIt->id,
            'dewan_pengawas_id' => $overseer->id,
            'os_user' => get_current_user(),
            'host' => gethostname(),
        ];

        $this->option('2fa')
            ? $accountChanges->resetTwoFactor($target, $overseer, $context)
            : $accountChanges->deactivate($target, $overseer, $context);

        Cache::forget(self::FailureCacheKey);
        $summary = ($this->option('2fa') ? 'Reset darurat 2FA' : 'Nonaktifkan darurat akun')." {$target->name} ({$target->email}) lewat server.";
        Log::notice('akun:reset-darurat dijalankan: '.$summary, [...$context, 'target_id' => $target->id]);
        $alerts->send(
            $this->option('2fa') ? AuditAction::TwoFactorReset : AuditAction::AccountDeactivated,
            $summary,
            actorName: "Admin IT {$adminIt->name} dan anggota Dewan Pengawas {$overseer->name}",
            fromServer: true,
        );

        $this->components->info($summary.' Tercatat di log audit dan diperingatkan ke Dewan Pengawas dan tim SPI.');

        return self::SUCCESS;
    }

    /**
     * Ask one person for their email and their own 2FA code, typed into a hidden input.
     */
    private function authenticate(TwoFactorAuthenticator $twoFactor, string $label, RoleSlug $roleSlug, bool $allowRecoveryCode): ?User
    {
        $email = Str::lower(trim((string) $this->ask("Surel {$label}")));
        $code = trim((string) $this->secret("Kode 2FA {$label}".($allowRecoveryCode ? ' (atau kode cadangan)' : '').', diketik sendiri oleh pemiliknya'));

        $user = User::query()->activeWithRole($roleSlug)->where('email', $email)->first();

        if ($user === null || ! $user->hasConfirmedTwoFactor() || $code === '') {
            return null;
        }

        $isValid = preg_match('/^\d{6}$/', $code) === 1
            ? $twoFactor->verifyCode($user, $code)
            : $allowRecoveryCode && $twoFactor->useRecoveryCode($user, $code);

        return $isValid ? $user : null;
    }

    private function refuse(string $message, bool $countsAsFailure = true): int
    {
        if ($countsAsFailure) {
            Cache::add(self::FailureCacheKey, 0, now()->addMinutes(self::LockMinutes));
            Cache::increment(self::FailureCacheKey);
        }

        Log::warning('akun:reset-darurat ditolak: '.$message, ['email' => $this->argument('email'), 'os_user' => get_current_user(), 'host' => gethostname()]);
        $this->components->error($message);

        return self::FAILURE;
    }
}
