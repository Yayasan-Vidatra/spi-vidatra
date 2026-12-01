<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\SensitiveActionAlert;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Verifikasi rantai hash log audit (US-24) dan baris genesis yang menutup race condition pada tabel kosong.
 */
class VerifyAuditLogTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function writeRows(int $count): void
    {
        $assignment = Assignment::factory()->create();

        for ($row = 1; $row <= $count; $row++) {
            app(AuditLogger::class)->record(AuditAction::AssignmentClosed, $assignment, ['row' => $row]);
        }
    }

    public function test_chain_starts_with_the_only_row_without_a_previous_hash(): void
    {
        $this->writeRows(2);

        $genesis = AuditLog::query()->orderBy('id')->first();
        $this->assertSame(AuditAction::LogGenesis, $genesis->action);
        $this->assertSame(1, AuditLog::query()->whereNull('previous_hash')->count());
    }

    public function test_intact_chain_passes_and_the_check_is_logged(): void
    {
        $this->writeRows(3);
        $head = AuditLog::query()->latest('id')->first();

        $this->artisan('log:verifikasi')
            ->expectsOutputToContain("Rantai log audit utuh: 4 baris, hash ujung {$head->hash}")
            ->assertSuccessful();

        $check = AuditLog::query()->where('action', AuditAction::LogVerified)->sole();
        $this->assertTrue($check->properties['is_valid']);
        $this->assertSame($head->hash, $check->previous_hash);
    }

    public function test_changed_row_breaks_the_chain_and_alerts_the_team(): void
    {
        Notification::fake();
        $dewanPengawas = User::factory()->withRole(RoleSlug::DewanPengawas)->create();
        $this->writeRows(3);
        $tampered = AuditLog::query()->where('properties->row', 2)->sole();
        DB::table('audit_logs')->where('id', $tampered->id)->update(['ip_address' => '6.6.6.6']);

        $this->artisan('log:verifikasi')
            ->expectsOutputToContain("putus di baris {$tampered->id}: Isi baris tidak cocok dengan hash-nya")
            ->assertFailed();

        $this->assertFalse(AuditLog::query()->where('action', AuditAction::LogVerified)->sole()->properties['is_valid']);
        Notification::assertSentTo($dewanPengawas, SensitiveActionAlert::class, fn (SensitiveActionAlert $alert): bool => str_contains($alert->summary, "baris {$tampered->id}"));
    }

    public function test_deleted_row_breaks_the_chain_at_the_next_row(): void
    {
        $this->writeRows(3);
        $deleted = AuditLog::query()->where('properties->row', 2)->sole();
        $next = AuditLog::query()->where('properties->row', 3)->sole();
        DB::table('audit_logs')->where('id', $deleted->id)->delete();

        $this->artisan('log:verifikasi')
            ->expectsOutputToContain("putus di baris {$next->id}: previous_hash tidak cocok")
            ->assertFailed();
    }
}
