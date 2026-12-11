<?php

namespace App\Http\Middleware;

use App\Services\FileContentUrl;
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
 *
 * Pratinjau berkas (H-06) dimuat dalam <iframe> di halaman aplikasi sendiri, jadi rute pratinjau dan isi
 * pratinjaunya boleh dibingkai origin sendiri; semua respons lain tetap tidak boleh dibingkai.
 */
class AddSecurityHeaders
{
    /**
     * Isi pratinjau hanya PDF, JPEG, atau PNG (config berkas.preview_mime_types) dengan nosniff, jadi tidak ada konteks
     * HTML yang perlu dibatasi. Direktif lain sengaja tidak dikirim: object-src atau sandbox membuat penampil PDF
     * bawaan browser menolak tampil.
     */
    private const string PreviewContentPolicy = "frame-ancestors 'self'";

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        $response = $next($request);
        $isFramedPreview = $this->isFramedPreview($request);

        $response->headers->add([
            'Content-Security-Policy' => $request->routeIs('berkas.konten') && $isFramedPreview
                ? self::PreviewContentPolicy
                : $this->contentSecurityPolicy($request, $isFramedPreview),
            'X-Frame-Options' => $isFramedPreview ? 'SAMEORIGIN' : 'DENY',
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

    /**
     * Rute pratinjau yang mengalihkan ke signed URL, dan signed URL isi dalam mode pratinjau.
     */
    private function isFramedPreview(Request $request): bool
    {
        return $request->routeIs('berkas.versi.pratinjau')
            || ($request->routeIs('berkas.konten') && $request->route('mode') === FileContentUrl::ModePreview);
    }

    private function contentSecurityPolicy(Request $request, bool $isFramedPreview): string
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
            'frame-ancestors' => [$isFramedPreview ? "'self'" : "'none'"],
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
