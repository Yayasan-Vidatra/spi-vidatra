<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua respons (Rancangan r2 6.5, Langkah 6a). Nonce dibuat per permintaan lewat Vite, sehingga
 * tag dari @vite, @viteReactRefresh, Livewire, dan Filament ikut membawanya; Inertia dan klien Vite dev membacanya dari
 * meta csp-nonce di app.blade.php untuk tag <style> yang mereka sisipkan.
 *
 * Aplikasi Inertia: tanpa 'unsafe-inline' dan tanpa 'unsafe-eval'. Atribut style dari React aman karena React menulis
 * gaya lewat CSSOM, yang tidak diatur CSP.
 *
 * Panel Filament dan Livewire memakai Alpine, yang mengevaluasi ekspresi atribut dengan new Function(), jadi butuh
 * 'unsafe-eval' (mode CSP-safe Livewire tidak mendukung ekspresi Filament); Filament juga menulis atribut style di
 * HTML, jadi style-src memakai 'unsafe-inline'. Script inline tetap wajib bernonce.
 */
class AddSecurityHeaders
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        $response = $next($request);

        $response->headers->add([
            'Content-Security-Policy' => $this->contentSecurityPolicy($request),
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);

        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function contentSecurityPolicy(Request $request): string
    {
        $nonce = "'nonce-".Vite::cspNonce()."'";
        $isPanel = $request->is('panel', 'panel/*') || str_starts_with($request->path(), 'livewire');
        [$devServer, $devSocket] = $this->viteDevServer();

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", $nonce, ...($isPanel ? ["'unsafe-eval'"] : []), ...$devServer],
            'style-src' => ["'self'", ...($isPanel ? ["'unsafe-inline'"] : [$nonce]), ...$devServer],
            'img-src' => ["'self'", 'data:'],
            'font-src' => ["'self'", 'data:', ...$devServer],
            'connect-src' => ["'self'", ...$devServer, ...$devSocket],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ];

        return collect($directives)->map(fn (array $sources, string $directive): string => $directive.' '.implode(' ', $sources))->implode('; ');
    }

    /**
     * Origin Vite dev server (berkas public/hot) dan WebSocket HMR-nya; kosong di build produksi.
     *
     * @return array{list<string>, list<string>}
     */
    private function viteDevServer(): array
    {
        if (! Vite::isRunningHot()) {
            return [[], []];
        }

        $origin = rtrim(trim((string) file_get_contents(Vite::hotFile())), '/');

        return [[$origin], [preg_replace('#^http#', 'ws', $origin)]];
    }
}
