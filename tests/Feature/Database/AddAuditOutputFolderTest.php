<?php

namespace Tests\Feature\Database;

use App\Actions\ReopenAssignment;
use App\Enums\AuditAction;
use App\Enums\Classification;
use App\Enums\FolderPurpose;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Folder;
use App\Models\FolderTemplate;
use App\Models\Share;
use App\Models\User;
use App\Services\AuditChainVerifier;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithFiles;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Penambahan folder 06 Daftar Keluaran Audit (US-49, PRD r3 Bagian 6).
 */
class AddAuditOutputFolderTest extends TestCase
{
    use InteractsWithFiles;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private const array OldNames = ['01 Perencanaan', '02 Permintaan Dokumen', '03 Kertas Kerja', '04 Bukti Unit', '05 Temuan dan Tanggapan', '06 Laporan', '07 Tindak Lanjut'];

    private const array NewNames = ['01 Perencanaan', '02 Permintaan Dokumen', '03 Kertas Kerja', '04 Bukti Unit', '05 Temuan dan Tanggapan', '06 Daftar Keluaran Audit', '07 Laporan', '08 Tindak Lanjut'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeFileDisk();
        // Templat seperti sebelum Tahap 8d.
        FolderTemplate::query()->where('purpose', FolderPurpose::KeluaranAudit)->delete();
        FolderTemplate::query()->where('name', '07 Laporan')->update(['name' => '06 Laporan', 'sort_order' => 6, 'purpose' => null]);
        FolderTemplate::query()->where('name', '08 Tindak Lanjut')->update(['name' => '07 Tindak Lanjut', 'sort_order' => 7]);
        FolderTemplate::query()->where('name', '05 Temuan dan Tanggapan')->update(['description' => null]);
        FolderTemplate::query()->where('name', '04 Bukti Unit')->update(['description' => 'Dokumen yang sudah diterima']);
        FolderTemplate::query()->where('name', '02 Permintaan Dokumen')->update(['description' => 'Diubah sendiri']);
    }

    private function runMigration(): void
    {
        (require database_path('migrations/2026_12_24_080001_add_audit_output_folder.php'))->up();
    }

    private function assignmentWithOldFolders(bool $isClosed = false): Assignment
    {
        $assignment = Assignment::factory()->when($isClosed, fn ($factory) => $factory->closed())->create();

        foreach (FolderTemplate::query()->orderBy('sort_order')->get() as $template) {
            Folder::factory()->for($assignment)->create(['folder_template_id' => $template->id, 'name' => $template->name, 'is_locked' => $isClosed]);
        }

        return $assignment;
    }

    /**
     * @return list<string>
     */
    private function folderNames(Assignment $assignment): array
    {
        return $assignment->folders()->whereNull('parent_id')->orderBy('name')->pluck('name')->all();
    }

    public function test_active_assignments_and_templates_get_folder_06_without_losing_anything(): void
    {
        $assignment = $this->assignmentWithOldFolders();
        $report = $assignment->folders()->where('name', '06 Laporan')->sole();
        $report->forceFill(['classification' => Classification::Rahasia])->save();
        $file = $this->storedFile($report, User::factory()->create(), encrypted: true);
        $subfolder = Folder::factory()->childOf($report)->create(['name' => '06 Laporan']);
        $share = Share::factory()->of($report)->create();
        app(AuditLogger::class)->record(AuditAction::AssignmentCreated, $assignment, ['code' => $assignment->code]);
        $logsBefore = DB::table('audit_logs')->orderBy('id')->get()->toArray();

        $this->runMigration();

        $this->assertSame(self::NewNames, $this->folderNames($assignment));
        $this->assertSame(self::NewNames, FolderTemplate::query()->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(range(1, 8), FolderTemplate::query()->orderBy('sort_order')->pluck('sort_order')->all());
        $this->assertSame('07 Laporan', $report->fresh()->name);
        $this->assertSame(Classification::Rahasia, $report->fresh()->classification);
        $this->assertSame($report->id, $file->fresh()->folder_id);
        $this->assertSame($report->id, $share->fresh()->shareable_id);
        // Subfolder buatan auditor tidak ikut berganti nama walau namanya kebetulan sama.
        $this->assertSame('06 Laporan', $subfolder->fresh()->name);
        $this->assertSame($report->id, $assignment->standardFolder(FolderPurpose::Laporan)->id);
        $this->assertFalse($assignment->standardFolder(FolderPurpose::KeluaranAudit)->is_locked);
        $this->assertSame(
            ['Diubah sendiri', 'Tautan ke dokumen unit yang sudah Diterima', 'Temuan audit dan tanggapan unit'],
            FolderTemplate::query()->whereIn('sort_order', [2, 4, 5])->orderBy('sort_order')->pluck('description')->all(),
        );

        $this->assertEquals($logsBefore, DB::table('audit_logs')->orderBy('id')->limit(count($logsBefore))->get()->toArray());
        $this->assertSame(['added_folders' => 1, 'renamed_folders' => 2], AuditLog::query()->where('action', AuditAction::StandardFoldersRearranged)->sole()->properties);
        $this->assertTrue(app(AuditChainVerifier::class)->verify()['is_valid']);
    }

    public function test_folders_the_team_renamed_keep_their_name(): void
    {
        $assignment = $this->assignmentWithOldFolders();
        $assignment->folders()->where('name', '06 Laporan')->update(['name' => '06 LHA Final']);

        $this->runMigration();

        $this->assertSame(['06 Daftar Keluaran Audit', '06 LHA Final', '08 Tindak Lanjut'], array_slice($this->folderNames($assignment), 5));
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $assignment = $this->assignmentWithOldFolders();
        $this->runMigration();
        $logCount = AuditLog::query()->count();

        $this->runMigration();

        $this->assertSame(self::NewNames, $this->folderNames($assignment));
        $this->assertSame(8, FolderTemplate::query()->count());
        $this->assertSame($logCount, AuditLog::query()->count());
    }

    public function test_closed_assignments_keep_seven_folders_and_still_work_after_reopening(): void
    {
        $assignment = $this->assignmentWithOldFolders(isClosed: true);
        $head = $this->userWithRole(RoleSlug::KepalaSpi);

        $this->runMigration();

        $this->assertSame(self::OldNames, $this->folderNames($assignment));
        app(ReopenAssignment::class)->handle($assignment, $this->userWithRole(RoleSlug::DewanPengawas), 'Ada bukti baru.');
        $report = $assignment->standardFolder(FolderPurpose::Laporan);
        $this->assertSame('06 Laporan', $report->name);

        foreach ([[], ['folder' => $report->id], ['tab' => 'permintaan'], ['tab' => 'tim'], ['tab' => 'tindak-lanjut']] as $query) {
            $this->actingAsVerified($head)->get(route('penugasan.show', ['assignment' => $assignment, ...$query]))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->has('folders', 7));
        }
        $this->post(route('folder.berkas.store', $report), ['files' => [$this->pdfUpload('LHA.pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(1, $report->files()->count());
    }

    public function test_a_new_database_is_left_to_the_seeder(): void
    {
        FolderTemplate::query()->delete();

        $this->runMigration();

        $this->assertDatabaseCount('folder_templates', 0);
        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::StandardFoldersRearranged)->count());
    }
}
