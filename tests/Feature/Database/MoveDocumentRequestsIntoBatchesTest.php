<?php

namespace Tests\Feature\Database;

use App\Enums\AuditAction;
use App\Enums\Classification;
use App\Enums\FolderPurpose;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\Folder;
use App\Models\RequestBatch;
use App\Models\RequestItem;
use App\Models\Share;
use App\Models\User;
use App\Services\AuditChainVerifier;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\BuildsRequestBatches;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Migrasi permintaan lama (PRD r3 Bagian 6): satu induk per permintaan, isinya masuk bidang kepala unit, tanpa data yang
 * hilang dan tanpa menyentuh log lama.
 */
class MoveDocumentRequestsIntoBatchesTest extends TestCase
{
    use BuildsRequestBatches;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeFileDisk();
    }

    private function runMigration(): void
    {
        (require database_path('migrations/2026_12_23_080002_move_document_requests_into_batches.php'))->up();
    }

    /**
     * Permintaan berbentuk lama: tanpa induk dan bidang, dengan folder di bawah folder 02 penugasannya.
     *
     * @return array{DocumentRequest, RequestItem, File}
     */
    private function oldRequest(Assignment $assignment, Folder $requestsFolder, int $number, RequestItemStatus $status = RequestItemStatus::Diterima): array
    {
        $creator = User::factory()->withRole(RoleSlug::AuditorSpi)->create();
        $folder = Folder::factory()->for($assignment)->create([
            'parent_id' => $requestsFolder->id,
            'name' => sprintf('Permintaan %02d - SMP', $number),
        ]);
        $id = DB::table('document_requests')->insertGetId([
            'assignment_id' => $assignment->id,
            'unit_id' => $this->unit('SMP')->id,
            'folder_id' => $folder->id,
            'sequence_number' => $number,
            'due_date' => '2026-11-20',
            'status' => 'terbuka',
            'created_by' => $creator->id,
            'created_at' => '2026-11-01 01:00:00',
            'updated_at' => '2026-11-02 01:00:00',
        ]);
        $file = $this->storedFile($folder, User::factory()->picOf($this->unit('SMP'))->create(), encrypted: $requestsFolder->classification === Classification::Rahasia);
        $itemId = DB::table('request_items')->insertGetId([
            'document_request_id' => $id,
            'sort_order' => 1,
            'name' => 'Laporan kas',
            'accepted_extensions' => '["pdf"]',
            'status' => $status->value,
            'file_id' => $file->id,
            'reviewer_note' => 'Catatan lama',
            'accepted_version_id' => $file->current_version_id,
            'evidence_file_id' => $status === RequestItemStatus::Diterima ? File::factory()->create()->id : null,
        ]);

        return [DocumentRequest::query()->findOrFail($id), RequestItem::query()->findOrFail($itemId), $file];
    }

    private function requestsFolder(Assignment $assignment, Classification $classification = Classification::Internal): Folder
    {
        return Folder::factory()->for($assignment)->forPurpose(FolderPurpose::PermintaanDokumen)->create(['classification' => $classification]);
    }

    public function test_moves_requests_of_active_closed_and_rahasia_assignments_without_losing_anything(): void
    {
        $active = Assignment::factory()->create(['code' => '2026-01-SMP-KAS']);
        $closed = Assignment::factory()->closed()->create();
        $confidential = Assignment::factory()->create();
        $activeFolder = $this->requestsFolder($active);
        [$first, $item, $file] = $this->oldRequest($active, $activeFolder, 1);
        [$second] = $this->oldRequest($active, $activeFolder, 2, RequestItemStatus::Diunggah);
        [$closedRequest] = $this->oldRequest($closed, $this->requestsFolder($closed), 1);
        [$confidentialRequest, , $confidentialFile] = $this->oldRequest($confidential, $this->requestsFolder($confidential, Classification::Rahasia), 1);
        $trashed = $this->storedFile($first->folder, User::factory()->create());
        $trashed->delete();
        $subfolder = Folder::factory()->for($active)->create(['parent_id' => $first->folder_id, 'name' => 'Lampiran']);
        app(AuditLogger::class)->record(AuditAction::AssignmentCreated, $active, ['code' => $active->code]);
        $tables = ['document_requests', 'request_items', 'files', 'file_versions'];
        $countsBefore = array_map(fn (string $table): int => DB::table($table)->count(), $tables);
        $itemBefore = (array) DB::table('request_items')->find($item->id);
        $logsBefore = DB::table('audit_logs')->orderBy('id')->get()->toArray();

        $this->runMigration();

        $this->assertSame($countsBefore, array_map(fn (string $table): int => DB::table($table)->count(), $tables));
        $first->refresh();
        $head = $this->division('SMP', 'Kepala Sekolah');
        $this->assertSame(4, DB::table('request_batches')->count());
        $this->assertSame('Permintaan 01 · 2026-01-SMP-KAS', $first->batch->name);
        $this->assertSame([$active->id, '2026-11-20', 'terbuka', $first->created_by, '2026-11-01 01:00:00'], [
            $first->batch->assignment_id, $first->batch->due_date->toDateString(), $first->batch->status->value, $first->batch->created_by, $first->batch->created_at->toDateTimeString(),
        ]);
        $this->assertSame([1, $active->id], [$first->sequence_number, $first->assignment_id]);
        $this->assertSame(2, $second->fresh()->sequence_number);
        $this->assertTrue($closedRequest->fresh()->batch->isReadOnly());

        // Satu aturan folder: akar tanpa induk dan penugasan, isinya di folder bidang kepala unit.
        $divisionFolder = $first->divisionFolder($head->id);
        $this->assertSame([null, null, $first->id, 'Permintaan 01 - SMP'], [$first->folder->assignment_id, $first->folder->parent_id, $first->folder->document_request_id, $first->folder->name]);
        $this->assertSame('Kepala Sekolah', $divisionFolder->name);
        $this->assertSame($divisionFolder->id, $file->fresh()->folder_id);
        $this->assertSame($divisionFolder->id, File::withTrashed()->findOrFail($trashed->id)->folder_id);
        $this->assertSame([$divisionFolder->id, null, $head->id], [$subfolder->fresh()->parent_id, $subfolder->fresh()->assignment_id, $subfolder->fresh()->unit_division_id]);
        $this->assertSame(0, Folder::query()->general()->whereIn('id', $first->folders()->pluck('id'))->count());

        // Dokumennya tidak berubah, hanya bertambah bidang dan versi salinannya.
        $this->assertEquals(
            [...$itemBefore, 'unit_division_id' => $head->id, 'evidence_version_id' => $item->accepted_version_id],
            (array) DB::table('request_items')->find($item->id),
        );
        $this->assertNull(RequestItem::query()->where('document_request_id', $second->id)->value('evidence_version_id'));

        // Label efektif folder 02 tersalin, sehingga isinya tetap Rahasia dan tetap terenkripsi.
        $this->assertSame([Classification::Rahasia], $confidentialRequest->fresh()->folders->pluck('classification')->unique()->all());
        $this->assertTrue($confidentialFile->fresh()->requiresEncryption());
        $this->assertTrue($confidentialFile->fresh()->currentVersion->is_encrypted);
        $this->assertFalse($file->fresh()->requiresEncryption());

        // Log lama utuh, satu baris baru, dan rantainya tetap valid.
        $this->assertEquals($logsBefore, DB::table('audit_logs')->orderBy('id')->limit(count($logsBefore))->get()->toArray());
        $log = AuditLog::query()->where('action', AuditAction::DocumentRequestsMigrated)->sole();
        $this->assertSame(4, $log->properties['document_requests']);
        $this->assertSame([], $log->properties['shares_no_longer_covering_requests']);
        $this->assertTrue(app(AuditChainVerifier::class)->verify()['is_valid']);
    }

    public function test_unit_and_team_keep_their_access_and_the_log_still_filters_by_assignment(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($auditor)->create();
        [$documentRequest, $item, $file] = $this->oldRequest($assignment, $this->requestsFolder($assignment), 1);
        // Baris log lama: penugasannya tersimpan di kolomnya sendiri saat dicatat.
        $documentRequest->setRelation('batch', (new RequestBatch)->forceFill(['assignment_id' => $assignment->id]));
        app(AuditLogger::class)->record(AuditAction::RequestItemUploaded, $item->setRelation('documentRequest', $documentRequest), ['name' => $item->name]);

        $this->runMigration();

        $this->assertTrue($this->picOf('SMP')->can('view', $file->fresh()));
        $this->assertTrue($this->picOf('SMP', 'Kepala Sekolah')->can('view', $documentRequest->fresh()));
        $this->assertFalse($this->picOf('SMP', 'Bendahara')->can('view', $documentRequest->fresh()));
        $this->assertTrue($auditor->can('conduct', $documentRequest->fresh()));
        $this->assertFalse($this->userWithRole(RoleSlug::AuditorSpi)->can('view', $file->fresh()));
        $this->assertTrue(AuditLog::query()->where('assignment_id', $assignment->id)->where('subject_type', $item->getMorphClass())->where('subject_id', $item->id)->exists());
    }

    public function test_direct_shares_keep_working_and_shares_of_folder_02_are_reported(): void
    {
        $assignment = Assignment::factory()->create();
        $requestsFolder = $this->requestsFolder($assignment);
        [$documentRequest, , $file] = $this->oldRequest($assignment, $requestsFolder, 1);
        [$folderReader, $fileReader, $parentReader] = User::factory()->withRole(RoleSlug::AuditorSpi)->count(3)->create();
        Share::factory()->of($documentRequest->folder)->toUser($folderReader)->create();
        Share::factory()->of($file)->toUser($fileReader)->create();
        $parentShare = Share::factory()->of($requestsFolder)->toUser($parentReader)->create();
        $this->assertTrue($parentReader->can('view', $file->fresh()));

        $this->runMigration();

        $this->assertTrue($folderReader->can('view', $file->fresh()));
        $this->assertTrue($fileReader->can('view', $file->fresh()));
        $this->assertFalse($parentReader->can('view', $file->fresh()));
        $this->assertTrue($parentReader->can('view', $requestsFolder->fresh()));
        $this->assertSame([$parentShare->id], AuditLog::query()->where('action', AuditAction::DocumentRequestsMigrated)->sole()->properties['shares_no_longer_covering_requests']);
    }

    public function test_a_unit_without_a_head_division_stops_the_migration_and_changes_nothing(): void
    {
        $assignment = Assignment::factory()->create();
        [$documentRequest] = $this->oldRequest($assignment, $this->requestsFolder($assignment), 1);
        DB::table('unit_divisions')->where('unit_id', $documentRequest->unit_id)->update(['is_head' => false]);

        try {
            $this->runMigration();
            $this->fail('Migrasi seharusnya berhenti.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('belum punya bidang kepala unit', $exception->getMessage());
        }

        $this->assertDatabaseEmpty('request_batches');
        $this->assertSame($assignment->id, $documentRequest->folder->fresh()->assignment_id);
    }

    public function test_does_nothing_without_old_requests(): void
    {
        $this->runMigration();

        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::DocumentRequestsMigrated)->count());
    }
}
