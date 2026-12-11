<?php

namespace Tests\Feature\Http\Controllers;

use App\Actions\VerifyAuditChain;
use App\Enums\AuditAction;
use App\Enums\HolidayType;
use App\Enums\RoleSlug;
use App\Jobs\VerifyAuditChainInBackground;
use App\Models\ApprovalRequest;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\File;
use App\Models\Folder;
use App\Models\Holiday;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\SensitiveActionAlert;
use App\Services\AuditChainVerifier;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * H-11 Log Audit (US-24, US-26).
 */
class AuditLogControllerTest extends TestCase
{
    use AssertsAuditLog;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private Assignment $ownAssignment;

    private Assignment $otherAssignment;

    private User $auditor;

    /**
     * Log rows: one file in the auditor's assignment, one folder elsewhere, one login, and one 2FA reset request.
     *
     * @return array<string, AuditLog>
     */
    private function seedLogs(): array
    {
        $this->auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->ownAssignment = Assignment::factory()->withAuditor($this->auditor)->create();
        $this->otherAssignment = Assignment::factory()->create();
        $logger = app(AuditLogger::class);
        $file = File::factory()->for(Folder::factory()->for($this->ownAssignment))->withVersion()->create(['original_name' => '=HYPERLINK("x").pdf']);
        $approvalRequest = ApprovalRequest::factory()->create();
        $templates = Folder::query()->whereNull('assignment_id')->where('name', 'Templat')->sole();
        $generalSubfolder = Folder::factory()->childOf($templates)->create(['assignment_id' => null]);
        $generalFile = File::factory()->for($templates)->withVersion()->create();
        $purgedGeneralFile = File::factory()->for($templates)->withVersion()->create();
        $purgedLog = $logger->record(AuditAction::FilePurged, $purgedGeneralFile, ['name' => 'Lama.docx', 'folder_id' => $templates->id, 'version_count' => 1]);
        DB::table('files')->where('id', $purgedGeneralFile->id)->update(['current_version_id' => null]);
        DB::table('file_versions')->where('file_id', $purgedGeneralFile->id)->delete();
        DB::table('files')->where('id', $purgedGeneralFile->id)->delete();

        return [
            'file' => $logger->record(AuditAction::FileUploaded, $file, ['name' => $file->original_name]),
            'folder' => $logger->record(AuditAction::FolderCreated, Folder::factory()->for($this->otherAssignment)->create()),
            'login' => $logger->record(AuditAction::UserLoggedIn, $this->auditor, user: $this->auditor),
            'request' => $logger->record(AuditAction::ApprovalRequested, $approvalRequest, ['type' => 'reset_2fa']),
            'generalFolder' => $logger->record(AuditAction::FolderCreated, $generalSubfolder),
            'generalFile' => $logger->record(AuditAction::FileUploaded, $generalFile, ['name' => $generalFile->original_name]),
            'purgedGeneralFile' => $purgedLog,
            'backup' => $logger->record(AuditAction::BackupCompleted, null, ['snapshot_id' => 'a1b2c3d4']),
        ];
    }

    /**
     * @return list<int>
     */
    private function visibleIds(User $user): array
    {
        return collect($this->actingAsVerified($user)->get(route('log-audit.index'))->viewData('page')['props']['logs']['data'])->pluck('id')->all();
    }

    public function test_assignment_id_is_derived_from_the_subject_and_not_hashed(): void
    {
        $logs = $this->seedLogs();

        $this->assertSame($this->ownAssignment->id, $logs['file']->assignment_id);
        $this->assertSame($this->otherAssignment->id, $logs['folder']->assignment_id);
        $this->assertNull($logs['login']->assignment_id);

        DB::table('audit_logs')->where('id', $logs['file']->id)->update(['assignment_id' => null]);
        $this->assertTrue(app(AuditChainVerifier::class)->verify()['is_valid']);
    }

    /**
     * Kepala SPI melihat log semua penugasan dan folder umum; Auditor SPI tidak melihat folder umum.
     */
    public function test_each_role_sees_only_its_share_of_the_log(): void
    {
        $logs = $this->seedLogs();
        $genesisId = AuditLog::query()->where('action', AuditAction::LogGenesis)->value('id');

        $this->assertEqualsCanonicalizing([$genesisId, ...array_map(fn (AuditLog $log): int => $log->id, array_values($logs))], $this->visibleIds($this->userWithRole(RoleSlug::DewanPengawas)));
        $this->assertEqualsCanonicalizing(
            [$logs['file']->id, $logs['folder']->id, $logs['generalFolder']->id, $logs['generalFile']->id, $logs['purgedGeneralFile']->id],
            $this->visibleIds($this->userWithRole(RoleSlug::KepalaSpi)),
        );
        $this->assertEqualsCanonicalizing([$logs['file']->id], $this->visibleIds($this->auditor));
        $this->assertEqualsCanonicalizing([$genesisId, $logs['login']->id, $logs['request']->id, $logs['backup']->id], $this->visibleIds($this->userWithRole(RoleSlug::SuperAdmin)));
        $this->actingAsVerified($this->userWithRole(RoleSlug::PengurusYayasan))->get(route('log-audit.index'))->assertForbidden();
    }

    public function test_filters_by_user_action_object_and_business_date(): void
    {
        $logs = $this->seedLogs();
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);

        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index', ['user_id' => $this->auditor->id]))
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.id', $logs['login']->id));
        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index', ['action' => 'persetujuan.diajukan']))
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.id', $logs['request']->id));
        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index', ['subject_type' => 'berkas']))
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 3)->where('logs.data.1.subject.id', $logs['file']->subject_id));

        $tomorrow = now(config('app.business_timezone'))->addDay()->toDateString();
        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index', ['from' => $tomorrow]))
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 0));
        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index', ['from' => '2026-12-05', 'to' => '2026-12-01']))
            ->assertSessionHasErrors(['to' => 'Tanggal akhir tidak boleh sebelum tanggal awal.']);
    }

    public function test_rows_show_indonesian_labels_readable_subject_names_and_raw_details(): void
    {
        $logs = $this->seedLogs();
        $rows = collect($this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))->get(route('log-audit.index'))->viewData('page')['props']['logs']['data'])->keyBy('id');

        $this->assertSame('Masuk', $rows[$logs['login']->id]['action_label']);
        $this->assertSame(['type' => 'Pengguna', 'id' => $this->auditor->id, 'name' => $this->auditor->name], $rows[$logs['login']->id]['subject']);
        $this->assertSame('=HYPERLINK("x").pdf', $rows[$logs['file']->id]['subject']['name']);
        $this->assertSame(['name' => '=HYPERLINK("x").pdf'], $rows[$logs['file']->id]['properties']);
        $this->assertSame('Reset 2FA', $rows[$logs['request']->id]['subject']['name']);
        $this->assertNull($rows[$logs['purgedGeneralFile']->id]['subject']['name']);
    }

    public function test_settings_rows_name_deleted_holidays_and_units_and_details_name_their_objects(): void
    {
        $logger = app(AuditLogger::class);
        $holiday = Holiday::factory()->create(['date' => '2027-08-19', 'description' => 'Tutup tahun', 'type' => HolidayType::CutiBersama]);
        $deletedHoliday = $logger->record(AuditAction::HolidayDeleted, $holiday, ['holiday' => $holiday->label()]);
        $holiday->delete();
        $unit = Unit::factory()->create(['code' => 'UJI', 'name' => 'Unit Uji']);
        $deletedUnit = $logger->record(AuditAction::UnitDeleted, $unit, ['code' => 'UJI', 'name' => 'Unit Uji']);
        $unit->delete();
        $liveHoliday = Holiday::factory()->create(['date' => '2027-08-18', 'description' => 'Libur uji', 'type' => HolidayType::LiburNasional]);
        $createdHoliday = $logger->record(AuditAction::HolidayCreated, $liveHoliday, ['holiday' => $liveHoliday->label()]);
        $assignment = Assignment::factory()->create();
        $setting = $logger->record(AuditAction::SettingChanged, null, ['setting' => 'kerahasiaan', 'from' => 'a', 'to' => 'b']);
        $decision = $logger->record(AuditAction::ApprovalApproved, ApprovalRequest::factory()->create(), [
            'type' => 'buka_kunci_penugasan',
            'subject' => "penugasan:{$assignment->id}",
            'by_substitute' => false,
        ]);
        $goneSubject = $logger->record(AuditAction::ApprovalRequested, ApprovalRequest::factory()->create(), ['type' => 'reset_2fa', 'subject' => 'pengguna:999999']);

        $rows = collect($this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))->get(route('log-audit.index'))->viewData('page')['props']['logs']['data'])->keyBy('id');

        $this->assertSame(['type' => 'Hari libur', 'id' => $holiday->id, 'name' => '19-08-2027 (Tutup tahun, Cuti bersama)'], $rows[$deletedHoliday->id]['subject']);
        $this->assertSame('18-08-2027 (Libur uji, Libur nasional)', $rows[$createdHoliday->id]['subject']['name']);
        $this->assertSame(['type' => 'Unit', 'id' => $unit->id, 'name' => 'Unit Uji'], $rows[$deletedUnit->id]['subject']);
        $this->assertSame(['setting' => 'Teks pernyataan kerahasiaan'], $rows[$setting->id]['property_values']);
        $this->assertSame(['type' => 'Buka kunci penugasan', 'subject' => "Penugasan {$assignment->code}"], $rows[$decision->id]['property_values']);
        $this->assertSame("penugasan:{$assignment->id}", $rows[$decision->id]['properties']['subject']);
        $this->assertSame('Pengguna #999999 (tidak ada lagi)', $rows[$goneSubject->id]['property_values']['subject']);
    }

    public function test_every_action_in_the_filter_has_an_indonesian_label_and_group(): void
    {
        $this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))->get(route('log-audit.index'))
            ->assertInertia(fn (Assert $page) => $page->where('options.actions', fn ($actions): bool => collect($actions)
                ->every(fn (array $action): bool => ! str_contains($action['label'], '.') && filled($action['group']))));
    }

    public function test_export_is_a_semicolon_csv_with_bom_limited_to_the_visible_rows_and_is_logged(): void
    {
        $logs = $this->seedLogs();

        $response = $this->actingAsVerified($this->auditor)->get(route('log-audit.ekspor'));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFID;\"Waktu (WITA)\";Pengguna;Surel;Aksi;Objek;", $content);
        $lines = array_values(array_filter(explode("\n", $content)));
        $this->assertCount(2, $lines);
        $this->assertStringContainsString(";berkas.diunggah;Berkas;{$logs['file']->subject_id};{$this->ownAssignment->id};", $lines[1]);
        $this->assertStringContainsString('"{""name"":""=HYPERLINK(\""x\"").pdf""}"', $lines[1]);
        $this->assertStringContainsString($logs['file']->hash, $lines[1]);
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::LogExported)->where('user_id', $this->auditor->id)->count());
    }

    public function test_formula_like_cells_are_escaped(): void
    {
        $user = $this->userWithRole(RoleSlug::DewanPengawas);
        app(AuditLogger::class)->record(AuditAction::LogVerified, null, ['note' => 'x'], User::factory()->create(['name' => '=cmd|calc']));

        $content = $this->actingAsVerified($user)->get(route('log-audit.ekspor'))->streamedContent();

        $this->assertStringContainsString(";'=cmd|calc;", $content);
    }

    public function test_dewan_pengawas_starts_verification_in_the_queue_and_sees_the_result_when_done(): void
    {
        Queue::fake();
        $this->seedLogs();
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);

        $this->actingAsVerified($dewanPengawas)->post(route('log-audit.verifikasi'))->assertRedirect(route('log-audit.index'));
        $this->actingAsVerified($dewanPengawas)->post(route('log-audit.verifikasi'));

        Queue::assertPushed(VerifyAuditChainInBackground::class, 1);
        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index'))->assertInertia(fn (Assert $page) => $page
            ->where('verificationRunning.user', $dewanPengawas->name)
            ->where('lastVerification', null));

        Queue::pushedJobs()[VerifyAuditChainInBackground::class][0]['job']->handle(app(VerifyAuditChain::class));

        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index'))->assertInertia(fn (Assert $page) => $page
            ->where('verificationRunning', null)
            ->where('lastVerification.is_valid', true)
            ->where('lastVerification.user', $dewanPengawas->name));
    }

    public function test_queued_verification_of_a_broken_chain_is_logged_and_alerted(): void
    {
        Notification::fake();
        $logs = $this->seedLogs();
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);
        DB::table('audit_logs')->where('id', $logs['file']->id)->update(['ip_address' => '6.6.6.6']);

        (new VerifyAuditChainInBackground($dewanPengawas->id))->handle(app(VerifyAuditChain::class));

        $check = AuditLog::query()->where('action', AuditAction::LogVerified)->sole();
        $this->assertFalse($check->properties['is_valid']);
        $this->assertSame($dewanPengawas->id, $check->user_id);
        Notification::assertSentTo($dewanPengawas, SensitiveActionAlert::class);
    }

    public function test_only_dewan_pengawas_starts_verification(): void
    {
        Queue::fake();

        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi))->post(route('log-audit.verifikasi'))->assertForbidden();

        Queue::assertNothingPushed();
    }
}
