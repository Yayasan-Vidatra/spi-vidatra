<?php

namespace Tests\Feature\Filament;

use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\ApprovalRequest;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\SensitiveActionAlert;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * H-12 Pengguna dan Peran (US-22): Super Admin hanya mengajukan; tidak ada perubahan akun sebelum disetujui.
 */
class UsersTableTest extends TestCase
{
    use AssertsAuditLog;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = $this->userWithRole(RoleSlug::SuperAdmin);
        $this->actingAs($this->superAdmin);
    }

    public function test_super_admin_requests_head_of_spi_roles_without_changing_the_account_and_the_team_is_alerted(): void
    {
        Notification::fake();
        $auditorInternal = $this->userWithRole(RoleSlug::AuditorSpi);
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('ajukanPerubahanPeran')->table($auditorInternal), data: [
                'roles' => ['kepala-spi', 'auditor-spi'],
                'reason' => 'Penetapan Kepala SPI sesuai SK Yayasan.',
            ])
            ->assertHasNoFormErrors();

        $approvalRequest = ApprovalRequest::query()->sole();
        $this->assertSame(ApprovalType::PerubahanPeran, $approvalRequest->type);
        $this->assertEquals(['roles' => ['kepala-spi', 'auditor-spi'], 'is_chair' => false, 'unit_id' => null], $approvalRequest->payload);
        $this->assertSame(ApprovalStatus::Menunggu, $approvalRequest->status);
        $this->assertFalse($auditorInternal->fresh()->hasRole(RoleSlug::KepalaSpi));
        $this->assertAuditLogged(AuditAction::ApprovalRequested, $approvalRequest, user: $this->superAdmin);
        Notification::assertSentTo($dewanPengawas, SensitiveActionAlert::class, fn (SensitiveActionAlert $alert): bool => $alert->approvalRequestId === $approvalRequest->id);
    }

    public function test_disallowed_role_combination_is_explained_under_the_roles_field(): void
    {
        $user = $this->userWithRole(RoleSlug::AuditorSpi);

        foreach ([['dewan-pengawas', 'kepala-spi'], ['kepala-spi', 'pic-unit']] as $roles) {
            $expected = RoleSlug::combinationRefusal(RoleSlug::tryFromCombination(implode('+', $roles)));

            Livewire::test(ListUsers::class)
                ->callAction(TestAction::make('ajukanPerubahanPeran')->table($user), data: [
                    'roles' => $roles,
                    'unit_id' => Unit::factory()->create()->id,
                    'reason' => 'Coba.',
                ])
                ->assertHasFormErrors(['roles' => [$expected]]);
        }

        $this->assertDatabaseCount('approval_requests', 0);
    }

    public function test_pic_unit_requires_a_unit_and_keeps_it_in_the_request(): void
    {
        $user = User::factory()->create();
        $unit = Unit::factory()->create();

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('ajukanPerubahanPeran')->table($user), data: [
                'roles' => ['pic-unit'],
                'reason' => 'PIC baru.',
            ])
            ->assertHasFormErrors(['unit_id' => 'required']);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('ajukanPerubahanPeran')->table($user), data: [
                'roles' => ['pic-unit'],
                'unit_id' => $unit->id,
                'reason' => 'PIC baru.',
            ])
            ->assertHasNoFormErrors();

        $this->assertSame($unit->id, ApprovalRequest::query()->sole()->payload['unit_id']);
    }

    public function test_deactivating_the_last_super_admin_or_the_only_chair_is_refused(): void
    {
        $chair = User::factory()->withRole(RoleSlug::DewanPengawas, isChair: true)->create();

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('ajukanNonaktifkanAkun')->table($this->superAdmin), data: ['reason' => 'Pindah tugas.'])
            ->assertHasFormErrors(['reason'])
            ->assertActionMounted(TestAction::make('ajukanNonaktifkanAkun')->table($this->superAdmin));
        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('ajukanNonaktifkanAkun')->table($chair), data: ['reason' => 'Masa jabatan selesai.'])
            ->assertHasFormErrors(['reason']);

        $this->assertDatabaseCount('approval_requests', 0);
    }

    public function test_second_pending_request_of_the_same_type_is_refused(): void
    {
        $user = $this->userWithRole(RoleSlug::AuditorSpi);
        ApprovalRequest::factory()->about($user)->create();

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('ajukanResetDuaFaktor')->table($user), data: ['reason' => 'Ponsel hilang.'])
            ->assertHasFormErrors(['reason' => 'Masih ada pengajuan yang sama yang menunggu persetujuan Dewan Pengawas.'])
            ->assertActionMounted(TestAction::make('ajukanResetDuaFaktor')->table($user));

        $this->assertDatabaseCount('approval_requests', 1);
    }

    public function test_reason_is_required(): void
    {
        $user = $this->userWithRole(RoleSlug::AuditorSpi);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('ajukanResetDuaFaktor')->table($user), data: ['reason' => ''])
            ->assertHasFormErrors(['reason' => 'required']);
    }

    public function test_latest_request_column_loads_every_row_in_one_query(): void
    {
        foreach (range(1, 6) as $index) {
            $user = User::factory()->create();
            ApprovalRequest::factory()->about($user)->create(['status' => ApprovalStatus::Ditolak]);
            ApprovalRequest::factory()->about($user)->create();
        }
        $approvalRequestQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$approvalRequestQueries): void {
            $approvalRequestQueries += str_contains($query->sql, 'approval_requests') ? 1 : 0;
        });

        Livewire::test(ListUsers::class)
            ->assertSee('Reset 2FA: Menunggu persetujuan')
            ->assertDontSee('Reset 2FA: Ditolak');

        $this->assertSame(1, $approvalRequestQueries);
    }

    public function test_panel_is_in_indonesian_and_closed_to_other_roles(): void
    {
        $this->actingAsVerified($this->superAdmin)->get('/panel/pengguna')->assertOk()->assertSee('Pengguna dan Peran')->assertSee('Ajukan perubahan peran');
        $this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))->get('/panel/pengguna')->assertForbidden();
    }
}
