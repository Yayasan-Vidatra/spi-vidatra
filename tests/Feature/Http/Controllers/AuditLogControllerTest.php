<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\ApprovalRequest;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Services\AuditChainVerifier;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        return [
            'file' => $logger->record(AuditAction::FileUploaded, $file, ['name' => $file->original_name]),
            'folder' => $logger->record(AuditAction::FolderCreated, Folder::factory()->for($this->otherAssignment)->create()),
            'login' => $logger->record(AuditAction::UserLoggedIn, $this->auditor, user: $this->auditor),
            'request' => $logger->record(AuditAction::ApprovalRequested, $approvalRequest, ['type' => 'reset_2fa']),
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

    public function test_each_role_sees_only_its_share_of_the_log(): void
    {
        $logs = $this->seedLogs();
        $genesisId = AuditLog::query()->where('action', AuditAction::LogGenesis)->value('id');

        $this->assertEqualsCanonicalizing([$genesisId, ...array_map(fn (AuditLog $log): int => $log->id, array_values($logs))], $this->visibleIds($this->userWithRole(RoleSlug::DewanPengawas)));
        $this->assertEqualsCanonicalizing([$logs['file']->id, $logs['folder']->id], $this->visibleIds($this->userWithRole(RoleSlug::KepalaSpi)));
        $this->assertEqualsCanonicalizing([$logs['file']->id], $this->visibleIds($this->auditor));
        $this->assertEqualsCanonicalizing([$genesisId, $logs['login']->id, $logs['request']->id], $this->visibleIds($this->userWithRole(RoleSlug::SuperAdmin)));
        $this->actingAsVerified($this->userWithRole(RoleSlug::PengurusYayasan))->get(route('log-audit.index'))->assertForbidden();
    }

    public function test_filters_by_user_action_object_and_business_date(): void
    {
        $logs = $this->seedLogs();
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);

        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index', ['user_id' => $this->auditor->id]))
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.id', $logs['login']->id));
        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index', ['action' => 'folder.dibuat']))
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.id', $logs['folder']->id));
        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index', ['subject_type' => 'berkas']))
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.subject', "Berkas #{$logs['file']->subject_id}"));

        $tomorrow = now(config('app.business_timezone'))->addDay()->toDateString();
        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index', ['from' => $tomorrow]))
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 0));
        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index', ['from' => '2026-12-05', 'to' => '2026-12-01']))
            ->assertSessionHasErrors(['to' => 'Tanggal akhir tidak boleh sebelum tanggal awal.']);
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

    public function test_dewan_pengawas_verifies_the_chain_from_the_page(): void
    {
        $this->seedLogs();
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);

        $this->actingAsVerified($dewanPengawas)->post(route('log-audit.verifikasi'))->assertRedirect(route('log-audit.index'));

        $this->actingAsVerified($dewanPengawas)->get(route('log-audit.index'))->assertInertia(fn (Assert $page) => $page
            ->where('lastVerification.is_valid', true)
            ->where('lastVerification.user', $dewanPengawas->name)
            ->where('can.oversee', true));
        $this->actingAsVerified($this->userWithRole(RoleSlug::KepalaSpi))->post(route('log-audit.verifikasi'))->assertForbidden();
    }
}
