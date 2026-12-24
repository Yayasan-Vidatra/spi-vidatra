<?php

namespace App\Http\Middleware;

use App\Enums\RoleSlug;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memasang peran aktif dari sesi pada pengguna yang sedang masuk (US-56). Berjalan sebelum HandleInertiaRequests, sehingga
 * menu, policy, dan query memakai peran yang sama. Pengguna lain, antrean, dan perintah tetap memakai semua perannya.
 */
class ApplyActiveRole
{
    public const string SessionKey = 'auth.active_role';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->user()?->useRole(RoleSlug::tryFrom((string) $request->session()->get(self::SessionKey)));

        return $next($request);
    }
}
