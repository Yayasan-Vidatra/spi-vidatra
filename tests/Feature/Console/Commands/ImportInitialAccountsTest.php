<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\SensitiveActionAlert;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithGoogleLogin;
use Tests\TestCase;

/**
 * Akun awal peluncuran yang disetujui Kepala SPI (Langkah 6b, log deviasi PRD).
 */
class ImportInitialAccountsTest extends TestCase
{
    use InteractsWithGoogleLogin;
    use LazilyRefreshDatabase;

    private User $chair;

    private User $head;

    private string $csv;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        User::factory()->withRole(RoleSlug::SuperAdmin)->create();
        $this->chair = User::factory()->withRole(RoleSlug::DewanPengawas, isChair: true)->create();
        $this->head = User::factory()->withRole(RoleSlug::KepalaSpi)->create(['email' => 'kepala.spi@vidatra.sch.id']);
        $this->head->roles()->attach(Role::query()->where('slug', RoleSlug::AuditorSpi)->value('id'));
        $this->csv = tempnam(sys_get_temp_dir(), 'akun-awal');
    }

    protected function tearDown(): void
    {
        File::delete($this->csv);

        parent::tearDown();
    }

    /**
     * @param  list<string>  $lines
     */
    private function writeCsv(array $lines): void
    {
        File::put($this->csv, "\xEF\xBB\xBFnama;surel;peran;unit\n".implode("\n", $lines)."\n");
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(array $options = []): PendingCommand
    {
        return $this->artisan('akun:impor-awal', ['csv' => $this->csv, '--disetujui-oleh' => 'Kepala.SPI@vidatra.sch.id', '--dokumen' => 'Nota Dinas SPI No. 01/SPI/I/2027', ...$options]);
    }

    private function validCsv(): void
    {
        $this->writeCsv([
            'Rina Auditor;Rina@vidatra.sch.id;auditor-spi;',
            'Budi PIC;budi@vidatra.sch.id;pic-unit;SMP',
            'Sari Pengurus;sari@vidatra.sch.id;pengurus-yayasan;',
        ]);
    }

    public function test_creates_accounts_logs_each_one_and_sends_one_summary_alert(): void
    {
        $this->validCsv();

        $this->import()->assertSuccessful();

        $auditor = User::query()->where('email', 'rina@vidatra.sch.id')->sole();
        $this->assertSame('Rina Auditor', $auditor->name);
        $this->assertNull($auditor->google_id);
        $this->assertTrue($auditor->hasRole(RoleSlug::AuditorSpi));
        $pic = User::query()->where('email', 'budi@vidatra.sch.id')->sole();
        $this->assertTrue($pic->hasRole(RoleSlug::PicUnit));
        $this->assertSame('SMP', $pic->unit->code);
        $this->assertNull(User::query()->where('email', 'sari@vidatra.sch.id')->sole()->unit_id);

        $logs = AuditLog::query()->where('action', AuditAction::AccountRolesChanged)->orderBy('id')->get();
        $this->assertCount(3, $logs);
        $log = $logs->firstWhere('subject_id', $auditor->id);
        $this->assertNull($log->user_id);
        $this->assertSame('akun:impor-awal', $log->properties['source']);
        $this->assertSame('kepala.spi@vidatra.sch.id', $log->properties['approved_by']);
        $this->assertSame('Nota Dinas SPI No. 01/SPI/I/2027', $log->properties['document']);
        $this->assertSame(['', 'auditor-spi'], [$log->properties['from'], $log->properties['to']]);

        $summary = AuditLog::query()->where('action', AuditAction::InitialAccountsImported)->sole();
        $this->assertSame(3, $summary->properties['count']);
        $this->assertSame(hash_file('sha256', $this->csv), $summary->properties['csv_sha256']);

        Notification::assertSentToTimes($this->chair, SensitiveActionAlert::class, 1);
        Notification::assertSentTo($this->chair, SensitiveActionAlert::class, fn (SensitiveActionAlert $alert): bool => $alert->action === AuditAction::InitialAccountsImported
            && str_contains($alert->summary, 'rina@vidatra.sch.id')
            && str_contains($alert->summary, 'budi@vidatra.sch.id, pic-unit, SMP')
            && str_contains($alert->summary, 'Nota Dinas SPI No. 01/SPI/I/2027')
            && $alert->ipAddress === null);
        Notification::assertSentTo([$this->head, $auditor], SensitiveActionAlert::class);
    }

    public function test_first_google_login_links_the_imported_account_instead_of_creating_one(): void
    {
        $this->validCsv();
        $this->import()->assertSuccessful();
        $userCount = User::query()->count();

        $this->loginWithGoogle($this->googleUser('budi@vidatra.sch.id', '200000000000000000001'));

        $pic = User::query()->where('email', 'budi@vidatra.sch.id')->sole();
        $this->assertSame('200000000000000000001', $pic->google_id);
        $this->assertSame($userCount, User::query()->count());
        $this->assertAuthenticatedAs($pic);
    }

    public function test_runs_only_once_per_installation(): void
    {
        $this->validCsv();
        $this->import()->assertSuccessful();
        $this->writeCsv(['Dodi Auditor;dodi@vidatra.sch.id;auditor-spi;']);

        $this->import()->expectsOutputToContain('sudah pernah diimpor')->assertFailed();

        $this->assertFalse(User::query()->where('email', 'dodi@vidatra.sch.id')->exists());
    }

    /**
     * Anggota Dewan Pengawas selain Ketua dan Auditor SPI tanpa Kepala SPI juga menandai sudah peluncuran.
     *
     * @return array<string, array{RoleSlug}>
     */
    public static function rolesBeyondLaunchBootstrap(): array
    {
        return [
            'anggota dewan pengawas' => [RoleSlug::DewanPengawas],
            'auditor tanpa kepala spi' => [RoleSlug::AuditorSpi],
            'pic unit' => [RoleSlug::PicUnit],
            'pengurus yayasan' => [RoleSlug::PengurusYayasan],
        ];
    }

    #[DataProvider('rolesBeyondLaunchBootstrap')]
    public function test_refuses_after_launch_when_other_roles_are_already_held(RoleSlug $roleSlug): void
    {
        User::factory()->withRole($roleSlug)->create();
        $this->validCsv();

        $this->import()->expectsOutputToContain('hanya untuk sebelum peluncuran')->assertFailed();
        $this->import(['--dry-run' => true])->assertFailed();

        $this->assertFalse(User::query()->where('email', 'rina@vidatra.sch.id')->exists());
    }

    public function test_an_inactive_holder_of_another_role_does_not_count_as_launched(): void
    {
        User::factory()->withRole(RoleSlug::AuditorSpi)->inactive()->create();
        $this->validCsv();

        $this->import()->assertSuccessful();
    }

    public function test_every_invalid_row_is_reported_and_nothing_is_created(): void
    {
        User::factory()->create(['email' => 'pernah.login@vidatra.sch.id', 'is_active' => false]);
        $this->writeCsv([
            'Luar Domain;tamu@gmail.com;auditor-spi;',
            'Ganda Satu;ganda@vidatra.sch.id;auditor-spi;',
            'Ganda Dua;GANDA@vidatra.sch.id;pengurus-yayasan;',
            'Kepala;kepala2@vidatra.sch.id;kepala-spi;',
            'Rangkap;rangkap@vidatra.sch.id;kepala-spi+auditor-spi;',
            'Pengawas;pengawas@vidatra.sch.id;dewan-pengawas;',
            'Tamu;tamu@vidatra.sch.id;peninjau-tamu;',
            'Admin;admin2@vidatra.sch.id;super-admin;',
            'PIC Tanpa Unit;pic1@vidatra.sch.id;pic-unit;',
            'PIC Unit Salah;pic2@vidatra.sch.id;pic-unit;XYZ;',
            'Auditor Ber-unit;auditor2@vidatra.sch.id;auditor-spi;SMP',
            'Peran Asing;asing@vidatra.sch.id;bendahara;',
            'Kepala Sendiri;kepala.spi@vidatra.sch.id;auditor-spi;',
            'Tidak Aktif;pernah.login@vidatra.sch.id;auditor-spi;',
            ';tanpa.nama@vidatra.sch.id;auditor-spi;',
        ]);
        $userCount = User::query()->count();

        $this->import()
            ->expectsOutputToContain('Baris 2: surel harus akun @vidatra.sch.id.')
            ->expectsOutputToContain('Baris 4: surel ganda (juga di baris 3).')
            ->expectsOutputToContain('Baris 5: peran kepala-spi tidak boleh lewat impor akun awal')
            ->expectsOutputToContain('Baris 6: peran kepala-spi+auditor-spi tidak boleh lewat impor akun awal')
            ->expectsOutputToContain('Baris 7: peran dewan-pengawas tidak boleh')
            ->expectsOutputToContain('Baris 8: peran peninjau-tamu tidak boleh')
            ->expectsOutputToContain('Baris 9: peran super-admin tidak boleh')
            ->expectsOutputToContain('Baris 10: unit wajib untuk PIC Unit.')
            ->expectsOutputToContain('Baris 11: unit XYZ tidak ada.')
            ->expectsOutputToContain('Baris 12: unit hanya diisi untuk PIC Unit.')
            ->expectsOutputToContain('Baris 13: peran bendahara tidak dikenal.')
            ->expectsOutputToContain('Baris 14: akun sudah memiliki peran')
            ->expectsOutputToContain('Baris 15: akun sudah ada dan tidak aktif')
            ->expectsOutputToContain('Baris 16: nama kosong.')
            ->expectsOutputToContain('14 masalah di CSV')
            ->assertFailed();

        $this->assertSame($userCount, User::query()->count());
        $this->assertFalse(AuditLog::query()->whereIn('action', [AuditAction::AccountRolesChanged, AuditAction::InitialAccountsImported])->exists());
        Notification::assertNothingSent();
    }

    public function test_an_account_that_signed_in_before_without_a_role_receives_it(): void
    {
        $existing = User::factory()->create(['email' => 'rina@vidatra.sch.id', 'name' => 'rina', 'google_id' => '300']);
        $this->validCsv();

        $this->import()->assertSuccessful();

        $existing->refresh();
        $this->assertTrue($existing->hasRole(RoleSlug::AuditorSpi));
        $this->assertSame('Rina Auditor', $existing->name);
        $this->assertSame('300', $existing->google_id);
    }

    public function test_dry_run_lists_the_accounts_without_changing_anything(): void
    {
        $this->validCsv();
        $logCount = AuditLog::query()->count();

        $this->import(['--dry-run' => true])
            ->expectsOutputToContain('budi@vidatra.sch.id')
            ->expectsOutputToContain('Uji coba: 3 akun lolos pemeriksaan')
            ->assertSuccessful();

        $this->assertFalse(User::query()->where('email', 'budi@vidatra.sch.id')->exists());
        $this->assertSame($logCount, AuditLog::query()->count());
        Notification::assertNothingSent();
    }

    public function test_approver_must_be_an_active_kepala_spi_and_the_document_is_required(): void
    {
        $this->validCsv();

        $this->import(['--disetujui-oleh' => $this->chair->email])->expectsOutputToContain('surel Kepala SPI yang aktif')->assertFailed();
        $this->import(['--dokumen' => ' '])->expectsOutputToContain('--dokumen wajib diisi')->assertFailed();

        $this->head->forceFill(['is_active' => false])->save();
        $this->import()->expectsOutputToContain('surel Kepala SPI yang aktif')->assertFailed();

        $this->assertFalse(User::query()->where('email', 'budi@vidatra.sch.id')->exists());
    }

    public function test_pic_unit_is_matched_by_unit_code(): void
    {
        $this->writeCsv(['PIC SD;pic.sd@vidatra.sch.id;pic-unit;SD']);

        $this->import()->assertSuccessful();

        $this->assertSame(Unit::query()->where('code', 'SD')->value('id'), User::query()->where('email', 'pic.sd@vidatra.sch.id')->value('unit_id'));
    }
}
