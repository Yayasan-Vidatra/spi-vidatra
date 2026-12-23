<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountChanges;
use App\Services\AuditLogger;
use App\Services\DivisionHolders;
use App\Services\SensitiveActionAlerts;
use App\Services\StaleNotifications;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Akun awal peluncuran (Langkah 6b, log deviasi PRD): daftar Auditor SPI, PIC Unit, dan Pengurus Yayasan yang disetujui
 * Kepala SPI, bukan Dewan Pengawas seperti alur pengajuan US-22. Hanya sekali per instalasi dan selama belum peluncuran:
 * ditolak bila log audit sudah memuat ringkasan akun:impor-awal (log hanya bisa ditambah dan berantai hash), atau bila
 * sudah ada pengguna aktif dengan peran selain Super Admin, Ketua Dewan Pengawas, dan Kepala SPI (dengan atau tanpa
 * Auditor SPI). Ketua Dewan Pengawas, Kepala SPI, Super Admin, anggota Dewan Pengawas, dan Peninjau Tamu tidak boleh ada
 * di CSV, sehingga Kepala SPI tidak menyetujui perannya sendiri. Setelah impor, semua perubahan peran lewat H-09.
 */
#[Signature('akun:impor-awal
    {csv : CSV nama;surel;peran;unit}
    {--disetujui-oleh= : Surel Kepala SPI aktif yang menyetujui daftar}
    {--dokumen= : Nomor atau nama dokumen persetujuan}
    {--dry-run : Hanya memeriksa dan menampilkan daftar, tanpa mengubah apa pun}')]
#[Description('Membuat akun awal peluncuran dari daftar yang disetujui Kepala SPI (sekali per instalasi)')]
class ImportInitialAccounts extends Command
{
    public const string Source = 'akun:impor-awal';

    /**
     * @var list<RoleSlug>
     */
    private const array ImportableRoles = [RoleSlug::AuditorSpi, RoleSlug::PicUnit, RoleSlug::PengurusYayasan];

    /**
     * Execute the console command.
     */
    public function handle(AccountChanges $accountChanges, StaleNotifications $staleNotifications, AuditLogger $auditLogger, SensitiveActionAlerts $alerts): int
    {
        $approverEmail = Str::lower(trim((string) $this->option('disetujui-oleh')));
        $document = trim((string) $this->option('dokumen'));
        $context = ['os_user' => get_current_user(), 'host' => gethostname()];

        $refusal = match (true) {
            ! User::query()->activeWithRole(RoleSlug::KepalaSpi)->where('email', $approverEmail)->exists() => '--disetujui-oleh wajib diisi surel Kepala SPI yang aktif.',
            $document === '' => '--dokumen wajib diisi nomor atau nama dokumen persetujuan.',
            ! is_file((string) $this->argument('csv')) => 'Berkas CSV tidak ditemukan.',
            default => $this->launchRefusal(),
        };

        if ($refusal !== null) {
            return $this->refuse($refusal, $context);
        }

        [$accounts, $problems] = $this->readAccounts((string) $this->argument('csv'));

        $this->table(
            ['Baris', 'Nama', 'Surel', 'Peran', 'Unit', 'Akun'],
            array_map(fn (array $account): array => [$account['line'], $account['name'], $account['email'], $account['role']?->value, $account['unit']?->code, $account['user'] === null ? 'baru' : 'sudah ada, tanpa peran'], $accounts),
        );

        if ($problems !== []) {
            foreach ($problems as $problem) {
                $this->components->error($problem);
            }

            return $this->refuse(count($problems).' masalah di CSV; tidak ada akun yang dibuat.', $context);
        }

        if ($accounts === []) {
            return $this->refuse('CSV tidak berisi akun.', $context);
        }

        if ($this->option('dry-run')) {
            $this->components->info('Uji coba: '.count($accounts).' akun lolos pemeriksaan; tidak ada yang diubah.');

            return self::SUCCESS;
        }

        $properties = ['source' => self::Source, 'approved_by' => $approverEmail, 'document' => $document, ...$context];
        $result = DB::transaction(function () use ($accounts, $properties, $accountChanges, $staleNotifications, $auditLogger): string|array {
            // Mengunci baris peran agar dua impor bersamaan tidak sama-sama lolos pemeriksaan sekali jalan.
            Role::query()->lockForUpdate()->get();

            if (($refusal = $this->launchRefusal()) !== null) {
                return $refusal;
            }

            $summary = array_map(fn (array $account): string => $this->importAccount($account, $properties, $accountChanges, $staleNotifications, $auditLogger), $accounts);

            $auditLogger->record(AuditAction::InitialAccountsImported, null, [...$properties, 'count' => count($summary), 'accounts' => $summary, 'csv_sha256' => hash_file('sha256', (string) $this->argument('csv'))]);

            return $summary;
        });

        if (is_string($result)) {
            return $this->refuse($result, $context);
        }

        Log::notice('akun:impor-awal: akun awal peluncuran dibuat di luar alur persetujuan H-09.', [...$properties, 'count' => count($result)]);
        $alerts->send(
            AuditAction::InitialAccountsImported,
            count($result)." akun awal peluncuran dibuat lewat server (akun:impor-awal), disetujui Kepala SPI {$approverEmail} dengan dokumen \"{$document}\": ".implode('; ', $result).'.',
            actorName: 'Sistem (akun:impor-awal)',
            fromServer: true,
        );
        $this->components->info(count($result).' akun awal dibuat. Perubahan peran berikutnya lewat pengajuan Super Admin dan persetujuan Dewan Pengawas (H-09).');

        return self::SUCCESS;
    }

    /**
     * Penanda sekali jalan: ringkasan impor di log audit, atau pengguna aktif dengan peran di luar bootstrap peluncuran.
     */
    private function launchRefusal(): ?string
    {
        if (AuditLog::query()->where('action', AuditAction::InitialAccountsImported)->exists()) {
            return 'Akun awal sudah pernah diimpor di instalasi ini. Perubahan peran lewat pengajuan Super Admin dan persetujuan Dewan Pengawas (H-09).';
        }

        $beyondBootstrap = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $roles) => $roles->where(fn (Builder $roles) => $roles
                ->whereNotIn('slug', [RoleSlug::SuperAdmin, RoleSlug::KepalaSpi, RoleSlug::DewanPengawas, RoleSlug::AuditorSpi])
                ->orWhere(fn (Builder $roles) => $roles->where('slug', RoleSlug::DewanPengawas)->where('role_user.is_chair', false))))
            ->orWhere(fn (Builder $users) => $users
                ->where('is_active', true)
                ->whereRelation('roles', 'slug', RoleSlug::AuditorSpi)
                ->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('slug', RoleSlug::KepalaSpi)))
            ->exists();

        return $beyondBootstrap
            ? 'Sudah ada pengguna aktif dengan peran selain Super Admin, Ketua Dewan Pengawas, dan Kepala SPI; impor akun awal hanya untuk sebelum peluncuran.'
            : null;
    }

    /**
     * @return array{0: list<array{line: int, name: string, email: string, role: RoleSlug|null, unit: Unit|null, user: User|null}>, 1: list<string>}
     */
    private function readAccounts(string $path): array
    {
        $lines = preg_split('/\R/', preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path)));
        $header = array_map(fn (string $column): string => Str::lower(trim($column)), str_getcsv((string) array_shift($lines), ';', '"', ''));

        if ($header !== ['nama', 'surel', 'peran', 'unit']) {
            return [[], ['Kolom CSV harus nama;surel;peran;unit.']];
        }

        $accounts = [];
        $problems = [];
        $seen = [];
        $domain = config('services.google.allowed_domain');

        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }

            [$name, $email, $roleValue, $unitCode] = array_map(trim(...), array_pad(str_getcsv($line, ';', '"', ''), 4, ''));
            $lineNumber = $index + 2;
            $email = Str::lower($email);
            $roleSlugs = RoleSlug::tryFromCombination($roleValue);
            $role = $roleSlugs !== null && count($roleSlugs) === 1 ? $roleSlugs[0] : null;
            $unit = $unitCode === '' ? null : Unit::query()->where('code', $unitCode)->first();
            $user = User::query()->with('roles')->where('email', $email)->first();

            $problem = match (true) {
                $name === '' => 'nama kosong',
                filter_var($email, FILTER_VALIDATE_EMAIL) === false || ! Str::endsWith($email, '@'.$domain) => "surel harus akun @{$domain}",
                isset($seen[$email]) => "surel ganda (juga di baris {$seen[$email]})",
                $roleSlugs === null => "peran {$roleValue} tidak dikenal",
                ($combinationRefusal = RoleSlug::combinationRefusal($roleSlugs)) !== null => $combinationRefusal,
                ! in_array($role, self::ImportableRoles, true) => "peran {$roleValue} tidak boleh lewat impor akun awal; yang boleh: ".RoleSlug::combinationLabel(self::ImportableRoles).'. Kepala SPI, Dewan Pengawas, dan Super Admin lewat akun:tetapkan-peran atau H-09; Peninjau Tamu lewat berbagi berkedaluwarsa',
                $role === RoleSlug::PicUnit && $unitCode === '' => 'unit wajib untuk PIC Unit',
                $role !== RoleSlug::PicUnit && $unitCode !== '' => 'unit hanya diisi untuk PIC Unit',
                $unitCode !== '' && $unit === null => "unit {$unitCode} tidak ada",
                $user !== null && ! $user->is_active => 'akun sudah ada dan tidak aktif; aktifkan lewat H-09',
                $user !== null && $user->roles->isNotEmpty() => 'akun sudah memiliki peran; perubahan peran lewat H-09',
                default => null,
            };

            $seen[$email] ??= $lineNumber;

            if ($problem !== null) {
                $problems[] = "Baris {$lineNumber}: {$problem}.";
            }

            $accounts[] = ['line' => $lineNumber, 'name' => $name, 'email' => $email, 'role' => $role, 'unit' => $unit, 'user' => $user];
        }

        return [$accounts, $problems];
    }

    /**
     * Akun dibuat berdasarkan surel tanpa google_id; login Google pertama menautkan google_id ke akun ini (GoogleController).
     *
     * @param  array{line: int, name: string, email: string, role: RoleSlug|null, unit: Unit|null, user: User|null}  $account
     * @param  array<string, string>  $properties
     */
    private function importAccount(array $account, array $properties, AccountChanges $accountChanges, StaleNotifications $staleNotifications, AuditLogger $auditLogger): string
    {
        $user = $account['user'] ?? new User(['email' => $account['email']]);
        $before = $user->exists ? $accountChanges->roleLabel($user) : '';
        $user->forceFill(['name' => $account['name'], 'unit_id' => $account['unit']?->id])->save();
        $user->roles()->attach(Role::query()->where('slug', $account['role'])->sole());
        $user->load('roles');

        $auditLogger->record(AuditAction::AccountRolesChanged, $user, [
            ...$properties,
            'from' => $before,
            'to' => $accountChanges->roleLabel($user),
            'unit_id' => $user->unit_id,
            'removed_notifications' => $staleNotifications->remove($user),
        ]);
        app(DivisionHolders::class)->syncWithAccount($user);

        return "{$user->name} ({$user->email}, {$account['role']->value}".($account['unit'] === null ? '' : ", {$account['unit']->code}").')';
    }

    /**
     * @param  array<string, string>  $context
     */
    private function refuse(string $reason, array $context): int
    {
        Log::warning('akun:impor-awal ditolak: '.$reason, $context);
        $this->components->error($reason);

        return self::FAILURE;
    }
}
