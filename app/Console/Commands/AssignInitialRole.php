<?php

namespace App\Console\Commands;

use App\Enums\RoleSlug;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Bootstrap Super Admin dan Ketua Dewan Pengawas pertama, di luar alur persetujuan US-22 (tercatat di log
 * deviasi PRD, Rancangan r2 UC-15). Hanya berlaku sekali per peran. Peran lain, termasuk Kepala SPI, ditetapkan
 * lewat pengajuan peran (US-22).
 */
#[Signature('akun:tetapkan-peran {email : Alamat @vidatra.sch.id} {peran : super-admin atau dewan-pengawas:ketua}')]
#[Description('Menetapkan Super Admin atau Ketua Dewan Pengawas pertama (bootstrap, sekali per peran)')]
class AssignInitialRole extends Command
{
    /**
     * @var list<RoleSlug>
     */
    private const array BootstrapRoles = [RoleSlug::SuperAdmin, RoleSlug::DewanPengawas];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        [$roles, $suffix] = array_pad(explode(':', trim((string) $this->argument('peran')), 2), 2, '');
        $roleSlugs = RoleSlug::tryFromCombination($roles);
        $isChair = $suffix === 'ketua';

        $context = [
            'email' => $email,
            'peran' => $this->argument('peran'),
            'os_user' => get_current_user(),
            'host' => gethostname(),
        ];

        $refusal = $this->refusalReason($email, $roleSlugs, $suffix);

        if ($refusal !== null) {
            Log::warning('akun:tetapkan-peran ditolak: '.$refusal, $context);
            $this->components->error($refusal);

            return self::FAILURE;
        }

        $roleSlug = $roleSlugs[0];

        $refusal = DB::transaction(function () use ($email, $roleSlug, $isChair): ?string {
            $role = Role::query()->where('slug', $roleSlug)->lockForUpdate()->firstOrFail();

            if ($role->users()->exists()) {
                return "Sudah ada pengguna dengan peran {$role->name}. Perubahan peran harus lewat persetujuan Dewan Pengawas (US-22).";
            }

            $user = User::query()->firstOrCreate(
                ['email' => $email],
                ['name' => Str::before($email, '@')],
            );

            if ($user->roles()->exists()) {
                return 'Pengguna ini sudah memiliki peran. Perubahan peran harus lewat persetujuan Dewan Pengawas (US-22).';
            }

            $user->roles()->attach($role, ['is_chair' => $isChair]);

            return null;
        });

        if ($refusal !== null) {
            Log::warning('akun:tetapkan-peran ditolak: '.$refusal, $context);
            $this->components->error($refusal);

            return self::FAILURE;
        }

        Log::notice('akun:tetapkan-peran: peran bootstrap ditetapkan di luar alur persetujuan.', $context);
        $this->components->info('Peran '.$this->argument('peran')." ditetapkan untuk {$email}.");

        return self::SUCCESS;
    }

    /**
     * @param  list<RoleSlug>|null  $roleSlugs
     */
    private function refusalReason(string $email, ?array $roleSlugs, string $suffix): ?string
    {
        if ($roleSlugs !== null && ($refusal = RoleSlug::combinationRefusal($roleSlugs)) !== null) {
            return $refusal;
        }

        if ($roleSlugs === null || count($roleSlugs) !== 1 || ! in_array($roleSlugs[0], self::BootstrapRoles, true)) {
            return 'Perintah ini hanya untuk peran super-admin dan dewan-pengawas:ketua. Peran lain, termasuk Kepala SPI, '
                .'ditetapkan lewat persetujuan Dewan Pengawas (US-22).';
        }

        $expectedSuffix = $roleSlugs[0] === RoleSlug::DewanPengawas ? 'ketua' : '';

        if ($suffix !== $expectedSuffix) {
            return $expectedSuffix === 'ketua'
                ? 'Dewan Pengawas pertama ditetapkan sebagai Ketua: tulis peran dewan-pengawas:ketua.'
                : 'Penanda ketua hanya untuk peran dewan-pengawas.';
        }

        if (! Str::endsWith($email, '@'.config('services.google.allowed_domain'))) {
            return 'Email harus akun @'.config('services.google.allowed_domain').'.';
        }

        return null;
    }
}
