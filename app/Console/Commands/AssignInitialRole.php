<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountChanges;
use App\Services\AuditLogger;
use App\Services\SensitiveActionAlerts;
use App\Services\StaleNotifications;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Bootstrap Super Admin dan Ketua Dewan Pengawas pertama, di luar alur persetujuan US-22 (tercatat di log
 * deviasi PRD, Rancangan r2 UC-15). Hanya berlaku sekali per peran. Peran lain, termasuk Kepala SPI, ditetapkan
 * lewat pengajuan peran (US-22). Tercatat di log audit dengan pelaku Sistem dan memicu peringatan US-23 ke Dewan
 * Pengawas dan tim SPI yang sudah ada (saat bootstrap pertama bisa belum ada).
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
    public function handle(AccountChanges $accountChanges, StaleNotifications $staleNotifications, AuditLogger $auditLogger, SensitiveActionAlerts $alerts): int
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

        $result = DB::transaction(function () use ($email, $roleSlug, $isChair, $context, $accountChanges, $staleNotifications, $auditLogger): string|User {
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

            $before = $accountChanges->roleLabel($user->load('roles'));
            $user->roles()->attach($role, ['is_chair' => $isChair]);
            $user->load('roles');

            $auditLogger->record(AuditAction::AccountRolesChanged, $user, [
                'source' => 'akun:tetapkan-peran',
                'from' => $before,
                'to' => $accountChanges->roleLabel($user),
                'unit_id' => $user->unit_id,
                'removed_notifications' => $staleNotifications->remove($user),
                'os_user' => $context['os_user'],
                'host' => $context['host'],
            ]);

            return $user;
        });

        if (is_string($result)) {
            Log::warning('akun:tetapkan-peran ditolak: '.$result, $context);
            $this->components->error($result);

            return self::FAILURE;
        }

        Log::notice('akun:tetapkan-peran: peran bootstrap ditetapkan di luar alur persetujuan.', $context);
        $alerts->send(
            AuditAction::AccountRolesChanged,
            'Peran '.$this->argument('peran')." ditetapkan untuk {$result->name} ({$result->email}) lewat server (akun:tetapkan-peran).",
            actorName: 'Sistem (akun:tetapkan-peran)',
            fromServer: true,
        );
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
