<?php

namespace Tests\Feature\Console\Commands;

use App\Console\Commands\RunBackup;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\AuditLog;
use App\Models\Folder;
use App\Models\User;
use App\Notifications\RestoreTestCompleted;
use App\Notifications\SensitiveActionAlert;
use App\Services\Backup\Restic;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use PDO;
use Tests\Concerns\InteractsWithFiles;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Uji pulihkan cadangan (NF-04, Langkah 6b). restic dan mysql dipalsukan: restore palsu menyalin disk berkas dan menulis
 * dump, impor palsu menyalin tabel log audit dan versi berkas ke basis data uji yang sungguhan, sehingga verifikasi rantai
 * dan pencocokan hash berjalan terhadap salinan di koneksi lain.
 */
class TestBackupRestoreTest extends TestCase
{
    use InteractsWithFiles;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private const string RestoreDatabase = 'spi_vidatra_test_uji_pulih';

    private string $workDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeFileDisk();
        $this->workDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'cadangan-'.uniqid();
        config([
            'cadangan.repository' => 'rclone:spi-cadangan:restic',
            'cadangan.password_file' => '/etc/spi-vidatra/restic.pass',
            'cadangan.work_directory' => $this->workDirectory,
            'cadangan.restore_database' => self::RestoreDatabase,
        ]);
    }

    protected function tearDown(): void
    {
        $this->serverConnection()->exec('DROP DATABASE IF EXISTS `'.self::RestoreDatabase.'`');
        File::deleteDirectory($this->workDirectory);

        parent::tearDown();
    }

    /**
     * Koneksi PDO terpisah ke server MySQL uji: DDL di sini tidak menutup transaksi tes di koneksi aplikasi.
     */
    private function serverConnection(?string $database = null): PDO
    {
        $config = config('database.connections.mysql');

        return new PDO("mysql:host={$config['host']};port={$config['port']}".($database === null ? '' : ";dbname={$database}"), $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  (callable(PDO): void)|null  $afterImport  changes the restored copy, for example to break the chain
     * @param  array<string, string>  $restoredContent  storage path → bytes that replace the restored file
     */
    private function fakeProcesses(array $overrides = [], ?callable $afterImport = null, array $restoredContent = []): void
    {
        Process::fake(array_replace([
            '*restic*snapshots*' => Process::result(json_encode([
                ['id' => 'lama0001', 'time' => '2026-12-30T01:30:00+08:00'],
                ['id' => 'baru0002', 'time' => '2026-12-31T01:30:00+08:00'],
            ])),
            '*restic*restore*' => function (PendingProcess $process) use ($restoredContent) {
                $target = $process->command[array_search('--target', $process->command, true) + 1];
                $files = Restic::restoredPath($target, RunBackup::filesRoot());
                File::copyDirectory(RunBackup::filesRoot(), $files);

                foreach ($restoredContent as $path => $bytes) {
                    File::put("{$files}/{$path}", $bytes);
                }

                $dump = Restic::restoredPath($target, $this->workDirectory.'/dump');
                File::ensureDirectoryExists($dump);
                File::put("{$dump}/basis-data.sql", '-- dump');

                return Process::result();
            },
            '*mysql*CREATE DATABASE*' => function () {
                $this->serverConnection()->exec('DROP DATABASE IF EXISTS `'.self::RestoreDatabase.'`; CREATE DATABASE `'.self::RestoreDatabase.'`');

                return Process::result();
            },
            '*mysql*DROP DATABASE*' => function () {
                $this->serverConnection()->exec('DROP DATABASE IF EXISTS `'.self::RestoreDatabase.'`');

                return Process::result();
            },
            '*mysql*' => function () use ($afterImport) {
                $restored = $this->serverConnection(self::RestoreDatabase);

                foreach (['audit_logs', 'file_versions'] as $table) {
                    $restored->exec("CREATE TABLE `{$table}` LIKE `".config('database.connections.mysql.database')."`.`{$table}`");

                    foreach (DB::table($table)->orderBy('id')->get() as $row) {
                        $columns = array_keys((array) $row);
                        $restored->prepare("INSERT INTO `{$table}` (`".implode('`, `', $columns).'`) VALUES ('.implode(', ', array_fill(0, count($columns), '?')).')')
                            ->execute(array_values((array) $row));
                    }
                }

                if ($afterImport !== null) {
                    $afterImport($restored);
                }

                return Process::result();
            },
        ], $overrides));
    }

    /**
     * @return array{0: User, 1: User, 2: User}
     */
    private function reviewersAndAuditor(): array
    {
        return [$this->userWithRole(RoleSlug::DewanPengawas), $this->userWithRole(RoleSlug::SuperAdmin), $this->userWithRole(RoleSlug::AuditorSpi)];
    }

    public function test_restores_the_latest_snapshot_verifies_chain_and_sample_hashes_then_removes_the_copy(): void
    {
        Notification::fake();
        [$overseer, $superAdmin, $auditor] = $this->reviewersAndAuditor();
        $folder = Folder::factory()->create();
        $this->storedFile($folder, $auditor, content: 'isi biasa');
        $this->storedFile($folder, $auditor, content: 'isi rahasia', encrypted: true);
        $this->fakeProcesses();

        $this->artisan('cadangan:uji-pulihkan')->assertSuccessful();

        Process::assertRan(fn (PendingProcess $process): bool => array_slice($process->command, 1, 2) === ['restore', 'baru0002']);
        Process::assertRan(fn (PendingProcess $process): bool => str_contains(end($process->command), 'DROP DATABASE IF EXISTS `'.self::RestoreDatabase.'`') && count($process->command) > 2 && ! str_contains(end($process->command), 'CREATE'));
        $this->assertSame([], File::glob($this->workDirectory.'/pulih-*'));
        $this->assertEmpty($this->serverConnection()->query("SHOW DATABASES LIKE '".self::RestoreDatabase."'")->fetchAll());

        $log = AuditLog::query()->where('action', AuditAction::RestoreTestPassed)->sole();
        $this->assertSame('baru0002', $log->properties['snapshot_id']);
        $this->assertTrue($log->properties['chain_valid']);
        $this->assertTrue($log->properties['head_matches']);
        $this->assertSame(2, $log->properties['sampled_files']);
        $this->assertSame([], $log->properties['mismatched_version_ids']);
        Notification::assertSentTo([$overseer, $superAdmin], RestoreTestCompleted::class, fn (RestoreTestCompleted $notification): bool => $notification->passed);
        Notification::assertNotSentTo($auditor, RestoreTestCompleted::class);
        Notification::assertNotSentTo($overseer, SensitiveActionAlert::class);
    }

    public function test_a_restored_file_that_does_not_match_its_hash_fails_and_alerts(): void
    {
        Notification::fake();
        [$overseer, $superAdmin, $auditor] = $this->reviewersAndAuditor();
        $file = $this->storedFile(Folder::factory()->create(), $auditor, content: 'isi asli');
        $this->fakeProcesses(restoredContent: [$file->currentVersion->storage_path => 'isi rusak']);

        $this->artisan('cadangan:uji-pulihkan')->assertFailed();

        $log = AuditLog::query()->where('action', AuditAction::RestoreTestFailed)->sole();
        $this->assertSame([$file->currentVersion->id], $log->properties['mismatched_version_ids']);
        Notification::assertSentTo($overseer, SensitiveActionAlert::class, fn (SensitiveActionAlert $alert): bool => $alert->action === AuditAction::RestoreTestFailed);
        Notification::assertSentTo($superAdmin, RestoreTestCompleted::class, fn (RestoreTestCompleted $notification): bool => ! $notification->passed && str_contains($notification->summary, 'tidak cocok'));
        $this->assertEmpty($this->serverConnection()->query("SHOW DATABASES LIKE '".self::RestoreDatabase."'")->fetchAll());
    }

    public function test_a_broken_audit_chain_in_the_restored_copy_fails(): void
    {
        Notification::fake();
        $this->fakeProcesses(afterImport: fn (PDO $restored) => $restored->exec("UPDATE audit_logs SET hash = REPEAT('0', 64) ORDER BY id DESC LIMIT 1"));

        $this->artisan('cadangan:uji-pulihkan')->assertFailed();

        $problems = AuditLog::query()->where('action', AuditAction::RestoreTestFailed)->sole()->properties['problems'];
        $this->assertStringContainsString('Rantai log audit di salinan putus', $problems[0]);
    }

    public function test_refuses_a_restore_database_that_is_the_application_database(): void
    {
        Notification::fake();
        Process::fake();
        config(['cadangan.restore_database' => config('database.connections.mysql.database')]);

        $this->artisan('cadangan:uji-pulihkan')->assertFailed();

        Process::assertNothingRan();
        $this->assertSame(
            ['Basis data uji pulihkan tidak boleh sama dengan basis data aplikasi.'],
            AuditLog::query()->where('action', AuditAction::RestoreTestFailed)->sole()->properties['problems'],
        );
    }

    public function test_an_empty_repository_fails_without_touching_the_database(): void
    {
        Notification::fake();
        $this->fakeProcesses(['*restic*snapshots*' => Process::result('[]')]);

        $this->artisan('cadangan:uji-pulihkan')->assertFailed();

        Process::assertDidntRun(fn (PendingProcess $process): bool => str_contains(implode(' ', $process->command), 'DATABASE'));
        $this->assertSame(['Repositori cadangan belum berisi snapshot.'], AuditLog::query()->where('action', AuditAction::RestoreTestFailed)->sole()->properties['problems']);
    }

    public function test_missing_configuration_fails(): void
    {
        Notification::fake();
        Process::fake();
        config(['cadangan.repository' => null]);

        $this->artisan('cadangan:uji-pulihkan')->assertFailed();

        Process::assertNothingRan();
        $this->assertStringContainsString('belum dikonfigurasi', AuditLog::query()->where('action', AuditAction::RestoreTestFailed)->sole()->properties['problems'][0]);
    }

    public function test_runs_every_three_months_at_three_in_the_morning_business_time(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains($event->command, 'cadangan:uji-pulihkan'));

        $this->assertSame('0 3 1 1,4,7,10 *', $event?->expression);
        $this->assertSame(config('app.business_timezone'), $event->timezone);
    }

    public function test_review_notification_links_to_the_audit_log_page(): void
    {
        $overseer = $this->userWithRole(RoleSlug::DewanPengawas);
        $overseer->notify(new RestoreTestCompleted(true, 'Uji pulihkan cadangan berhasil.'));

        $this->assertSame(['audit_log_page' => true, 'message' => 'Uji pulihkan cadangan berhasil.'], $overseer->notifications()->sole()->data);
    }
}
