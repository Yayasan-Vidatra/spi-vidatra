<?php

namespace Database\Seeders;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DivisionHolders;
use App\Services\StaleNotifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Menetapkan peran akun uji dari DEMO_ACCOUNTS, di luar alur persetujuan US-22, dengan format
 * `email:peran[+peran][:kode-unit|ketua]`: kode unit wajib untuk PIC Unit, `ketua` menandai Ketua Dewan Pengawas,
 * dan satu-satunya peran ganda adalah kepala-spi+auditor-spi (RoleSlug::combinationRefusal()).
 *
 * Jalur sementara khusus non-produksi (tercatat di log deviasi PRD). Seeder ini tidak
 * menetapkan peran super-admin dan tidak mengubah peran akun yang sudah Super Admin;
 * Super Admin hanya ditetapkan lewat akun:tetapkan-peran. Sengaja tidak
 * dipanggil DatabaseSeeder; jalankan manual: php artisan db:seed --class=DemoAccountSeeder
 */
class DemoAccountSeeder extends Seeder
{
    public function __construct(private AuditLogger $auditLogger, private StaleNotifications $staleNotifications, private DivisionHolders $divisionHolders) {}

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $allowedEnvironments = config('demo.allowed_environments');

        if (! app()->environment($allowedEnvironments)) {
            throw new RuntimeException(sprintf(
                'DemoAccountSeeder ditolak: hanya boleh dijalankan di APP_ENV %s, sedangkan APP_ENV saat ini "%s". '
                .'Di produksi, peran ditetapkan lewat alur persetujuan Dewan Pengawas (US-22).',
                implode(' atau ', $allowedEnvironments),
                app()->environment(),
            ));
        }

        $accounts = $this->parseAccounts((string) config('demo.accounts'));

        if ($accounts === []) {
            $this->command?->warn('DEMO_ACCOUNTS kosong; tidak ada akun yang diproses.');

            return;
        }

        $this->ensureNoSuperAdminIsChanged(array_keys($accounts));
        $this->ensureSingleOversightChair($accounts);

        foreach ($accounts as $email => ['roles' => $roleSlugs, 'unit' => $unit, 'is_chair' => $isChair]) {
            $this->assignRoles($email, $roleSlugs, $unit, $isChair);
        }
    }

    /**
     * Peran Super Admin yang sudah ada tidak boleh diubah lewat seeder ini; dicek sebelum ada data yang ditulis.
     *
     * @param  list<string>  $emails
     */
    private function ensureNoSuperAdminIsChanged(array $emails): void
    {
        $superAdminEmails = User::query()
            ->whereIn('email', $emails)
            ->whereRelation('roles', 'slug', RoleSlug::SuperAdmin)
            ->pluck('email');

        if ($superAdminEmails->isNotEmpty()) {
            throw new RuntimeException(sprintf(
                'DEMO_ACCOUNTS tidak valid: %s saat ini Super Admin. Peran Super Admin tidak bisa diubah lewat DemoAccountSeeder.',
                $superAdminEmails->implode(', '),
            ));
        }
    }

    /**
     * Hanya ada satu Ketua Dewan Pengawas, dan Ketua yang sudah ada tidak diganti lewat seeder ini.
     *
     * @param  array<string, array{roles: list<RoleSlug>, unit: Unit|null, is_chair: bool}>  $accounts
     */
    private function ensureSingleOversightChair(array $accounts): void
    {
        $chairEmails = array_keys(array_filter($accounts, fn (array $account): bool => $account['is_chair']));

        if (count($chairEmails) > 1) {
            throw new RuntimeException(
                'DEMO_ACCOUNTS tidak valid: hanya satu akun yang boleh bertanda ketua ('.implode(', ', $chairEmails).').'
            );
        }

        $otherChair = $chairEmails === [] ? null : User::query()
            ->whereNotIn('email', $chairEmails)
            ->whereHas('roles', fn (Builder $roles) => $roles->where('role_user.is_chair', true))
            ->value('email');

        if ($otherChair !== null) {
            throw new RuntimeException(
                "DEMO_ACCOUNTS tidak valid: {$otherChair} sudah menjadi Ketua Dewan Pengawas. Ketua tidak bisa diganti lewat DemoAccountSeeder."
            );
        }
    }

    /**
     * Parse and validate every entry before anything is written, so a typo changes nothing.
     *
     * @return array<string, array{roles: list<RoleSlug>, unit: Unit|null, is_chair: bool}>
     */
    private function parseAccounts(string $value): array
    {
        $domain = config('services.google.allowed_domain');
        $units = Unit::query()->get()->keyBy('code');
        $accounts = [];

        foreach (array_filter(array_map('trim', explode(',', $value))) as $entry) {
            [$email, $roles, $suffix] = array_pad(array_map('trim', explode(':', $entry, 3)), 3, '');
            $email = Str::lower($email);
            $roleSlugs = RoleSlug::tryFromCombination($roles);

            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! Str::endsWith($email, '@'.$domain)) {
                throw new RuntimeException("DEMO_ACCOUNTS tidak valid: \"{$entry}\". Email harus akun @{$domain}.");
            }

            if (in_array(RoleSlug::SuperAdmin, $roleSlugs ?? [], true)) {
                throw new RuntimeException(
                    "DEMO_ACCOUNTS tidak valid: \"{$entry}\". Peran super-admin tidak bisa ditetapkan lewat DemoAccountSeeder; "
                    .'gunakan php artisan akun:tetapkan-peran.'
                );
            }

            if ($roleSlugs === null) {
                $validRoles = collect(RoleSlug::cases())
                    ->reject(fn (RoleSlug $slug): bool => $slug === RoleSlug::SuperAdmin)
                    ->map(fn (RoleSlug $slug): string => $slug->value)
                    ->implode(', ');

                throw new RuntimeException("DEMO_ACCOUNTS tidak valid: \"{$entry}\". Peran harus salah satu dari: {$validRoles}.");
            }

            $refusal = RoleSlug::combinationRefusal($roleSlugs);

            if ($refusal !== null) {
                throw new RuntimeException("DEMO_ACCOUNTS tidak valid: \"{$entry}\". {$refusal}");
            }

            $isChair = Str::lower($suffix) === 'ketua';

            if ($isChair && $roleSlugs !== [RoleSlug::DewanPengawas]) {
                throw new RuntimeException(
                    "DEMO_ACCOUNTS tidak valid: \"{$entry}\". Penanda ketua hanya untuk peran ".RoleSlug::DewanPengawas->value.'.'
                );
            }

            $accounts[$email] = [
                'roles' => $roleSlugs,
                'unit' => $this->parseUnit($entry, $roleSlugs[0], $isChair ? '' : Str::upper($suffix), $units),
                'is_chair' => $isChair,
            ];
        }

        return $accounts;
    }

    /**
     * PIC Unit wajib punya unit (US-16); peran lain tidak punya unit. PIC Unit tidak bisa digabung dengan peran
     * lain, jadi peran pertama sudah menentukan.
     *
     * @param  Collection<string, Unit>  $units
     */
    private function parseUnit(string $entry, RoleSlug $roleSlug, string $unitCode, Collection $units): ?Unit
    {
        if ($roleSlug !== RoleSlug::PicUnit) {
            if ($unitCode !== '') {
                throw new RuntimeException(
                    "DEMO_ACCOUNTS tidak valid: \"{$entry}\". Kode unit hanya untuk peran ".RoleSlug::PicUnit->value.'.'
                );
            }

            return null;
        }

        return $units->get($unitCode) ?? throw new RuntimeException(sprintf(
            'DEMO_ACCOUNTS tidak valid: "%s". Peran %s wajib memakai format email:%s:kode-unit, dengan kode unit salah satu dari: %s.',
            $entry,
            RoleSlug::PicUnit->value,
            RoleSlug::PicUnit->value,
            $units->keys()->implode(', '),
        ));
    }

    /**
     * @param  list<RoleSlug>  $roleSlugs
     */
    private function assignRoles(string $email, array $roleSlugs, ?Unit $unit, bool $isChair): void
    {
        DB::transaction(function () use ($email, $roleSlugs, $unit, $isChair): void {
            $roleIds = Role::query()->whereIn('slug', $roleSlugs)->pluck('id', 'slug');
            $user = User::query()->firstOrCreate(['email' => $email], ['name' => Str::before($email, '@')]);
            $previousRoleLabel = $this->currentRoleLabel($user);
            $roleLabel = RoleSlug::combinationLabel($roleSlugs).($isChair ? ':ketua' : '');
            $previousUnitCode = $user->unit?->code;
            $unitLabel = $unit === null ? '' : " (unit {$unit->code})";

            if ($previousRoleLabel === $roleLabel && $user->unit_id === $unit?->id) {
                $this->command?->line("{$email} sudah berperan {$roleLabel}{$unitLabel}; dilewati.");

                return;
            }

            $user->roles()->sync(collect($roleSlugs)
                ->mapWithKeys(fn (RoleSlug $roleSlug): array => [$roleIds[$roleSlug->value] => ['is_chair' => $isChair]])
                ->all());
            $user->unit()->associate($unit);
            $user->save();

            $context = [
                'source' => 'DemoAccountSeeder',
                'environment' => app()->environment(),
                'removed_notifications' => $this->staleNotifications->remove($user->load('roles')),
            ];

            if ($previousRoleLabel !== $roleLabel) {
                $this->auditLogger->record(AuditAction::DemoRoleAssigned, $user, [
                    'email' => $email,
                    'from' => $previousRoleLabel,
                    'to' => $roleLabel,
                    'from_unit' => $previousUnitCode,
                    'to_unit' => $unit?->code,
                    ...$context,
                ]);
            } else {
                $this->auditLogger->record(AuditAction::DemoUnitAssigned, $user, [
                    'email' => $email,
                    'role' => $roleLabel,
                    'from_unit' => $previousUnitCode,
                    'to_unit' => $unit?->code,
                    ...$context,
                ]);
            }

            $this->divisionHolders->syncWithAccount($user);

            $this->command?->info("{$email} ditetapkan sebagai {$roleLabel}{$unitLabel}.");
        });
    }

    /**
     * Peran akun dalam format DEMO_ACCOUNTS, misalnya "kepala-spi+auditor-spi" atau "dewan-pengawas:ketua".
     */
    private function currentRoleLabel(User $user): ?string
    {
        $roles = $user->roles()->get();

        if ($roles->isEmpty()) {
            return null;
        }

        $roleSlugs = RoleSlug::tryFromCombination($roles->map(fn (Role $role): string => $role->slug->value)->implode('+'));

        return RoleSlug::combinationLabel($roleSlugs)
            .($roles->contains(fn (Role $role): bool => (bool) $role->pivot->is_chair) ? ':ketua' : '');
    }
}
