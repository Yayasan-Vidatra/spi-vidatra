<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\RoleSlug;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Redirect dari permintaan Inertia (XHR) ke halaman yang bukan halaman Inertia (panel Filament, unduhan dan pratinjau
 * berkas, URL luar) harus berupa Inertia::location (409 + X-Inertia-Location) agar browser memuat penuh halaman itu;
 * redirect biasa membuat Inertia menampilkan HTML-nya di dalam modal.
 */
trait RedirectsOutsideInertia
{
    /**
     * Rute GET aplikasi yang membalas berkas atau redirect ke luar, bukan halaman Inertia.
     *
     * @var list<string>
     */
    private const array NonInertiaRouteNames = [
        'berkas.konten',
        'berkas.versi.pratinjau',
        'berkas.versi.unduh',
        'dibagikan.halaman',
        'log-audit.ekspor',
        'auth.google.redirect',
        'auth.google.callback',
    ];

    /**
     * URL tujuan yang tersimpan sebelum login, atau beranda pengguna: panel untuk Super Admin, dasbor untuk peran lain.
     */
    protected function redirectToIntended(Request $request): Response
    {
        $home = $request->user()->hasRole(RoleSlug::SuperAdmin) ? Filament::getPanel('panel')->getUrl() : route('dasbor');

        return $this->redirectToUrl($request->session()->pull('url.intended', $home));
    }

    protected function redirectToUrl(string $url): Response
    {
        return $this->isOutsideInertia($url) ? Inertia::location($url) : redirect()->to($url);
    }

    private function isOutsideInertia(string $url): bool
    {
        $target = Request::create(url($url));
        $panelPath = Filament::getPanel('panel')->getPath();

        if ($target->getHttpHost() !== request()->getHttpHost() || $target->is($panelPath, "{$panelPath}/*")) {
            return true;
        }

        try {
            return in_array(Route::getRoutes()->match($target)->getName(), self::NonInertiaRouteNames, true);
        } catch (HttpExceptionInterface) {
            return false;
        }
    }
}
