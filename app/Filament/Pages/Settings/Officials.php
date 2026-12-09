<?php

namespace App\Filament\Pages\Settings;

use App\Enums\RoleSlug;
use App\Filament\Resources\Users\UserResource;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use UnitEnum;

/**
 * H-13 Data pejabat (US-29, r2 baris "Data pejabat"): siapa memegang tiap peran, termasuk Ketua Dewan Pengawas dan PIC
 * per unit. Baca saja; nama dan surel dari akun Google, pergantian pejabat lewat pengajuan perubahan peran di H-12.
 */
class Officials extends Page
{
    protected string $view = 'filament.pages.officials';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Data Pejabat';

    protected static ?string $title = 'Data Pejabat';

    protected static ?string $slug = 'pengaturan/data-pejabat';

    protected static ?int $navigationSort = 6;

    /**
     * Pemegang peran selain PIC Unit, urut seperti RoleSlug; Ketua Dewan Pengawas di atas.
     *
     * @return list<array{role: string, users: list<string>}>
     */
    public function roleHolders(): array
    {
        $users = User::query()->where('is_active', true)->with('roles')->orderBy('name')->get();

        return Role::query()->where('slug', '!=', RoleSlug::PicUnit)->get()
            ->sortBy(fn (Role $role): int|false => array_search($role->slug, RoleSlug::cases(), true))
            ->map(fn (Role $role): array => [
                'role' => $role->name,
                'users' => $users->filter(fn (User $user): bool => $user->hasRole($role->slug))
                    ->sortByDesc(fn (User $user): bool => $user->isOversightChair())
                    ->map(fn (User $user): string => "{$user->name} ({$user->email})".($user->isOversightChair() ? ' · Ketua' : ''))
                    ->values()->all(),
            ])->values()->all();
    }

    /**
     * @return list<array{unit: string, users: list<string>}>
     */
    public function unitPics(): array
    {
        return Unit::query()
            ->with(['picUsers' => fn (HasMany $query) => $query->orderBy('name')])
            ->orderBy('code')
            ->get()
            ->map(fn (Unit $unit): array => [
                'unit' => $unit->name,
                'users' => $unit->picUsers->map(fn (User $user): string => "{$user->name} ({$user->email})")->all(),
            ])->all();
    }

    public function usersUrl(): string
    {
        return UserResource::getUrl();
    }
}
