<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ApplyActiveRole;
use App\Http\Middleware\EnsureTwoFactorIsVerified;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SensitiveActionAlerts;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

/**
 * Login SSO Google, satu-satunya cara masuk ke aplikasi (US-01).
 */
class GoogleController extends Controller
{
    public function redirect(): SymfonyRedirectResponse
    {
        return Socialite::driver('google')
            ->with([
                'hd' => config('services.google.allowed_domain'),
                'prompt' => 'select_account',
            ])
            ->redirect();
    }

    public function callback(Request $request, AuditLogger $auditLogger, SensitiveActionAlerts $alerts): RedirectResponse
    {
        if ($request->filled('error')) {
            return $this->rejectLogin('Login dengan Google dibatalkan.');
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            return $this->rejectLogin('Sesi login kedaluwarsa. Silakan coba lagi.');
        }

        if (! $this->isFoundationAccount($googleUser)) {
            return $this->rejectLogin('Hanya akun @'.config('services.google.allowed_domain').' yang dapat masuk.');
        }

        $user = $this->findOrRegisterUser($googleUser);

        if ($user === null) {
            return $this->rejectLogin('Akun Google ini tidak cocok dengan akun yang terdaftar. Hubungi Admin IT Yayasan.');
        }

        if (! $user->is_active) {
            return $this->rejectLogin('Akun Anda tidak aktif. Hubungi Admin IT Yayasan.');
        }

        // Tanpa peran, atau PIC Unit tanpa unit (US-16).
        if (! $user->canSignIn()) {
            Inertia::flash('email', $user->email);

            return redirect()->route('akses.belum-diberi');
        }

        $request->session()->forget([EnsureTwoFactorIsVerified::SessionKey, ApplyActiveRole::SessionKey]);

        Auth::login($user);

        $user->forceFill(['last_login_at' => now()])->save();

        // Setiap login tercatat; login Super Admin juga memicu peringatan ke Dewan Pengawas dan tim SPI (US-23, r2 6.8).
        $auditLogger->record(AuditAction::UserLoggedIn, $user, ['email' => $user->email], $user);

        if ($user->hasRole(RoleSlug::SuperAdmin)) {
            $alerts->send(AuditAction::UserLoggedIn, 'Super Admin masuk ke aplikasi.', $user);
        }

        $this->forgetIntendedPanelUrlUnlessAllowed($request, $user);

        return redirect()->intended(route('dasbor'));
    }

    /**
     * Panel Super Admin menolak pengguna lain dengan 403 sebelum 2FA diperiksa, jadi URL tujuan ke panel yang tertinggal
     * dari sesi sebelumnya dibuang bila pengguna yang masuk tidak boleh membukanya; ia diarahkan ke dasbor.
     */
    private function forgetIntendedPanelUrlUnlessAllowed(Request $request, User $user): void
    {
        $panel = Filament::getPanel('panel');
        $intendedPath = '/'.ltrim((string) parse_url((string) $request->session()->get('url.intended'), PHP_URL_PATH), '/');
        $isPanelUrl = $intendedPath === '/'.$panel->getPath() || str_starts_with($intendedPath, '/'.$panel->getPath().'/');

        if ($isPanelUrl && ! $user->canAccessPanel($panel)) {
            $request->session()->forget('url.intended');
        }
    }

    /**
     * Google menandai akun Workspace dengan klaim `hd`; akhiran email saja tidak cukup
     * karena akun Google pribadi bisa memakai alamat dari domain lain.
     */
    private function isFoundationAccount(SocialiteUser $googleUser): bool
    {
        $domain = config('services.google.allowed_domain');
        $raw = $googleUser->getRaw();

        return Str::endsWith(Str::lower((string) $googleUser->getEmail()), '@'.$domain)
            && ($raw['hd'] ?? null) === $domain
            && filter_var($raw['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Find the account linked to this Google identity, linking or registering it on first login.
     *
     * Returns null when the email is already linked to a different Google identity.
     */
    private function findOrRegisterUser(SocialiteUser $googleUser): ?User
    {
        $googleId = (string) $googleUser->getId();
        $email = Str::lower((string) $googleUser->getEmail());

        $user = User::query()->where('google_id', $googleId)->first()
            ?? User::query()->where('email', $email)->first();

        if ($user === null) {
            return User::query()->create([
                'name' => $googleUser->getName() ?: $email,
                'email' => $email,
                'google_id' => $googleId,
            ]);
        }

        if ($user->google_id !== null && $user->google_id !== $googleId) {
            return null;
        }

        $user->forceFill(['google_id' => $googleId, 'email' => $email])->save();

        return $user;
    }

    private function rejectLogin(string $message): RedirectResponse
    {
        Inertia::flash('error', $message);

        return redirect()->route('login');
    }
}
