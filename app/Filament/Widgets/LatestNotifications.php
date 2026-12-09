<?php

namespace App\Filament\Widgets;

use App\Services\DashboardSections;
use Filament\Widgets\Widget;

/**
 * Notifikasi Super Admin di dasbor panel (US-28), karena /dasbor dialihkan ke panel. Tautannya sama dengan H-03:
 * notifikasi.buka menandai dibaca lalu membuka halamannya.
 */
class LatestNotifications extends Widget
{
    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.latest-notifications';

    /**
     * @return list<array{id: string, message: string, created_at: string, is_read: bool, url: string|null}>
     */
    public function notifications(): array
    {
        return app(DashboardSections::class)->notifications(auth()->user());
    }
}
