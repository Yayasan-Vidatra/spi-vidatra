<?php

namespace Tests\Feature\Console\Commands;

use App\Console\Commands\RunBackup;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\AuditLog;
use App\Notifications\SensitiveActionAlert;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Cadangan harian basis data dan berkas lewat restic (NF-04, Langkah 6b). restic dan mysqldump dipalsukan.
 */
class RunBackupTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private string $workDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'cadangan-'.uniqid();
        config([
            'cadangan.repository' => 'rclone:spi-cadangan:restic',
            'cadangan.password_file' => '/etc/spi-vidatra/restic.pass',
            'cadangan.rclone_config' => '/etc/spi-vidatra/rclone.conf',
            'cadangan.work_directory' => $this->workDirectory,
        ]);
        // Rabu: bukan hari prune.
        $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 12, 16)->setTime(1, 30));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->workDirectory);

        parent::tearDown();
    }

    /**
     * mysqldump palsu menulis dump ke --result-file; restic backup palsu melaporkan ringkasan JSON.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function fakeProcesses(array $overrides = []): void
    {
        Process::fake(array_replace([
            '*mysqldump*' => function (PendingProcess $process) {
                $resultFile = substr(collect($process->command)->first(fn (string $argument): bool => str_starts_with($argument, '--result-file=')), strlen('--result-file='));
                file_put_contents($resultFile, 'CREATE TABLE audit_logs (id int);');

                return Process::result();
            },
            '*restic*backup*' => Process::result(implode("\n", [
                json_encode(['message_type' => 'status', 'percent_done' => 0.5]),
                json_encode(['message_type' => 'summary', 'snapshot_id' => 'a1b2c3d4', 'total_files_processed' => 42, 'data_added' => 1024]),
            ])),
            '*' => Process::result(),
        ], $overrides));
    }

    public function test_dumps_the_database_backs_up_dump_and_files_as_one_snapshot_and_applies_retention(): void
    {
        $this->fakeProcesses();

        $this->artisan('cadangan:jalankan')->assertSuccessful();

        $dumpDirectory = $this->workDirectory.'/dump';
        Process::assertRan(fn (PendingProcess $process): bool => str_contains($process->command[0], 'mysqldump')
            && in_array('--single-transaction', $process->command, true)
            && end($process->command) === config('database.connections.mysql.database')
            && array_key_exists('MYSQL_PWD', $process->environment));
        Process::assertRan(fn (PendingProcess $process): bool => array_slice($process->command, 1) === ['backup', '--json', '--tag', 'spi-vidatra', $dumpDirectory, RunBackup::filesRoot()]
            && $process->environment === ['RESTIC_REPOSITORY' => 'rclone:spi-cadangan:restic', 'RESTIC_PASSWORD_FILE' => '/etc/spi-vidatra/restic.pass', 'RCLONE_CONFIG' => '/etc/spi-vidatra/rclone.conf']);
        Process::assertRan(fn (PendingProcess $process): bool => array_slice($process->command, 1) === ['forget', '--keep-daily', '30', '--keep-monthly', '12', '--keep-yearly', '10']);
        Process::assertRan(fn (PendingProcess $process): bool => array_slice($process->command, 1) === ['unlock']);
        $this->assertDirectoryDoesNotExist($dumpDirectory);

        $log = AuditLog::query()->where('action', AuditAction::BackupCompleted)->sole();
        $this->assertNull($log->user_id);
        $this->assertSame('a1b2c3d4', $log->properties['snapshot_id']);
        $this->assertSame(42, $log->properties['files']);
        $this->assertSame(strlen('CREATE TABLE audit_logs (id int);'), $log->properties['dump_bytes']);
        $this->assertFalse($log->properties['pruned']);
    }

    public function test_the_encryption_key_and_server_configuration_are_not_backed_up(): void
    {
        $this->fakeProcesses();
        config(['berkas.encryption.key_path' => '/etc/spi-vidatra/berkas-rahasia.key']);

        $this->artisan('cadangan:jalankan')->assertSuccessful();

        Process::assertDidntRun(fn (PendingProcess $process): bool => in_array('backup', $process->command, true)
            && collect($process->command)->contains(fn (string $argument): bool => str_contains($argument, '/etc/spi-vidatra') || str_contains($argument, '.key')));
    }

    public function test_prunes_once_a_week_on_sunday(): void
    {
        $this->fakeProcesses();
        $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 12, 20)->setTime(1, 30));

        $this->artisan('cadangan:jalankan')->assertSuccessful();

        Process::assertRan(fn (PendingProcess $process): bool => in_array('forget', $process->command, true) && end($process->command) === '--prune');
        $this->assertTrue(AuditLog::query()->where('action', AuditAction::BackupCompleted)->sole()->properties['pruned']);
    }

    public function test_a_failing_restic_run_is_logged_alerted_and_leaves_no_dump_behind(): void
    {
        Notification::fake();
        $overseer = $this->userWithRole(RoleSlug::DewanPengawas);
        $this->fakeProcesses(['*restic*backup*' => Process::result(errorOutput: 'Fatal: unable to open repository', exitCode: 1)]);

        $this->artisan('cadangan:jalankan')->assertFailed();

        $log = AuditLog::query()->where('action', AuditAction::BackupFailed)->sole();
        $this->assertSame(['restic backup gagal (kode 1): Fatal: unable to open repository'], $log->properties['problems']);
        $this->assertFalse(AuditLog::query()->where('action', AuditAction::BackupCompleted)->exists());
        Process::assertDidntRun(fn (PendingProcess $process): bool => in_array('forget', $process->command, true));
        $this->assertDirectoryDoesNotExist($this->workDirectory.'/dump');
        Notification::assertSentTo($overseer, SensitiveActionAlert::class, fn (SensitiveActionAlert $alert): bool => $alert->action === AuditAction::BackupFailed
            && str_contains($alert->summary, 'unable to open repository'));
    }

    public function test_a_failing_dump_stops_before_restic(): void
    {
        $this->fakeProcesses(['*mysqldump*' => Process::result(errorOutput: 'Access denied', exitCode: 2)]);

        $this->artisan('cadangan:jalankan')->assertFailed();

        Process::assertDidntRun(fn (PendingProcess $process): bool => in_array('backup', $process->command, true));
        $this->assertSame(['mysqldump gagal (kode 2): Access denied'], AuditLog::query()->where('action', AuditAction::BackupFailed)->sole()->properties['problems']);
    }

    public function test_missing_configuration_only_warns_outside_production(): void
    {
        Process::fake();
        config(['cadangan.repository' => null]);

        $this->artisan('cadangan:jalankan')->expectsOutputToContain('belum dikonfigurasi')->assertFailed();

        Process::assertNothingRan();
        $this->assertFalse(AuditLog::query()->where('action', AuditAction::BackupFailed)->exists());
    }

    public function test_missing_configuration_is_a_logged_and_alerted_failure_in_production(): void
    {
        Notification::fake();
        Process::fake();
        $overseer = $this->userWithRole(RoleSlug::DewanPengawas);
        config(['cadangan.password_file' => null]);
        $this->app['env'] = 'production';

        $this->artisan('cadangan:jalankan')->assertFailed();

        Process::assertNothingRan();
        $this->assertStringContainsString('belum dikonfigurasi', AuditLog::query()->where('action', AuditAction::BackupFailed)->sole()->properties['problems'][0]);
        Notification::assertSentTo($overseer, SensitiveActionAlert::class);
    }

    public function test_runs_daily_at_half_past_one_business_time(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains($event->command, 'cadangan:jalankan'));

        $this->assertSame('30 1 * * *', $event?->expression);
        $this->assertSame(config('app.business_timezone'), $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
    }
}
