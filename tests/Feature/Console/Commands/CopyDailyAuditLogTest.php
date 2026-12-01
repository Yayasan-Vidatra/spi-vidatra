<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\LogHashRecipient;
use App\Models\User;
use App\Notifications\AuditHeadHashReport;
use App\Notifications\SensitiveActionAlert;
use App\Services\AuditLogger;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Salinan log harian ke luar server dan hash ujung rantai ke Dewan Pengawas (US-25, F-20).
 */
class CopyDailyAuditLogTest extends TestCase
{
    use LazilyRefreshDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'log-harian-'.uniqid();
        config(['audit.daily_copy_directory' => $this->directory, 'audit.initial_head_hash_recipients' => 'pengawas@contoh.org, Ketua@Contoh.org']);
        $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 12, 2)->setTime(0, 15));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    private function logOn(string $businessDateTime): AuditLog
    {
        $this->travelTo(now(config('app.business_timezone'))->parse($businessDateTime, config('app.business_timezone')));
        $log = app(AuditLogger::class)->record(AuditAction::AssignmentClosed, Assignment::factory()->create());
        $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 12, 2)->setTime(0, 15));

        return $log;
    }

    /**
     * Service account credentials with a freshly generated RSA key, written to a temporary file.
     */
    private function configureDrive(): string
    {
        // PHP di Windows membutuhkan openssl.cnf bawaannya untuk membuat kunci; di Linux tidak.
        $config = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, ...(is_file($config) ? ['config' => $config] : [])];
        $key = openssl_pkey_new($options);
        openssl_pkey_export($key, $privateKey, null, $options);
        $path = $this->directory.'-kunci.json';
        File::put($path, json_encode(['client_email' => 'salin-log@vidatra-internal.iam.gserviceaccount.com', 'private_key' => $privateKey, 'token_uri' => 'https://oauth2.googleapis.com/token']));
        config(['audit.google_drive' => ['credentials_path' => $path, 'folder_id' => 'folder-shared-drive']]);

        return openssl_pkey_get_details($key)['key'];
    }

    public function test_copies_yesterdays_rows_locally_and_mails_the_head_hash_to_every_recipient(): void
    {
        Notification::fake();
        $yesterday = $this->logOn('2026-12-01 23:59:00');
        $dayBefore = $this->logOn('2026-11-30 23:59:00');

        $this->artisan('log:salin-harian')->assertSuccessful();

        $copy = json_decode(File::get("{$this->directory}/log-audit-2026-12-01.json"), true);
        $this->assertContains($yesterday->id, array_column($copy['rows'], 'id'));
        $this->assertNotContains($dayBefore->id, array_column($copy['rows'], 'id'));
        $this->assertTrue($copy['chain']['is_valid']);
        $logged = AuditLog::query()->where('action', AuditAction::LogCopied)->sole();
        $this->assertSame(['ketua@contoh.org', 'pengawas@contoh.org'], $logged->properties['recipients']);
        $this->assertSame('belum dikonfigurasi', $logged->properties['upload']);
        $this->assertSame($copy['chain']['head_hash'], $logged->properties['head_hash']);
        Notification::assertSentOnDemand(AuditHeadHashReport::class, function (AuditHeadHashReport $report, array $channels, AnonymousNotifiable $notifiable): bool {
            $mail = $report->toMail($notifiable);

            return $notifiable->routes['mail'] === ['ketua@contoh.org', 'pengawas@contoh.org']
                && in_array('Penerima surel ini: ketua@contoh.org, pengawas@contoh.org', $mail->introLines, true);
        });
    }

    public function test_uploads_to_the_shared_drive_with_a_signed_service_account_token(): void
    {
        Notification::fake();
        $publicKey = $this->configureDrive();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-uji']),
            'www.googleapis.com/upload/*' => Http::response(['id' => 'berkas-drive-1']),
        ]);

        $this->artisan('log:salin-harian')->assertSuccessful();

        Http::assertSent(function (Request $request) use ($publicKey): bool {
            if ($request->url() !== 'https://oauth2.googleapis.com/token') {
                return false;
            }

            [$header, $claims, $signature] = explode('.', $request['assertion']);
            $decodedClaims = json_decode(base64_decode(strtr($claims, '-_', '+/')), true);

            return openssl_verify("{$header}.{$claims}", base64_decode(strtr($signature, '-_', '+/')), $publicKey, OPENSSL_ALGO_SHA256) === 1
                && $decodedClaims['iss'] === 'salin-log@vidatra-internal.iam.gserviceaccount.com';
        });
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'supportsAllDrives=true')
            && $request->hasHeader('Authorization', 'Bearer token-uji')
            && str_contains($request->body(), '"parents":["folder-shared-drive"]'));
        $this->assertSame('berhasil (ID berkas-drive-1)', AuditLog::query()->where('action', AuditAction::LogCopied)->sole()->properties['upload']);
    }

    public function test_failed_upload_is_logged_and_alerted(): void
    {
        Notification::fake();
        $dewanPengawas = User::factory()->withRole(RoleSlug::DewanPengawas)->create();
        $this->configureDrive();
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->artisan('log:salin-harian')->assertFailed();

        $failure = AuditLog::query()->where('action', AuditAction::LogCopyFailed)->sole();
        $this->assertSame('gagal', $failure->properties['upload']);
        $this->assertStringContainsString('Token Google ditolak (HTTP 400)', $failure->properties['problems'][0]);
        Notification::assertSentTo($dewanPengawas, SensitiveActionAlert::class, fn (SensitiveActionAlert $alert): bool => str_contains($alert->summary, 'Salinan log harian 2026-12-01 bermasalah'));
        Notification::assertSentOnDemand(AuditHeadHashReport::class);
    }

    public function test_missing_recipients_is_a_failure(): void
    {
        Notification::fake();
        config(['audit.initial_head_hash_recipients' => '']);

        $this->artisan('log:salin-harian')->expectsOutputToContain('Belum ada alamat penerima')->assertFailed();

        Notification::assertNothingSentTo(new AnonymousNotifiable);
    }

    public function test_env_recipients_only_fill_an_empty_table(): void
    {
        Notification::fake();
        LogHashRecipient::query()->create(['email' => 'disetujui@contoh.org']);

        $this->artisan('log:salin-harian')->assertSuccessful();

        $this->assertSame(['disetujui@contoh.org'], AuditLog::query()->where('action', AuditAction::LogCopied)->sole()->properties['recipients']);
    }

    public function test_old_local_copies_are_removed_after_thirty_days(): void
    {
        Notification::fake();
        File::ensureDirectoryExists($this->directory);
        File::put("{$this->directory}/log-audit-2026-10-01.json", '{}');
        touch("{$this->directory}/log-audit-2026-10-01.json", now()->subDays(31)->getTimestamp());

        $this->artisan('log:salin-harian', ['--tanggal' => '2026-11-30'])->assertSuccessful();

        $this->assertFileDoesNotExist("{$this->directory}/log-audit-2026-10-01.json");
        $this->assertFileExists("{$this->directory}/log-audit-2026-11-30.json");
    }

    public function test_is_scheduled_daily_at_quarter_past_midnight_business_time(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains($event->command, 'log:salin-harian'));

        $this->assertSame('15 0 * * *', $event?->expression);
        $this->assertSame(config('app.business_timezone'), $event->timezone);
    }
}
