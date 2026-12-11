<?php

namespace Tests\Feature\Filament;

use App\Enums\ApprovalStatus;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Filament\Widgets\AccountSummary;
use App\Filament\Widgets\AuditLogStatusOverview;
use App\Filament\Widgets\LatestNotifications;
use App\Filament\Widgets\OwnPendingRequests;
use App\Models\ApprovalRequest;
use App\Models\User;
use App\Notifications\ApprovalRequestUpdated;
use App\Services\AuditLogger;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Dasbor panel Super Admin (US-28, keputusan Langkah 5b): notifikasinya, ringkasan akun, pengajuan miliknya yang
 * menunggu, dan status log.
 */
class PanelDashboardTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = $this->userWithRole(RoleSlug::SuperAdmin);
        $this->actingAsVerified($this->superAdmin);
    }

    public function test_panel_dashboard_shows_the_widgets(): void
    {
        $this->get('/panel')
            ->assertOk()
            ->assertSeeLivewire(LatestNotifications::class)
            ->assertSeeLivewire(AccountSummary::class)
            ->assertSeeLivewire(OwnPendingRequests::class)
            ->assertSeeLivewire(AuditLogStatusOverview::class);
    }

    public function test_notifications_of_the_super_admin_are_listed(): void
    {
        $approvalRequest = ApprovalRequest::factory()->create(['requested_by' => $this->superAdmin->id]);
        $this->superAdmin->notify(new ApprovalRequestUpdated($approvalRequest, AuditAction::ApprovalApproved, 'Ketua menyetujui pengajuan Reset 2FA.'));
        $this->userWithRole(RoleSlug::DewanPengawas)->notify(new ApprovalRequestUpdated($approvalRequest, AuditAction::ApprovalRequested, 'Pesan untuk orang lain.'));

        Livewire::test(LatestNotifications::class)
            ->assertSee('Ketua menyetujui pengajuan Reset 2FA.')
            ->assertDontSee('Pesan untuk orang lain.');
    }

    public function test_only_own_requests_still_awaiting_a_decision_are_listed(): void
    {
        $subject = User::factory()->create(['name' => 'Pegawai Uji', 'email' => 'pegawai.uji@vidatra.sch.id']);
        ApprovalRequest::factory()->about($subject)->create(['requested_by' => $this->superAdmin->id]);
        ApprovalRequest::factory()->about(User::factory()->create(['name' => 'Sudah Diputuskan']))->create(['requested_by' => $this->superAdmin->id, 'status' => ApprovalStatus::Disetujui]);
        ApprovalRequest::factory()->about(User::factory()->create(['name' => 'Milik Orang Lain']))->create();

        Livewire::test(OwnPendingRequests::class)
            ->assertSee('Reset 2FA untuk Pegawai Uji (pegawai.uji@vidatra.sch.id)')
            ->assertDontSee('Sudah Diputuskan')
            ->assertDontSee('Milik Orang Lain');
    }

    public function test_account_summary_counts_active_accounts_per_role_and_inactive_accounts(): void
    {
        $this->userWithRole(RoleSlug::AuditorSpi);
        $this->userWithRole(RoleSlug::AuditorSpi);
        User::factory()->withRole(RoleSlug::AuditorSpi)->inactive()->create();

        Livewire::test(AccountSummary::class)->assertSee('Auditor SPI')->assertSee('Nonaktif');

        $stats = collect((fn (): array => $this->getStats())->call(new AccountSummary))->mapWithKeys(fn (Stat $stat): array => [$stat->getLabel() => $stat->getValue()]);
        $this->assertSame(2, $stats['Auditor SPI']);
        $this->assertSame(1, $stats['Nonaktif']);
        $this->assertSame(1, $stats['Super Admin']);
        $this->assertSame(3, $stats['Total aktif']);
    }

    public function test_account_summary_counts_an_account_with_two_roles_once_in_the_total(): void
    {
        User::factory()->withRole(RoleSlug::KepalaSpi)->withRole(RoleSlug::AuditorSpi)->create();

        Livewire::test(AccountSummary::class)->assertSee('Satu akun bisa memegang dua peran');

        $stats = collect((fn (): array => $this->getStats())->call(new AccountSummary))->mapWithKeys(fn (Stat $stat): array => [$stat->getLabel() => $stat->getValue()]);
        $this->assertSame(1, $stats['Kepala SPI']);
        $this->assertSame(1, $stats['Auditor SPI']);
        $this->assertSame(2, $stats['Total aktif']);
    }

    public function test_log_status_shows_the_last_verification(): void
    {
        Livewire::test(AuditLogStatusOverview::class)->assertSee('Belum pernah diverifikasi');

        app(AuditLogger::class)->record(AuditAction::LogVerified, null, ['is_valid' => false, 'checked_rows' => 9, 'broken_at_id' => 7]);

        Livewire::test(AuditLogStatusOverview::class)->assertSee('Putus di baris 7')->assertSee('Belum ada salinan');
    }

    public function test_log_status_shows_the_last_backup_and_restore_test(): void
    {
        Livewire::test(AuditLogStatusOverview::class)->assertSee('Belum dikonfigurasi')->assertSee('Belum pernah diuji');

        app(AuditLogger::class)->record(AuditAction::BackupCompleted, null, ['snapshot_id' => 'abc123']);
        app(AuditLogger::class)->record(AuditAction::RestoreTestFailed, null, ['sampled_files' => 0, 'problems' => ['Snapshot tidak berisi dump basis data.']]);

        Livewire::test(AuditLogStatusOverview::class)
            ->assertSee('Berhasil ·')
            ->assertSee('Snapshot tidak berisi dump basis data.');
    }

    public function test_other_roles_cannot_open_the_panel_dashboard(): void
    {
        $this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))->get('/panel')->assertForbidden();
    }
}
