<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Panel Filament Super Admin memakai terjemahan bawaan Filament berbahasa Indonesia; teks aplikasi lain sudah ditulis
 * dalam bahasa Indonesia.
 */
class UseIndonesianLocale
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale('id');

        return $next($request);
    }
}
