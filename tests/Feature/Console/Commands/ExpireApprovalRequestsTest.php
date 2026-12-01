<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\ApprovalStatus;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\ApprovalRequest;
use App\Models\User;
use App\Notifications\ApprovalRequestUpdated;
use App\Notifications\SensitiveActionAlert;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\AssertsAuditLog;
use Tests\TestCase;

class ExpireApprovalRequestsTest extends TestCase
{
    use AssertsAuditLog;
    use LazilyRefreshDatabase;

    public function test_cancels_requests_older_than_seven_days_and_notifies_the_requester(): void
    {
        Notification::fake();
        $dewanPengawas = User::factory()->withRole(RoleSlug::DewanPengawas)->create();
        $expired = ApprovalRequest::factory()->create(['expires_at' => now()->subMinute()]);
        $pending = ApprovalRequest::factory()->create();

        $this->artisan('persetujuan:batalkan-kedaluwarsa')
            ->expectsOutput('1 pengajuan dibatalkan karena lewat 7 hari.')
            ->assertSuccessful();

        $this->assertSame(ApprovalStatus::Kedaluwarsa, $expired->fresh()->status);
        $this->assertSame(ApprovalStatus::Menunggu, $pending->fresh()->status);
        $this->assertNull($this->assertAuditLogged(AuditAction::ApprovalExpired, $expired)->user_id);
        Notification::assertSentTo($expired->requester, ApprovalRequestUpdated::class);
        Notification::assertSentTo($dewanPengawas, SensitiveActionAlert::class, fn (SensitiveActionAlert $alert): bool => $alert->ipAddress === null);
    }

    public function test_is_scheduled_hourly(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains($event->command, 'persetujuan:batalkan-kedaluwarsa'));

        $this->assertSame('0 * * * *', $event?->expression);
    }
}
