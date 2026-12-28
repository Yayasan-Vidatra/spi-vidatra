<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menahan semua halaman sampai pemegang dua peran memilih peran yang dipakai di sesi ini (US-55). Peran yang dicabut setelah
 * dipilih tidak berlaku lagi, sehingga pilihannya diminta ulang bila perannya masih lebih dari satu.
 */
class EnsureActiveRoleIsChosen
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->mustChooseRole()) {
            return redirect()->guest(route('peran.show'));
        }

        return $next($request);
    }
}
