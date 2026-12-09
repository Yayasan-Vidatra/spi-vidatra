<?php

namespace Tests\Feature\Notifications;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\User;
use App\Notifications\SensitiveActionAlert;
use App\Services\SensitiveActionAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SensitiveActionAlertTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_alert_goes_by_database_and_mail_to_active_oversight_and_spi_team_only(): void
    {
        Notification::fake();
        $recipients = [
            User::factory()->withRole(RoleSlug::DewanPengawas)->create(),
            User::factory()->withRole(RoleSlug::KepalaSpi)->create(),
            User::factory()->withRole(RoleSlug::AuditorSpi)->create(),
        ];
        $others = [
            User::factory()->withRole(RoleSlug::SuperAdmin)->create(),
            User::factory()->withRole(RoleSlug::PengurusYayasan)->create(),
            User::factory()->withRole(RoleSlug::DewanPengawas)->inactive()->create(),
        ];

        app(SensitiveActionAlerts::class)->send(AuditAction::UserLoggedIn, 'Super Admin masuk ke aplikasi.', $others[0]);

        Notification::assertSentTo($recipients, SensitiveActionAlert::class, fn (SensitiveActionAlert $alert, array $channels): bool => $channels === ['database', 'mail']);
        Notification::assertNotSentTo($others, SensitiveActionAlert::class);
    }

    public function test_mail_states_who_what_when_and_ip(): void
    {
        $alert = new SensitiveActionAlert(AuditAction::UserLoggedIn, 'Super Admin masuk ke aplikasi.', 'Admin IT (admin@vidatra.sch.id)', '10.0.0.7', CarbonImmutable::parse('2026-12-01 00:30:00', 'UTC'));
        $alert->id = '9d6f1f3e-6a2b-4c1d-8e7f-0a1b2c3d4e5f';

        $mail = $alert->toMail(User::factory()->make());

        $this->assertSame('Peringatan Folder Kerja SPI: Super Admin masuk ke aplikasi.', $mail->subject);
        $this->assertContains('Siapa: Admin IT (admin@vidatra.sch.id)', $mail->introLines);
        $this->assertContains('Kapan: 01-12-2026 08:30 WITA', $mail->introLines);
        $this->assertContains('IP: 10.0.0.7', $mail->introLines);
        $this->assertSame(route('notifikasi.buka', $alert->id), $mail->actionUrl);
        $this->assertSame('Super Admin masuk ke aplikasi. Oleh Admin IT (admin@vidatra.sch.id), 01-12-2026 08:30 WITA, IP 10.0.0.7.', $alert->toArray(User::factory()->make())['message']);
    }
}
