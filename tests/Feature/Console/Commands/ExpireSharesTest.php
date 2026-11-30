<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\ShareStatus;
use App\Models\Share;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\AssertsAuditLog;
use Tests\TestCase;

class ExpireSharesTest extends TestCase
{
    use AssertsAuditLog;
    use LazilyRefreshDatabase;

    public function test_ends_active_and_pending_shares_past_their_expiry_date_and_logs_each(): void
    {
        $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 12, 11)->setTime(0, 5));
        $expiredActive = Share::factory()->expiresOn('2026-12-10')->create();
        $expiredPending = Share::factory()->pending()->expiresOn('2026-12-10')->create();
        $lastDay = Share::factory()->expiresOn('2026-12-11')->create();
        $revoked = Share::factory()->expiresOn('2026-12-01')->create(['status' => ShareStatus::Dicabut]);

        $this->artisan('berbagi:akhiri-kedaluwarsa')
            ->expectsOutput('2 share diakhiri karena kedaluwarsa.')
            ->assertSuccessful();

        $this->assertSame(ShareStatus::Kedaluwarsa, $expiredActive->fresh()->status);
        $this->assertSame(ShareStatus::Kedaluwarsa, $expiredPending->fresh()->status);
        $this->assertNotNull($expiredActive->fresh()->ended_at);
        $this->assertSame(ShareStatus::Aktif, $lastDay->fresh()->status);
        $this->assertSame(ShareStatus::Dicabut, $revoked->fresh()->status);
        $this->assertNull($this->assertAuditLogged(AuditAction::ShareExpired, $expiredActive)->user_id);
        $this->assertAuditLogged(AuditAction::ShareExpired, $expiredPending);
    }

    public function test_is_scheduled_daily_after_midnight_business_time(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains($event->command, 'berbagi:akhiri-kedaluwarsa'));

        $this->assertNotNull($event);
        $this->assertSame('5 0 * * *', $event->expression);
        $this->assertSame(config('app.business_timezone'), $event->timezone);
    }
}
