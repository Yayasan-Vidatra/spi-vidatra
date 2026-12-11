<?php

namespace Tests\Feature\Console\Commands;

use App\Console\Commands\CheckProductionReadiness;
use App\Enums\AuditAction;
use App\Jobs\RecordQueueHeartbeat;
use App\Models\LogHashRecipient;
use App\Services\AuditLogger;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * sistem:cek-produksi (Langkah 6a).
 */
class CheckProductionReadinessTest extends TestCase
{
    use LazilyRefreshDatabase;

    private ?Process $fakeClamd = null;

    private string $keyPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->keyPath = tempnam(sys_get_temp_dir(), 'kunci');
        file_put_contents($this->keyPath, 'ISI-KUNCI-RAHASIA');
        chmod($this->keyPath, 0600);
    }

    protected function tearDown(): void
    {
        $this->fakeClamd?->stop(0);
        @unlink($this->keyPath);

        parent::tearDown();
    }

    /**
     * Server yang siap: semua pemeriksaan lolos. clamd palsu membalas satu pemindaian dengan "stream: OK"; PHP dipakai
     * sebagai pengganti gs karena sama-sama menerima --version.
     */
    private function configureReadyServer(bool $withBackup = true): void
    {
        LogHashRecipient::query()->create(['email' => 'pengawas@contoh.id']);

        if ($withBackup) {
            $this->travel(-3)->hours();
            app(AuditLogger::class)->record(AuditAction::BackupCompleted, null, ['snapshot_id' => 'a1b2c3d4']);
            $this->travelBack();
        }

        $this->fakeClamd = new Process([PHP_BINARY, base_path('tests/Fixtures/fake-clamd.php'), 'stream: OK']);
        $this->fakeClamd->start();
        $this->fakeClamd->waitUntil(fn (string $type, string $output): bool => str_contains($output, "\n"));

        config([
            'app.debug' => false,
            'app.url' => 'https://spi.vidatra.sch.id',
            'session.secure' => true,
            'berkas.encryption.key_path' => $this->keyPath,
            'berkas.scanner' => 'clamav',
            'berkas.clamav.socket' => 'tcp://'.trim($this->fakeClamd->getOutput()),
            'berkas.read_only.ghostscript_path' => PHP_BINARY,
            'mail.default' => 'smtp',
            'mail.mailers.smtp.password' => 'SANDI-SMTP-RAHASIA',
            'queue.default' => 'redis',
        ]);
        Cache::forever(CheckProductionReadiness::SchedulerHeartbeatKey, now()->subMinute()->timestamp);
        Cache::forever(CheckProductionReadiness::QueueHeartbeatKey, now()->subMinute()->timestamp);
        $this->app->detectEnvironment(fn (): string => 'production');
    }

    public function test_ready_server_passes_every_check(): void
    {
        $this->configureReadyServer();

        $this->artisan('sistem:cek-produksi')
            ->expectsOutputToContain('Semua pemeriksaan lolos.')
            ->doesntExpectOutputToContain('GAGAL')
            ->assertSuccessful();
    }

    public function test_failures_are_listed_with_a_non_zero_exit_code_and_without_secret_values(): void
    {
        $this->configureReadyServer();
        config(['app.debug' => true, 'mail.default' => 'log', 'queue.default' => 'sync', 'berkas.scanner' => 'lokal']);
        Cache::forever(CheckProductionReadiness::QueueHeartbeatKey, now()->subMinutes(10)->timestamp);
        Cache::forget(CheckProductionReadiness::SchedulerHeartbeatKey);

        $this->artisan('sistem:cek-produksi')
            ->expectsOutputToContain('6 pemeriksaan gagal.')
            ->expectsOutputToContain('pasang cron schedule:run')
            ->doesntExpectOutputToContain('ISI-KUNCI-RAHASIA')
            ->doesntExpectOutputToContain('SANDI-SMTP-RAHASIA')
            ->doesntExpectOutputToContain((string) config('app.key'))
            ->assertFailed();
    }

    public function test_missing_key_unreachable_clamd_and_invalid_ghostscript_fail(): void
    {
        $this->configureReadyServer();
        config([
            'berkas.encryption.key_path' => $this->keyPath.'-tidak-ada',
            'berkas.clamav.socket' => 'tcp://127.0.0.1:1',
            'berkas.read_only.ghostscript_path' => base_path('tidak-ada/gs'),
        ]);

        $this->artisan('sistem:cek-produksi')->expectsOutputToContain('3 pemeriksaan gagal.')->assertFailed();
    }

    public function test_last_successful_backup_older_than_26_hours_fails(): void
    {
        $this->configureReadyServer();
        $this->travel(24)->hours();
        Cache::forever(CheckProductionReadiness::SchedulerHeartbeatKey, now()->timestamp);
        Cache::forever(CheckProductionReadiness::QueueHeartbeatKey, now()->timestamp);
        app(AuditLogger::class)->record(AuditAction::BackupFailed, null, ['problems' => ['restic backup gagal']]);

        $this->artisan('sistem:cek-produksi')->expectsOutputToContain('27 jam lalu')->expectsOutputToContain('1 pemeriksaan gagal.')->assertFailed();
    }

    public function test_no_successful_backup_yet_fails(): void
    {
        $this->configureReadyServer(withBackup: false);

        $this->artisan('sistem:cek-produksi')->expectsOutputToContain('belum pernah berhasil')->expectsOutputToContain('1 pemeriksaan gagal.')->assertFailed();
    }

    public function test_key_readable_by_others_fails(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Izin POSIX tidak berlaku di Windows; diuji di CI Linux.');
        }

        $this->configureReadyServer();
        chmod($this->keyPath, 0644);

        $this->artisan('sistem:cek-produksi')->expectsOutputToContain('mode 0644')->assertFailed();
    }

    public function test_scheduler_records_its_heartbeat_and_queues_the_worker_heartbeat_every_minute(): void
    {
        Queue::fake();
        $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => $event->description === 'detak-scheduler');

        $this->assertSame('* * * * *', $event->expression);
        $event->run($this->app);

        $this->assertNotNull(Cache::get(CheckProductionReadiness::SchedulerHeartbeatKey));
        Queue::assertPushed(RecordQueueHeartbeat::class);

        (new RecordQueueHeartbeat)->handle();
        $this->assertNotNull(Cache::get(CheckProductionReadiness::QueueHeartbeatKey));
    }
}
