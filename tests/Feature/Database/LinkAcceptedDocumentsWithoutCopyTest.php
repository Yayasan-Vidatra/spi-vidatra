<?php

namespace Tests\Feature\Database;

use App\Enums\AuditAction;
use App\Enums\FolderPurpose;
use App\Enums\RequestItemStatus;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\FileLink;
use App\Models\Folder;
use App\Models\RequestItem;
use App\Models\User;
use App\Services\AuditChainVerifier;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

/**
 * Dokumen Diterima yang salinannya masih tertunda saat penyalinan diganti tautan (US-53, PRD r3 Bagian 6).
 */
class LinkAcceptedDocumentsWithoutCopyTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function runMigration(): void
    {
        (require database_path('migrations/2026_12_24_080002_link_accepted_documents_without_copy.php'))->up();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function item(?Assignment $assignment, RequestItemStatus $status = RequestItemStatus::Diterima, array $attributes = []): RequestItem
    {
        $room = $assignment === null
            ? DocumentRequest::factory()->withoutAssignment()->create()
            : DocumentRequest::factory()->forAssignment($assignment)->create();
        $file = File::factory()->for($room->folder)->withVersion()->create();

        return RequestItem::factory()->for($room)->withStatus($status)->create([
            'file_id' => $file->id,
            'accepted_version_id' => $status === RequestItemStatus::Diterima ? $file->current_version_id : null,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
            ...$attributes,
        ]);
    }

    private function evidenceFolder(Assignment $assignment): Folder
    {
        return Folder::factory()->for($assignment)->forPurpose(FolderPurpose::BuktiUnit)->create();
    }

    public function test_only_accepted_documents_without_a_copy_are_linked(): void
    {
        $active = Assignment::factory()->create();
        $closed = Assignment::factory()->closed()->create();
        $folder = $this->evidenceFolder($active);
        $closedFolder = $this->evidenceFolder($closed);
        $pending = $this->item($active, attributes: ['evidence_link_pending_since' => now()]);
        $pendingInClosed = $this->item($closed);
        $copied = $this->item($active);
        $copy = File::factory()->for($folder)->withVersion()->create();
        $copied->forceFill(['evidence_file_id' => $copy->id, 'evidence_version_id' => $copied->accepted_version_id])->save();
        $this->item($active, RequestItemStatus::Diunggah);
        $this->item(null);
        $filesBefore = File::query()->count();

        $this->runMigration();
        $this->runMigration();

        $this->assertSame([$pending->accepted_version_id], $folder->fileLinks()->pluck('file_version_id')->all());
        $this->assertSame([$pendingInClosed->accepted_version_id], $closedFolder->fileLinks()->pluck('file_version_id')->all());
        $this->assertSame(2, FileLink::query()->count());
        $this->assertSame($pending->reviewed_by, $folder->fileLinks()->value('created_by'));
        $this->assertNull($pending->fresh()->evidence_link_pending_since);
        $this->assertSame($filesBefore, File::query()->count());
        $this->assertSame($copy->id, $copied->fresh()->evidence_file_id);
        $log = AuditLog::query()->where('action', AuditAction::EvidenceCopiesReplaced)->oldest('id')->first();
        $this->assertSame([$pending->id, $pendingInClosed->id], $log->properties['linked_request_items']);
        $this->assertTrue(app(AuditChainVerifier::class)->verify()['is_valid']);
    }

    public function test_a_copy_of_an_older_version_does_not_hide_the_newer_one(): void
    {
        $assignment = Assignment::factory()->create();
        $folder = $this->evidenceFolder($assignment);
        $copy = File::factory()->for($folder)->withVersion()->create();
        $item = $this->item($assignment, attributes: ['evidence_file_id' => $copy->id, 'evidence_version_id' => $copy->current_version_id]);

        $this->runMigration();

        $this->assertSame($item->accepted_version_id, $folder->fileLinks()->sole()->file_version_id);
    }

    public function test_without_bukti_unit_the_link_is_left_to_the_scheduled_command(): void
    {
        $assignment = Assignment::factory()->create();
        $item = $this->item($assignment);

        $this->runMigration();
        $this->assertNotNull($item->fresh()->evidence_link_pending_since);
        $folder = $this->evidenceFolder($assignment);
        $this->artisan('permintaan:susulkan-tautan')->assertSuccessful();

        $this->assertSame($item->accepted_version_id, $folder->fileLinks()->sole()->file_version_id);
    }

    public function test_nothing_to_link_writes_no_log(): void
    {
        $this->runMigration();

        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::EvidenceCopiesReplaced)->count());
    }
}
