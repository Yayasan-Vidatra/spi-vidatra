<?php

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Http\Middleware\EnsureAccountHasAccess;
use App\Http\Middleware\EnsureConfidentialityStatementAccepted;
use App\Http\Middleware\EnsureTwoFactorIsVerified;
use App\Http\Middleware\UseIndonesianLocale;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Panel tidak punya halaman login sendiri: tamu diarahkan ke login Google aplikasi
 * (US-01), lalu melewati gerbang akses, 2FA, dan pernyataan kerahasiaan yang sama.
 * AuthenticateSession tidak dipakai karena bergantung pada hash kata sandi lokal.
 */
class PanelPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('panel')
            ->path('panel')
            ->viteTheme('resources/css/filament/panel/theme.css')
            ->brandName('Folder Kerja SPI')
            // Logo bergambar saja menyembunyikan brandName, jadi logo dan nama dirender bersama.
            ->brandLogo(fn (): View => view('filament.brand'))
            ->brandLogoHeight('2.25rem')
            ->favicon(asset('images/logo-vidatra.png'))
            // Token tampilan hanya untuk mode terang.
            ->darkMode(false)
            // Tanpa permintaan ke layanan luar (keputusan Langkah 6a): font Inter bawaan Filament yang
            // dilayani lokal (public/fonts/filament) dan avatar inisial.
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            // Pengganti dialog 419 bawaan Livewire yang berbahasa Inggris ("This page has expired").
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): HtmlString => new HtmlString('<script nonce="'.Vite::cspNonce().'">'
                ."document.addEventListener('livewire:init', () => Livewire.interceptRequest(({ onError }) => onError(({ response, preventDefault }) => {"
                .'if (response.status !== 419) { return; } preventDefault();'
                ."if (confirm('Sesi Anda sudah berakhir. Muat ulang halaman?')) { window.location.reload(); }"
                .'})));</script>'))
            ->colors([
                'primary' => self::accentPalette(),
                'gray' => Color::Gray,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                UseIndonesianLocale::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsureAccountHasAccess::class,
                EnsureTwoFactorIsVerified::class,
                EnsureConfidentialityStatementAccepted::class,
            ]);
    }

    /**
     * Aksen #003399 tepat di shade yang dipakai tombol dan tautan (600), dengan hover 700 dan 800 serta tint 50
     * dari token tampilan; shade lain dari palet yang dihasilkan Filament.
     *
     * @return array<int, string>
     */
    private static function accentPalette(): array
    {
        return array_replace(Color::hex('#003399'), [
            50 => Color::convertToOklch('#e8eefa'),
            600 => Color::convertToOklch('#003399'),
            700 => Color::convertToOklch('#002a80'),
            800 => Color::convertToOklch('#001f5c'),
        ]);
    }
}
