<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\ApprovalStatus;
use App\Enums\AuditAction;
use App\Enums\DocumentRequestStatus;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\ApprovalRequest;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\Escalation;
use App\Models\File;
use App\Models\Folder;
use App\Models\FollowUp;
use App\Models\RequestItem;
use App\Models\Role;
use App\Models\Share;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\AssignmentStatusChanged;
use App\Notifications\DocumentRequestReceived;
use App\Notifications\RequestItemsEscalated;
use App\Services\AuditLogger;
use App\Services\DashboardSections;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-04-20 09:00', config('app.business_timezone')));
    }

    private function unit(string $code): Unit
    {
        return Unit::query()->where('code', $code)->sole();
    }

    private function slot(Assignment $assignment, string $dueDate, RequestItemStatus $status = RequestItemStatus::Menunggu, string $name = 'Laporan kas'): RequestItem
    {
        $documentRequest = DocumentRequest::factory()->forAssignment($assignment)->create(['due_date' => $dueDate, 'unit_id' => $this->unit('SMP')->id]);

        return RequestItem::factory()->for($documentRequest)->withStatus($status)->create(['name' => $name]);
    }

    private function file(Assignment $assignment, string $name, bool $isConfidential = false): File
    {
        $factory = File::factory()->withVersion();

        return ($isConfidential ? $factory->confidential() : $factory)->create([
            'folder_id' => Folder::factory()->create(['assignment_id' => $assignment->id])->id,
            'original_name' => $name,
        ]);
    }

    /**
     * Bagian SPI yang tidak boleh sampai ke peran di luar tim SPI dan Dewan Pengawas.
     *
     * @var list<string>
     */
    private const array SpiSections = ['escalations', 'pendingApprovals', 'assignmentsByUnit', 'logStatus', 'latestFiles', 'assignments', 'followUps', 'awaitingReview', 'overdueItems'];

    public function test_pic_sees_requests_of_own_unit_and_what_is_shared_with_them_without_spi_sections(): void
    {
        $pic = User::factory()->picOf($this->unit('SMP'))->withTwoFactor()->acceptedConfidentiality()->create();
        $assignment = Assignment::factory()->create(['code' => 'PGS-2027-001']);
        $later = $this->slot($assignment, '2027-04-30')->documentRequest;
        $overdue = $this->slot($assignment, '2027-04-12', name: 'Rekap gaji')->documentRequest;
        RequestItem::factory()->for($overdue)->withStatus(RequestItemStatus::Diunggah)->create();
        DocumentRequest::factory()->forAssignment($assignment)->create(['unit_id' => $this->unit('SD')->id, 'due_date' => '2027-04-10']);
        $this->slot($assignment, '2027-04-01')->documentRequest->forceFill(['status' => DocumentRequestStatus::Selesai])->save();
        $sharedFile = $this->file($assignment, 'LHA final SMP.pdf');
        Share::factory()->of($sharedFile)->toUser($pic)->expiresOn('2027-05-31')->create();
        Share::factory()->of($this->file($assignment, 'Untuk orang lain.pdf'))->create();
        $pic->notify(new DocumentRequestReceived($later));
        $this->userWithRole(RoleSlug::AuditorSpi)->notify(new DocumentRequestReceived($later));

        $this->actingAsVerified($pic)->get(route('dasbor'))->assertInertia(function (AssertableInertia $page) use ($pic, $later, $overdue): void {
            $page->component('Dasbor')
                ->has('notifications', 1)
                ->where('notifications.0.message', "Permintaan dokumen baru dari SPI: \"{$later->batch->name}\", 1 dokumen, tenggat 30 April 2027.")
                ->where('notifications.0.is_read', false)
                ->where('notifications.0.url', route('notifikasi.buka', $pic->notifications()->sole()->id))
                ->where('auth.user.unread_notification_count', 1)
                ->has('unitRequests', 2)
                ->where('unitRequests.0.id', $overdue->id)
                ->where('unitRequests.0.is_past_due', true)
                ->where('unitRequests.0.item_count', 2)
                ->where('unitRequests.0.pending_count', 1)
                ->where('unitRequests.0.overdue_count', 1)
                ->where('unitRequests.0.url', route('permintaan-dokumen.ruang.show', [$overdue->request_batch_id, $overdue]))
                ->missing('unitRequests.0.assignment_code')
                ->where('unitRequests.1.id', $later->id)
                ->where('unitRequests.1.overdue_count', 0)
                ->has('sharesReceived', 1)
                ->where('sharesReceived.0.name', 'LHA final SMP.pdf')
                ->where('sharesReceived.0.expires_on', '2027-05-31')
                ->where('sharesReceived.0.assignment_code', null);

            foreach (self::SpiSections as $section) {
                $page->missing($section);
            }
        });
    }

    /**
     * @return array<string, array{RoleSlug}>
     */
    public static function shareOnlyRoles(): array
    {
        return [
            'pengurus yayasan' => [RoleSlug::PengurusYayasan],
            'peninjau tamu' => [RoleSlug::PeninjauTamu],
        ];
    }

    #[DataProvider('shareOnlyRoles')]
    public function test_pengurus_and_peninjau_tamu_see_only_what_is_shared_with_them(RoleSlug $roleSlug): void
    {
        $recipient = $this->userWithRole($roleSlug);
        $assignment = Assignment::factory()->create(['code' => 'PGS-2027-002']);
        Share::factory()->of($this->file($assignment, 'LHA final.pdf'))->toUser($recipient)->expiresOn('2027-05-15')->create();
        Share::factory()->of(Folder::factory()->create(['assignment_id' => $assignment->id, 'name' => 'Laporan']))->toRole($roleSlug)->expiresOn('2027-04-30')->create();
        Share::factory()->of($this->file($assignment, 'Sudah lewat.pdf'))->toUser($recipient)->expiresOn('2027-04-19')->create();
        Share::factory()->of($this->file($assignment, 'Menunggu.pdf'))->toUser($recipient)->pending()->create();
        $this->slot($assignment, '2027-04-12');

        $this->actingAsVerified($recipient)->get(route('dasbor'))->assertInertia(function (AssertableInertia $page): void {
            $page->has('sharesReceived', 2)
                ->where('sharesReceived.0.name', 'Laporan')
                ->where('sharesReceived.0.type', 'folder')
                ->where('sharesReceived.0.expires_on', '2027-04-30')
                ->where('sharesReceived.0.assignment_code', 'PGS-2027-002')
                ->where('sharesReceived.1.name', 'LHA final.pdf')
                ->missing('unitRequests');

            foreach (self::SpiSections as $section) {
                $page->missing($section);
            }
        });
    }

    public function test_auditor_sees_own_assignments_slots_awaiting_review_overdue_slots_and_visible_files_only(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($auditor)->create();
        $otherAssignment = Assignment::factory()->create();
        $overdue = $this->slot($assignment, '2027-04-12', RequestItemStatus::PerluPerbaikan, 'Rekap gaji');
        $older = $this->slot($assignment, '2027-04-05', name: 'Laporan kas');
        $uploaded = $this->slot($assignment, '2027-04-12', RequestItemStatus::Diunggah, 'Daftar aset');
        $this->slot($assignment, '2027-04-20');
        $hidden = $this->slot($otherAssignment, '2027-04-01');
        $this->slot($otherAssignment, '2027-04-12', RequestItemStatus::Diunggah);
        $this->slot(Assignment::factory()->withAuditor($auditor)->closed()->create(), '2027-04-12');
        $completed = $this->slot($assignment, '2027-04-12');
        $completed->documentRequest->forceFill(['status' => DocumentRequestStatus::Selesai])->save();
        $visible = $this->file($assignment, 'Kertas kerja.xlsx');
        $this->file($assignment, 'Memo investigasi.pdf', isConfidential: true);
        $this->file($otherAssignment, 'Penugasan lain.pdf');

        $this->actingAsVerified($auditor)->get(route('dasbor'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('assignments', 1)
            ->where('assignments.0.id', $assignment->id)
            ->where('assignments.0.overdue_count', 2)
            ->where('assignments.0.awaiting_review_count', 1)
            ->missing('assignments.0.title')
            // Penanda di menu dan daftarnya selalu sama jumlahnya.
            ->where('auth.user.awaiting_review_count', 1)
            ->where('awaitingReview.total', 1)
            ->where('awaitingReview.items.0.id', $uploaded->id)
            ->where('awaitingReview.items.0.name', 'Daftar aset')
            ->where('overdueItems.total', 2)
            ->has('overdueItems.items', 2)
            ->where('overdueItems.items.0.id', $older->id)
            ->where('overdueItems.items.0.days_late', 15)
            ->where('overdueItems.items.1.id', $overdue->id)
            ->where('overdueItems.items.1.name', 'Rekap gaji')
            ->where('overdueItems.items.1.status_label', 'Perlu Perbaikan')
            ->where('overdueItems.items.1.assignment_code', $assignment->code)
            ->where('overdueItems.items.1.unit', 'SMP YPVDP')
            ->where('overdueItems.items.1.due_date', '2027-04-12')
            ->where('overdueItems.items.1.days_late', 8)
            ->where('overdueItems.items.1.url', route('permintaan-dokumen.ruang.show', [$overdue->documentRequest->request_batch_id, $overdue->documentRequest]))
            ->where('outdatedLinks.total', 0)
            ->has('activeRequests', DashboardSections::ActiveRequestLimit)
            ->where('activeRequests.0.id', $older->documentRequest->request_batch_id)
            ->where('activeRequests.0.progress.overdue', 1)
            ->where('activeRequests', fn ($requests): bool => ! collect($requests)->contains('id', $hidden->documentRequest->request_batch_id))
            ->has('latestFiles', 1)
            ->where('latestFiles.0.id', $visible->id)
            ->where('latestFiles.0.url', route('berkas.show', $visible))
            ->missing('escalations')
            ->missing('pendingApprovals')
            ->missing('followUps')
            ->missing('logStatus')
            ->missing('sharesReceived')
        );
    }

    public function test_auditor_with_confidential_access_sees_confidential_files_of_that_assignment(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($auditor, canAccessConfidential: true)->create();
        $this->file($assignment, 'Memo investigasi.pdf', isConfidential: true);

        $this->actingAsVerified($auditor)->get(route('dasbor'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('latestFiles.0.name', 'Memo investigasi.pdf')
            ->where('latestFiles.0.classification_label', 'Rahasia')
        );
    }

    /**
     * @return array<string, array{RoleSlug}>
     */
    public static function escalationRecipientRoles(): array
    {
        return [
            'dewan pengawas' => [RoleSlug::DewanPengawas],
            'kepala spi' => [RoleSlug::KepalaSpi],
        ];
    }

    #[DataProvider('escalationRecipientRoles')]
    public function test_dewan_pengawas_and_kepala_spi_see_open_escalations(RoleSlug $roleSlug): void
    {
        $overseer = $this->userWithRole($roleSlug);
        $assignment = Assignment::factory()->create();
        $heldAtSpi = $this->slot($assignment, '2027-04-05', RequestItemStatus::Diunggah, 'Rekap gaji');
        $heldAtUnit = $this->slot(Assignment::factory()->create(), '2027-04-05');
        $escalation = Escalation::factory()->create(['subject_id' => $heldAtSpi->id, 'charter_deadline' => '2027-04-19']);
        Escalation::factory()->create(['subject_id' => $heldAtUnit->id, 'escalated_at' => now()->subDay()]);
        Escalation::factory()->resolved()->create();

        $this->actingAsVerified($overseer)->get(route('dasbor'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('escalations.total', 2)
            ->where('escalations.items.1.id', $escalation->id)
            ->where('escalations.items.1.name', 'Rekap gaji')
            ->where('escalations.items.1.status_label', 'Diunggah')
            ->where('escalations.items.1.hold_label', 'tertahan di SPI')
            ->where('escalations.items.1.due_date', '2027-04-05')
            ->where('escalations.items.1.charter_deadline', '2027-04-19')
            ->where('escalations.items.1.url', route('permintaan-dokumen.ruang.show', [$heldAtSpi->documentRequest->request_batch_id, $heldAtSpi->documentRequest]))
            ->where('escalations.items.0.hold_label', 'tertahan di unit')
        );
    }

    public function test_dewan_pengawas_sees_pending_approvals_assignments_per_unit_log_status_and_all_latest_files(): void
    {
        $overseer = $this->userWithRole(RoleSlug::DewanPengawas);
        $smp = Assignment::factory()->create(['unit_id' => $this->unit('SMP')->id, 'code' => 'PGS-2027-010']);
        Assignment::factory()->create(['unit_id' => $this->unit('SD')->id, 'code' => 'PGS-2027-011']);
        $closed = Assignment::factory()->closed()->create(['unit_id' => $this->unit('SD')->id]);
        ApprovalRequest::factory()->count(2)->create();
        ApprovalRequest::factory()->create(['status' => ApprovalStatus::Disetujui]);
        Share::factory()->pending()->create();
        $confidential = $this->file($smp, 'Memo investigasi.pdf', isConfidential: true);
        app(AuditLogger::class)->record(AuditAction::LogVerified, null, ['is_valid' => true, 'checked_rows' => 12, 'broken_at_id' => null]);
        app(AuditLogger::class)->record(AuditAction::BackupFailed, null, ['problems' => ['restic backup gagal (kode 1): koneksi terputus']]);

        $this->actingAsVerified($overseer)->get(route('dasbor'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pendingApprovals.requests', 2)
            ->where('pendingApprovals.shares', 1)
            ->where('pendingApprovals.url', route('persetujuan.index'))
            ->where('assignmentsByUnit', fn ($units): bool => in_array('PGS-2027-010', array_column(collect($units)->firstWhere('unit', 'SMP YPVDP')['assignments'], 'code'), true)
                && in_array('PGS-2027-011', array_column(collect($units)->firstWhere('unit', 'SD YPVDP')['assignments'], 'code'), true)
                && ! in_array($closed->code, collect($units)->pluck('assignments')->flatten(1)->pluck('code')->all(), true))
            ->where('logStatus.lastVerification.is_valid', true)
            ->where('logStatus.lastVerification.checked_rows', 12)
            ->has('logStatus.dailyCopy.recipients')
            ->where('logStatus.backup.last.failed', true)
            ->where('logStatus.backup.last.problems', ['restic backup gagal (kode 1): koneksi terputus'])
            ->where('logStatus.backup.restoreTest', null)
            ->where('logStatus.url', route('log-audit.index'))
            ->where('latestFiles.0.id', $confidential->id)
            ->has('escalations')
            ->missing('assignmentsByUnit.0.assignments.0.title')
            ->missing('assignments')
            ->missing('followUps')
            ->missing('awaitingReview')
            ->missing('overdueItems')
            ->missing('sharesReceived')
        );
    }

    public function test_kepala_spi_with_the_dual_role_sees_all_active_assignments_and_follow_ups_near_or_past_their_deadline(): void
    {
        $headOfSpi = $this->internalAuditor();
        $assignment = Assignment::factory()->create(['code' => 'PGS-2027-020']);
        Assignment::factory()->create();
        Assignment::factory()->closed()->create();
        $this->slot($assignment, '2027-04-12');
        $this->slot($assignment, '2027-04-12', RequestItemStatus::Diunggah);
        $overdueFollowUp = FollowUp::factory()->for($assignment)->create(['due_on' => '2027-04-19']);
        // Selasa 20 April + 5 hari kerja = Selasa 27 April.
        $dueSoon = FollowUp::factory()->for($assignment)->create(['due_on' => '2027-04-27']);
        FollowUp::factory()->for($assignment)->create(['due_on' => '2027-04-28']);
        FollowUp::factory()->for($assignment)->create(['due_on' => '2027-04-01', 'completed_on' => '2027-04-02']);

        $this->actingAsRole($headOfSpi, RoleSlug::KepalaSpi)->get(route('dasbor'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('assignments', 2)
            ->where('assignments', fn ($assignments): bool => collect($assignments)->firstWhere('code', 'PGS-2027-020')['overdue_count'] === 1
                && collect($assignments)->firstWhere('code', 'PGS-2027-020')['awaiting_review_count'] === 1)
            ->has('followUps.overdue', 1)
            ->where('followUps.overdue.0.id', $overdueFollowUp->id)
            ->where('followUps.overdue.0.is_overdue', true)
            ->has('followUps.due_soon', 1)
            ->where('followUps.due_soon.0.id', $dueSoon->id)
            ->where('followUps.due_soon.0.url', route('penugasan.show', $assignment))
            ->has('escalations')
            ->has('latestFiles')
            ->missing('awaitingReview')
            ->missing('overdueItems')
            ->missing('pendingApprovals')
            ->missing('logStatus')
        );
    }

    public function test_super_admin_is_sent_to_the_panel(): void
    {
        $this->actingAsVerified($this->userWithRole(RoleSlug::SuperAdmin))->get(route('dasbor'))->assertRedirect('/panel');
    }

    public function test_super_admin_reaching_the_dashboard_through_inertia_gets_a_full_page_visit_to_the_panel(): void
    {
        $inertiaHeaders = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];

        $this->actingAsVerified($this->userWithRole(RoleSlug::SuperAdmin))
            ->get(route('dasbor'), $inertiaHeaders)
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/panel'));
    }

    public function test_escalation_notification_links_dewan_pengawas_to_h07(): void
    {
        $overseer = $this->userWithRole(RoleSlug::DewanPengawas);
        $item = $this->slot(Assignment::factory()->create(), '2027-04-05');
        $overseer->notify(new RequestItemsEscalated($item->documentRequest, collect([$item]), $item->documentRequest->due_date, CarbonImmutable::parse('2027-04-19')));

        $this->actingAsVerified($overseer)->get(route('dasbor'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('notifications.0.url', route('notifikasi.buka', $overseer->notifications()->sole()->id))
        );
    }

    /**
     * Kepala SPI dibuat ulang dengan id lebih besar dari Auditor SPI, seperti di basis data yang sudah ada sebelum
     * Langkah 2b, agar urutan id berbeda dari urutan baku RoleSlug.
     */
    public function test_assignment_notification_links_to_the_assignment_room_and_dual_roles_are_shown_in_standard_order(): void
    {
        Role::query()->where('slug', RoleSlug::KepalaSpi)->delete();
        Role::factory()->create(['slug' => RoleSlug::KepalaSpi, 'name' => 'Kepala SPI', 'requires_two_factor' => true]);
        $headOfSpi = User::factory()->withRole(RoleSlug::AuditorSpi)->withRole(RoleSlug::KepalaSpi)->withTwoFactor()->acceptedConfidentiality()->create();
        $assignment = Assignment::factory()->create();
        $headOfSpi->notify(new AssignmentStatusChanged($assignment, AuditAction::AssignmentReopened, $this->userWithRole(RoleSlug::DewanPengawas), 'Bukti baru.'));

        $this->actingAsRole($headOfSpi, RoleSlug::KepalaSpi)->get(route('dasbor'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.user.role', 'Kepala SPI')
            ->where('auth.user.roles', [
                ['slug' => 'kepala-spi', 'name' => 'Kepala SPI', 'is_active' => true],
                ['slug' => 'auditor-spi', 'name' => 'Auditor SPI', 'is_active' => false],
            ])
            ->where('notifications.0.url', route('notifikasi.buka', $headOfSpi->notifications()->sole()->id))
        );
        $this->actingAsRole($headOfSpi, RoleSlug::KepalaSpi)
            ->get(route('notifikasi.buka', $headOfSpi->notifications()->sole()->id))
            ->assertRedirect(route('penugasan.show', $assignment));
    }

    public function test_opening_a_notification_marks_it_read_and_goes_to_its_page(): void
    {
        $pic = User::factory()->picOf($this->unit('SMP'))->withTwoFactor()->acceptedConfidentiality()->create();
        $overseer = $this->userWithRole(RoleSlug::DewanPengawas);
        $documentRequest = $this->slot(Assignment::factory()->create(), '2027-04-30')->documentRequest;
        $pic->notify(new DocumentRequestReceived($documentRequest));
        $overseer->notify(new DocumentRequestReceived($documentRequest));

        $this->actingAsVerified($pic)
            ->get(route('notifikasi.buka', $pic->notifications()->sole()->id))
            ->assertRedirect(route('permintaan-dokumen.ruang.show', [$documentRequest->request_batch_id, $documentRequest]));
        $this->actingAsVerified($overseer)
            ->get(route('notifikasi.buka', $overseer->notifications()->sole()->id))
            ->assertRedirect(route('permintaan-dokumen.ruang.show', [$documentRequest->request_batch_id, $documentRequest]));

        $this->assertSame(0, $pic->unreadNotifications()->count());
        $this->assertSame(0, $overseer->unreadNotifications()->count());
    }

    public function test_opening_a_notification_whose_page_is_no_longer_accessible_goes_back_to_the_dashboard(): void
    {
        $pic = User::factory()->picOf($this->unit('SMP'))->withTwoFactor()->acceptedConfidentiality()->create();
        $documentRequest = $this->slot(Assignment::factory()->create(), '2027-04-30')->documentRequest;
        $pic->notify(new DocumentRequestReceived($documentRequest));
        $pic->forceFill(['unit_id' => $this->unit('SD')->id])->save();

        $this->actingAsVerified($pic)
            ->get(route('notifikasi.buka', $pic->notifications()->sole()->id))
            ->assertRedirect(route('dasbor'));

        $this->assertNotNull($pic->notifications()->sole()->read_at);
    }

    public function test_notification_of_another_user_cannot_be_opened(): void
    {
        $owner = $this->userWithRole(RoleSlug::AuditorSpi);
        $owner->notify(new DocumentRequestReceived($this->slot(Assignment::factory()->create(), '2027-04-30')->documentRequest));

        $this->actingAsVerified($this->userWithRole(RoleSlug::AuditorSpi))
            ->get(route('notifikasi.buka', $owner->notifications()->sole()->id))
            ->assertNotFound();

        $this->assertNull($owner->notifications()->sole()->read_at);
    }

    public function test_user_marks_own_notifications_read_one_or_all(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $documentRequest = $this->slot(Assignment::factory()->create(), '2027-04-30')->documentRequest;
        $auditor->notify(new DocumentRequestReceived($documentRequest));
        $auditor->notify(new DocumentRequestReceived($documentRequest));
        [$first, $second] = $auditor->notifications()->get()->all();

        $this->actingAsVerified($auditor)->post(route('notifikasi.dibaca', $first->id))->assertRedirect(route('dasbor'));
        $this->assertNotNull($first->fresh()->read_at);
        $this->assertNull($second->fresh()->read_at);

        $this->actingAsVerified($auditor)->post(route('notifikasi.dibaca-semua'))->assertRedirect(route('dasbor'));
        $this->assertSame(0, $auditor->unreadNotifications()->count());
    }

    public function test_notification_of_another_user_cannot_be_marked_read(): void
    {
        $owner = $this->userWithRole(RoleSlug::AuditorSpi);
        $owner->notify(new DocumentRequestReceived($this->slot(Assignment::factory()->create(), '2027-04-30')->documentRequest));
        $notification = $owner->notifications()->sole();

        $this->actingAsVerified($this->userWithRole(RoleSlug::AuditorSpi))
            ->post(route('notifikasi.dibaca', $notification->id))
            ->assertNotFound();
        $this->actingAsVerified($this->userWithRole(RoleSlug::AuditorSpi))->post(route('notifikasi.dibaca-semua'));

        $this->assertNull($notification->fresh()->read_at);
    }
}
