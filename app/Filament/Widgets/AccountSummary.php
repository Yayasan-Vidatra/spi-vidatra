<?php

namespace App\Filament\Widgets;

use App\Models\Role;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ringkasan akun di dasbor panel Super Admin (US-28): akun aktif per peran dan akun nonaktif.
 */
class AccountSummary extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Akun';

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
            ...$roles->map(fn (Role $role): Stat => Stat::make($role->name, $role->active_users_count)->description('akun aktif'))->all(),
            Stat::make('Nonaktif', User::query()->where('is_active', false)->count())->description('akun'),
        ];
    }
}
