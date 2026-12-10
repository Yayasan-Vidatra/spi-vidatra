<?php

namespace App\Filament\Widgets;

use App\Models\Role;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ringkasan akun di dasbor panel Super Admin (US-28): total akun aktif unik, akun aktif per peran, dan akun nonaktif.
 * Satu akun bisa memegang dua peran (Kepala SPI + Auditor SPI), jadi jumlah per peran bisa melebihi total.
 */
class AccountSummary extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Akun';

    protected ?string $description = 'Satu akun bisa memegang dua peran, jadi jumlah per peran bisa melebihi total akun aktif.';

    protected ?string $pollingInterval = null;

    /**
     * @return list<Stat>
     */
    protected function getStats(): array
    {
        $roles = Role::query()
            ->withCount(['users as active_users_count' => fn (Builder $users) => $users->where('is_active', true)])
            ->orderBy('id')
            ->get();

        return [
            Stat::make('Total aktif', User::query()->where('is_active', true)->count())->description('akun unik'),
            ...$roles->map(fn (Role $role): Stat => Stat::make($role->name, $role->active_users_count)->description('akun aktif'))->all(),
            Stat::make('Nonaktif', User::query()->where('is_active', false)->count())->description('akun'),
        ];
    }
}
