<?php

namespace Tests\Feature\Services;

use App\Actions\DecideApprovalRequest;
use App\Actions\PurgeFile;
use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\Classification;
use App\Enums\FolderPurpose;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Enums\ScanStatus;
use App\Jobs\ScanFileVersion;
use App\Models\ApprovalRequest;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\FileLink;
use App\Models\Folder;
use App\Models\RequestItem;
use App\Models\User;
use App\Notifications\LinkedDocumentHasNewerVersion;
use App\Services\NotificationLinks;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\BuildsRequestBatches;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Bukti otomatis saat dokumen Diterima (US-53), kabar versi lebih baru, dan larangan menghapus dokumen yang ditautkan (US-52),
 * lewat alur unggah dan pemeriksaan yang sebenarnya.
 */
class EvidenceLinksTest extends TestCase
{
    use AssertsAuditLog;
    use BuildsRequestBatches;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private User $auditor;

    private User $treasurer;

    private Assignment $assignment;

    private Folder $evidenceFolder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeFileDisk();
        Queue::fake([ScanFileVersion::class]);
        Notification::fake();
        $this->auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->treasurer = $this->picOf('SMP', 'Bendahara');
        $this->assignment = Assignment::factory()->withAuditor($this->auditor)->create();
        $this->evidenceFolder = Folder::factory()->for($this->assignment)->forPurpose(FolderPurpose::BuktiUnit)->create();
    }

    private function requestedRoom(?Assignment $assignment): DocumentRequest
    {
        return $this->room($this->requestBatch($this->auditor, ['SMP' => ['Bendahara']], ['Laporan kas' => 'Bendahara'], $assignment));
    }

    private function upload(RequestItem $item): void
    {
        $this->actingAsVerified($this->treasurer)
            ->post(route('permintaan-dokumen.ruang.dokumen.unggah', [...$this->roomRoute($item->documentRequest), $item]), ['file' => $this->pdfUpload('Laporan.pdf')])
            ->assertSessionHasNoErrors();
        $item->refresh()->file->currentVersion->forceFill(['scan_status' => ScanStatus::Bersih])->save();
    }

    private function accept(RequestItem $item, ?User $reviewer = null): TestResponse
    {
        return $this->actingAsVerified($reviewer ?? $this->auditor)
            ->post(route('permintaan-dokumen.ruang.dokumen.periksa', [...$this->roomRoute($item->documentRequest), $item]), [
                'result' => 'diterima', 'note' => 'Lengkap.', 'version_id' => $item->fresh()->file->current_version_id,
            ])
            ->assertSessionHasNoErrors();
    }

    private function reopen(RequestItem $item): void
    {
        $this->actingAsVerified($this->auditor)
            ->post(route('permintaan-dokumen.ruang.dokumen.buka-lagi', [...$this->roomRoute($item->documentRequest), $item]), ['reason' => 'Keliru.'])
            ->assertSessionHasNoErrors();
    }

    private function acceptedItem(): RequestItem
    {
        $item = $this->requestedRoom($this->assignment)->requestedItems()->sole();
        $this->upload($item);
        $this->accept($item);

        return $item->fresh();
    }

    public function test_accepting_links_the_version_to_bukti_unit_without_copying_the_file(): void
    {
        $item = $this->requestedRoom($this->assignment)->requestedItems()->sole();
        $this->upload($item);

        $this->accept($item)->assertInertiaFlash('success', '"Laporan kas" diterima dan ditautkan ke 04 Bukti Unit.');

        $item->refresh();
        $link = $this->evidenceFolder->fileLinks()->sole();
        $this->assertSame([$item->file_id, $item->accepted_version_id, $this->auditor->id], [$link->file_id, $link->file_version_id, $link->created_by]);
        $this->assertSame(1, File::query()->count());
        $this->assertNull($item->evidence_link_pending_since);
        $this->assertAuditLogged(AuditAction::FileLinked, $link, user: $this->auditor);
        $this->get(route('permintaan-dokumen.ruang.show', $this->roomRoute($item->documentRequest)))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('items.0.evidence_link', [
                'folder' => $this->evidenceFolder->name,
                'version_number' => 1,
                'url' => route('penugasan.show', ['assignment' => $this->assignment, 'folder' => $this->evidenceFolder->id]),
            ])
            ->where('items.0.evidence_link_pending', false)
            ->where('items.0.evidence_file', null));
        // Unit tidak diberi tahu ke penugasan mana dokumennya ditautkan.
        $this->actingAsVerified($this->treasurer)->get(route('permintaan-dokumen.ruang.show', $this->roomRoute($item->documentRequest)))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.evidence_link', null));
    }

    public function test_requests_without_an_assignment_link_nothing(): void
    {
        $item = $this->requestedRoom(null)->requestedItems()->sole();
        $this->upload($item);

        $this->accept($item)->assertInertiaFlash('success', '"Laporan kas" diterima.');

        $this->assertDatabaseCount('file_links', 0);
        $this->assertNull($item->fresh()->evidence_link_pending_since);
    }

    public function test_accepting_again_leaves_the_link_and_tells_the_auditors(): void
    {
        $member = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->assignment->members()->make()->forceFill(['user_id' => $member->id, 'can_access_confidential' => false, 'assigned_by' => $this->auditor->id])->save();
        $creator = $this->userWithRole(RoleSlug::KepalaSpi);
        $item = $this->acceptedItem();
        $firstVersionId = $item->accepted_version_id;
        $workingPapers = Folder::factory()->for($this->assignment)->create();
        FileLink::factory()->create(['folder_id' => $workingPapers->id, 'file_id' => $item->file_id, 'file_version_id' => $firstVersionId, 'created_by' => $creator->id]);
        $closed = Folder::factory()->for(Assignment::factory()->closed()->withAuditor($outsider = $this->userWithRole(RoleSlug::AuditorSpi)))->create();
        FileLink::factory()->create(['folder_id' => $closed->id, 'file_id' => $item->file_id, 'file_version_id' => $firstVersionId]);
        Notification::assertNothingSentTo($member);

        $this->reopen($item);
        $this->upload($item);
        $this->accept($item)->assertInertiaFlash('success', '"Laporan kas" diterima. Tautan buktinya masih memakai versi lama; perbarui dari folder penugasannya bila perlu.');

        $item->refresh();
        $this->assertNotSame($firstVersionId, $item->accepted_version_id);
        $this->assertSame([$firstVersionId], FileLink::query()->distinct()->pluck('file_version_id')->all());
        Notification::assertSentToTimes($member, LinkedDocumentHasNewerVersion::class, 1);
        Notification::assertSentTo($creator, LinkedDocumentHasNewerVersion::class, function (LinkedDocumentHasNewerVersion $notification) use ($creator): bool {
            $this->assertSame(
                "Versi baru \"Laporan kas\" ({$this->unit('SMP')->name}) sudah Diterima. Tautannya di {$this->assignment->code}, {$this->evidenceFolder->name} dan 1 folder lain, tetap memakai versi lama sampai Anda memperbaruinya.",
                $notification->toArray($creator)['message'],
            );

            return true;
        });
        // Yang baru saja menerimanya dan penugasan yang sudah ditutup tidak dikabari.
        Notification::assertNotSentTo([$this->auditor, $outsider], LinkedDocumentHasNewerVersion::class);
    }

    public function test_newer_version_notification_opens_the_folder_and_keeps_confidential_names_out_of_mail(): void
    {
        $item = $this->acceptedItem();
        $link = $this->evidenceFolder->fileLinks()->sole();
        $stored = collect([(new DatabaseNotification)->forceFill(['id' => 'kabar', 'data' => (new LinkedDocumentHasNewerVersion($link, $item, 1))->toArray($this->auditor)])]);

        $this->assertSame(
            ['kabar' => route('penugasan.show', ['assignment' => $this->assignment, 'folder' => $this->evidenceFolder->id])],
            app(NotificationLinks::class)->targets($this->auditor, $stored),
        );
        $item->file->forceFill(['classification' => Classification::Rahasia])->save();
        $notification = new LinkedDocumentHasNewerVersion($link->fresh(), $item, 1);
        $notification->id = 'a';
        $this->assertStringNotContainsString('Laporan kas', implode(' ', $notification->toMail($this->auditor)->introLines));
    }

    public function test_an_old_copy_stays_and_a_newer_version_is_linked_next_to_it(): void
    {
        $item = $this->acceptedItem();
        $this->evidenceFolder->fileLinks()->delete();
        $copy = File::factory()->for($this->evidenceFolder)->withVersion()->create(['original_name' => 'SMP - Laporan kas.pdf']);
        $item->forceFill(['evidence_file_id' => $copy->id, 'evidence_version_id' => $item->accepted_version_id])->save();

        $this->reopen($item);
        $this->upload($item);
        $this->accept($item)->assertInertiaFlash('success', '"Laporan kas" diterima dan ditautkan ke 04 Bukti Unit.');

        $item->refresh();
        $this->assertSame($item->accepted_version_id, $this->evidenceFolder->fileLinks()->sole()->file_version_id);
        $this->assertSame(1, $copy->versions()->count());
        $this->get(route('penugasan.show', ['assignment' => $this->assignment, 'folder' => $this->evidenceFolder->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selectedFolder.files.0.id', $copy->id)
            ->where('selectedFolder.files.0.provenance', "Disalin dari {$item->documentRequest->batch->name} · diunggah {$this->treasurer->name} · versi yang lebih baru sudah diterima")
            ->has('selectedFolder.links', 1));
    }

    public function test_acceptance_is_kept_when_bukti_unit_is_missing_and_the_link_follows_later(): void
    {
        $this->evidenceFolder->delete();
        $item = $this->requestedRoom($this->assignment)->requestedItems()->sole();
        $this->upload($item);

        $this->accept($item)->assertInertiaFlash('success', '"Laporan kas" diterima. Tautannya ke 04 Bukti Unit tertunda dan disusulkan otomatis.');

        $item->refresh();
        $this->assertSame(RequestItemStatus::Diterima, $item->status);
        $this->assertTrue($item->isEvidenceLinkPending());
        $this->artisan('permintaan:susulkan-tautan')->expectsOutputToContain('0 tautan disusulkan ke 04 Bukti Unit, 1 masih tertunda.')->assertSuccessful();

        // Tetap disusulkan walau penugasannya sudah ditutup: dokumennya diterima sebelum itu.
        $folder = Folder::factory()->for($this->assignment)->forPurpose(FolderPurpose::BuktiUnit)->locked()->create();
        $this->assignment->forceFill(['status' => 'ditutup', 'closed_at' => now()])->save();
        $this->artisan('permintaan:susulkan-tautan')->expectsOutputToContain('1 tautan disusulkan ke 04 Bukti Unit, 0 masih tertunda.')->assertSuccessful();

        $this->assertSame($item->accepted_version_id, $folder->fileLinks()->sole()->file_version_id);
        $this->assertFalse($item->fresh()->isEvidenceLinkPending());
        $this->artisan('permintaan:susulkan-tautan')->expectsOutputToContain('0 tautan disusulkan')->assertSuccessful();
    }

    public function test_a_link_removed_on_purpose_is_not_brought_back(): void
    {
        $this->acceptedItem();
        $this->evidenceFolder->fileLinks()->delete();

        $this->artisan('permintaan:susulkan-tautan')->assertSuccessful();

        $this->assertDatabaseCount('file_links', 0);
    }

    public function test_a_linked_document_cannot_be_deleted_in_any_way(): void
    {
        $item = $this->acceptedItem();
        $file = $item->file;
        // Seandainya penjaga lain terlewat: dokumennya tidak lagi tercatat pernah Diterima.
        $item->forceFill(['status' => RequestItemStatus::Diunggah, 'accepted_version_id' => null])->save();

        $this->assertFalse($this->treasurer->can('delete', $file));
        $this->actingAsVerified($this->treasurer)->delete(route('berkas.destroy', $file))->assertForbidden();
        $this->assertFalse($this->auditor->can('requestDeletion', $file));
        $this->assertDeletionIsRefused(fn () => $file->fresh()->delete());
        $this->assertDeletionIsRefused(fn () => $file->fresh()->forceDelete());

        $approval = ApprovalRequest::factory()->about($file)->ofType(ApprovalType::HapusBerkas)->create();
        $overseer = $this->userWithRole(RoleSlug::DewanPengawas);
        $this->assertDeletionIsRefused(fn () => app(DecideApprovalRequest::class)->handle($overseer, $approval, true, null));

        // Baris yang terlanjur di Tempat Sampah pun tidak bisa dihapus permanen.
        DB::table('files')->where('id', $file->id)->update(['deleted_at' => now()->subDays(40)]);
        try {
            app(PurgeFile::class)->handle(File::withTrashed()->findOrFail($file->id));
            $this->fail('Berkas yang ditautkan terhapus permanen.');
        } catch (ValidationException|QueryException) {
            $this->assertDatabaseHas('files', ['id' => $file->id]);
        }
        $this->assertDatabaseCount('file_versions', 1);
    }

    private function assertDeletionIsRefused(callable $deletion): void
    {
        try {
            $deletion();
            $this->fail('Berkas yang ditautkan bisa dihapus.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString(File::LinkedMessage, $exception->getMessage());
        }

        $this->assertDatabaseHas('files', ['deleted_at' => null]);
    }

    public function test_a_failure_while_linking_rolls_back_the_acceptance(): void
    {
        $item = $this->requestedRoom($this->assignment)->requestedItems()->sole();
        $this->upload($item);
        FileLink::creating(fn () => throw new \RuntimeException('gagal'));

        $this->actingAsVerified($this->auditor)->post(route('permintaan-dokumen.ruang.dokumen.periksa', [...$this->roomRoute($item->documentRequest), $item]), [
            'result' => 'diterima', 'note' => 'Lengkap.', 'version_id' => $item->file->current_version_id,
        ])->assertServerError();
        FileLink::flushEventListeners();

        $this->assertSame(RequestItemStatus::Diunggah, $item->fresh()->status);
        $this->assertDatabaseCount('file_links', 0);
    }
}
