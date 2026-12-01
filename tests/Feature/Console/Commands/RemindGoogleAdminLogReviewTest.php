<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\GoogleAdminLogReviewDue;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Pengingat dan catatan tinjauan log admin Google tiap 3 bulan (US-27, r2 6.8 butir 5).
 */
class RemindGoogleAdminLogReviewTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    public function test_reminds_active_oversight_members_by_database_and_mail_and_logs_it(): void
    {
        Notification::fake();
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);
        $inactive = User::factory()->withRole(RoleSlug::DewanPengawas)->inactive()->create();
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);

        $this->artisan('log:ingatkan-tinjauan-google')->assertSuccessful();

        Notification::assertSentTo($dewanPengawas, GoogleAdminLogReviewDue::class, fn (GoogleAdminLogReviewDue $notification, array $channels): bool => $channels === ['database', 'mail']);
        Notification::assertNotSentTo([$inactive, $headOfSpi], GoogleAdminLogReviewDue::class);
        $this->assertSame([$dewanPengawas->email], AuditLog::query()->where('action', AuditAction::GoogleAdminLogReviewReminded)->sole()->properties['recipients']);
    }

    public function test_is_scheduled_on_the_first_day_of_each_quarter_at_eight_business_time(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains($event->command, 'log:ingatkan-tinjauan-google'));

        $this->assertSame('0 8 1 1,4,7,10 *', $event?->expression);
        $this->assertSame(config('app.business_timezone'), $event->timezone);
    }

    public function test_reminder_links_to_the_audit_log_page(): void
    {
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);
        $dewanPengawas->notifyNow(new GoogleAdminLogReviewDue, ['database']);

        $this->actingAsVerified($dewanPengawas)->get(route('notifikasi.buka', $dewanPengawas->notifications()->sole()))
            ->assertRedirect(route('log-audit.index'));
    }

    public function test_dewan_pengawas_records_the_review_result_in_the_audit_log(): void
    {
        $this->freezeTime();
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);

        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index'))->assertInertia(fn (Assert $page) => $page
            ->where('googleReview.last', null)
            ->where('googleReview.is_overdue', true));

        $this->actingAsVerified($dewanPengawas)->post(route('log-audit.tinjauan-google'), [
            'reviewed_on' => now(config('app.business_timezone'))->toDateString(),
            'has_findings' => '1',
            'notes' => 'Ada reset sandi akun PIC tanpa tiket; sudah dikonfirmasi ke Admin IT.',
        ])->assertRedirect(route('log-audit.index'));

        $log = AuditLog::query()->where('action', AuditAction::GoogleAdminLogReviewed)->sole();
        $this->assertSame($dewanPengawas->id, $log->user_id);
        $this->assertTrue($log->properties['has_findings']);
        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index'))->assertInertia(fn (Assert $page) => $page
            ->where('googleReview.last.has_findings', true)
            ->where('googleReview.last.user', $dewanPengawas->name)
            ->where('googleReview.is_overdue', false));
    }

    public function test_review_older_than_three_months_is_overdue(): void
    {
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);
        $this->actingAsVerified($dewanPengawas)->post(route('log-audit.tinjauan-google'), [
            'reviewed_on' => now(config('app.business_timezone'))->subMonths(3)->subDay()->toDateString(),
            'has_findings' => '0',
            'notes' => 'Tidak ada temuan.',
        ]);

        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index'))
            ->assertInertia(fn (Assert $page) => $page->where('googleReview.is_overdue', true));
    }

    public function test_only_dewan_pengawas_records_reviews_with_required_notes_and_no_future_dates(): void
    {
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);

        $this->actingAsVerified($dewanPengawas)->post(route('log-audit.tinjauan-google'), [
            'reviewed_on' => now(config('app.business_timezone'))->addDay()->toDateString(),
            'has_findings' => '0',
        ])->assertSessionHasErrors([
            'reviewed_on' => 'Tanggal tinjauan tidak boleh di masa depan.',
            'notes' => 'Catatan hasil tinjauan wajib diisi.',
        ]);
        $this->actingAsVerified($this->userWithRole(RoleSlug::SuperAdmin))->post(route('log-audit.tinjauan-google'), [
            'reviewed_on' => now(config('app.business_timezone'))->toDateString(),
            'has_findings' => '0',
            'notes' => 'Coba.',
        ])->assertForbidden();
    }
}
