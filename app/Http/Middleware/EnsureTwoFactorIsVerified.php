<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menahan semua halaman sampai 2FA aplikasi aktif (untuk peran yang wajib)
 * dan kodenya sudah diverifikasi di sesi ini (US-02).
 */
class EnsureTwoFactorIsVerified
{
    public const string SessionKey = 'auth.two_factor_verified';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (self::isSatisfied($request)) {
            return $next($request);
        }

        if ($user->hasConfirmedTwoFactor()) {
            return redirect()->guest(route('dua-faktor.verifikasi'));
        }

        return redirect()->guest(route('dua-faktor.aktivasi'));
    }

    /**
     * Whether the signed-in user has passed the 2FA gate: verified in this session, or holding a role that does not
     * require 2FA and not having set it up.
     */
    public static function isSatisfied(Request $request): bool
    {
        $user = $request->user();

        return $request->session()->get(self::SessionKey) === true
            || ($user !== null && ! $user->hasConfirmedTwoFactor() && ! $user->requiresTwoFactor());
    }
}
