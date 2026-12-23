<?php

namespace Tests\Feature\Http\Controllers;

use App\Actions\ReopenRequestItem;
use App\Actions\ReviewRequestItem;
use App\Enums\AuditAction;
use App\Enums\DocumentRequestStatus;
use App\Enums\FolderPurpose;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Enums\ScanStatus;
use App\Jobs\ScanFileVersion;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\FileVersion;
use App\Models\Folder;
use App\Models\RequestItem;
use App\Models\User;
use App\Notifications\RequestItemReviewed;
use App\Services\DashboardSections;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\BuildsRequestBatches;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class RequestItemReopenControllerTest extends TestCase
{
    use AssertsAuditLog;
    use BuildsRequestBatches;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private User $auditor;

    private Folder $evidenceFolder;

    private DocumentRequest $room;

    private User $treasurer;

    private User $head;

    /**
     * Permintaan bertenggat Senin 12 April 2027 dengan satu dokumen, terkait penugasan yang punya folder 02 dan 04.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeFileDisk();
        Queue::fake([ScanFileVersion::class]);
        Notification::fake();
        $this->travelToMorning('2027-04-01');
        $this->auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($this->auditor)->create();
        Folder::factory()->for($assignment)->forPurpose(FolderPurpose::PermintaanDokumen)->create();
        $this->evidenceFolder = Folder::factory()->for($assignment)->forPurpose(FolderPurpose::BuktiUnit)->create();
        $this->room = $this->room($this->requestBatch($this->auditor, ['SMP' => ['Bendahara']], ['Laporan kas' => 'Bendahara'], $assignment, '2027-04-12'));
        $this->treasurer = $this->picOf('SMP', 'Bendahara');
        $this->head = $this->picOf('SMP', 'Kepala Sekolah');
    }

    private function travelToMorning(string $date): void
    {
        $this->travelTo(CarbonImmutable::parse($date.' 08:00', config('app.business_timezone')));
    }

    private function item(): RequestItem
    {
        return $this->room->requestedItems()->sole();
    }

    private function itemUrl(string $name, ?RequestItem $item = null): string
    {
        return route("permintaan-dokumen.ruang.dokumen.{$name}", [...$this->roomRoute($this->room), $item ?? $this->item()]);
    }

    private function upload(): FileVersion
    {
        $this->actingAsVerified($this->treasurer)
            ->post($this->itemUrl('unggah'), ['file' => $this->pdfUpload('Laporan.pdf')])
            ->assertSessionHasNoErrors();
        $version = $this->item()->file->currentVersion;
        $version->forceFill(['scan_status' => ScanStatus::Bersih])->save();

        return $version;
    }

    private function review(RequestItemStatus $result): TestResponse
    {
        return $this->actingAsVerified($this->auditor)
            ->post($this->itemUrl('periksa'), ['result' => $result->value, 'note' => 'Sudah dicek.', 'version_id' => $this->item()->file->current_version_id])
            ->assertSessionHasNoErrors();
    }

    /**
     * @param  array<string, string>  $payload
     */
    private function reopen(array $payload = ['reason' => 'Saldo akhir keliru.'], ?User $user = null): TestResponse
    {
        return $this->actingAsVerified($user ?? $this->auditor)->post($this->itemUrl('buka-lagi'), $payload);
    }

    private function assertRoomStatus(DocumentRequestStatus $status): void
    {
        $this->assertSame($status, $this->room->fresh()->status);
        $this->assertSame($status, $this->room->batch->fresh()->status);
    }

    public function test_full_cycle_from_request_to_accepted_again(): void
    {
        $this->assertSame(RequestItemStatus::Menunggu, $this->item()->status);

        $this->upload();
        $this->review(RequestItemStatus::PerluPerbaikan);
        $this->assertSame(RequestItemStatus::PerluPerbaikan, $this->item()->status);

        $accepted = $this->upload();
        $this->assertSame(2, $accepted->version_number);
        $this->review(RequestItemStatus::Diterima);
        $this->assertRoomStatus(DocumentRequestStatus::Selesai);
        $copy = $this->item()->evidenceFile;
        $this->assertSame($this->evidenceFolder->id, $copy->folder_id);
        $this->assertSame(1, $copy->versions()->count());
        $this->assertStringContainsString("diterima {$this->auditor->name}", $this->item()->evidenceProvenance());

        $this->reopen()->assertInertiaFlash('success', '"Laporan kas" dibuka lagi. Unit diberi tahu untuk memperbaikinya.');
        $item = $this->item();
        $this->assertSame(RequestItemStatus::PerluPerbaikan, $item->status);
        $this->assertSame($accepted->id, $item->accepted_version_id);
        $this->assertNull($item->correction_due_date);
        $this->assertRoomStatus(DocumentRequestStatus::Terbuka);
        $this->assertStringContainsString('dibuka lagi untuk diperbaiki', $item->evidenceProvenance());
        $this->assertAuditLogged(AuditAction::RequestItemReopened, $item, [
            'document_request_id' => $this->room->id,
            'unit' => 'SMP',
            'name' => 'Laporan kas',
            'reason' => 'Saldo akhir keliru.',
            'file_id' => $item->file_id,
            'accepted_version' => 2,
            'accepted_version_id' => $accepted->id,
            'correction_due_date' => null,
            'room_reopened' => true,
        ], $this->auditor);

        $corrected = $this->upload();
        $this->assertSame(3, $corrected->version_number);
        $this->review(RequestItemStatus::Diterima);
        $this->assertRoomStatus(DocumentRequestStatus::Selesai);
        $this->assertSame($corrected->id, $this->item()->accepted_version_id);
        // Salinan di 04 mendapat versi baru; versi lamanya tetap ada.
        $this->assertSame($copy->id, $this->item()->evidence_file_id);
        $this->assertSame([1, 2], $copy->versions()->orderBy('version_number')->pluck('version_number')->all());
        $this->assertSame(3, $this->item()->file->versions()->count());
        $this->artisan('log:verifikasi')->assertSuccessful();
    }

    public function test_the_uploader_and_the_unit_head_are_told_once_each(): void
    {
        $this->upload();
        $this->review(RequestItemStatus::Diterima);
        $this->travelToMorning('2027-04-20');
        Notification::fake();

        $this->reopen(['reason' => 'Saldo akhir keliru.', 'correction_due_date' => '2027-04-26'])->assertSessionHasNoErrors();

        Notification::assertSentToTimes($this->treasurer, RequestItemReviewed::class, 1);
        Notification::assertSentToTimes($this->head, RequestItemReviewed::class, 1);
        $this->assertSame(
            'SPI meminta perbaikan untuk "Laporan kas". Lihat catatan auditor, lalu unggah ulang paling lambat 26 April 2027.',
            (new RequestItemReviewed($this->item()))->toArray($this->head)['message'],
        );
    }

    public function test_after_the_deadline_a_correction_deadline_is_required_and_decides_when_the_document_is_late(): void
    {
        $this->upload();
        $this->review(RequestItemStatus::Diterima);
        $this->travelToMorning('2027-04-20');

        $this->reopen()->assertSessionHasErrors(['correction_due_date' => ReopenRequestItem::CorrectionDueDateMessage]);
        $this->reopen(['reason' => 'Keliru.', 'correction_due_date' => '2027-04-19'])->assertSessionHasErrors('correction_due_date');
        $this->reopen(['correction_due_date' => '2027-04-26'])->assertSessionHasErrors('reason');
        $this->assertSame(RequestItemStatus::Diterima, $this->item()->status);

        $this->reopen(['reason' => 'Keliru.', 'correction_due_date' => '2027-04-26'])->assertSessionHasNoErrors();
        $this->assertFalse($this->item()->isOverdue());
        $this->assertSame(0, $this->overdueCount());

        $this->travelToMorning('2027-04-27');
        $this->assertTrue($this->item()->isOverdue());
        $this->assertSame(1, $this->overdueCount());

        $this->upload();
        $this->assertTrue($this->item()->isSubmittedLate());
    }

    private function overdueCount(): int
    {
        return app(DashboardSections::class)->overdueItems($this->auditor, CarbonImmutable::now(config('app.business_timezone'))->startOfDay())['total'];
    }

    public function test_extending_the_request_past_the_correction_deadline_replaces_it(): void
    {
        $this->upload();
        $this->review(RequestItemStatus::Diterima);
        $this->travelToMorning('2027-04-20');
        $this->reopen(['reason' => 'Keliru.', 'correction_due_date' => '2027-04-26']);

        $this->patch(route('permintaan-dokumen.tenggat.update', $this->room->request_batch_id), ['due_date' => '2027-05-10', 'reason' => 'Unit meminta waktu.'])->assertSessionHasNoErrors();

        $this->assertNull($this->item()->correction_due_date);
        $this->assertSame('2027-05-10', $this->item()->dueDate()->toDateString());
    }

    public function test_only_accepted_documents_are_reopened_and_only_by_who_conducts_the_request(): void
    {
        $this->upload();
        $this->reopen()->assertForbidden();
        $this->review(RequestItemStatus::Diterima);

        $this->reopen(user: $this->treasurer)->assertForbidden();
        $this->reopen(user: $this->userWithRole(RoleSlug::DewanPengawas))->assertForbidden();
        $this->reopen(user: $this->picOf('SD', 'Bendahara'))->assertNotFound();
        $this->reopen(user: $this->userWithRole(RoleSlug::AuditorSpi))->assertNotFound();

        $this->assertSame(RequestItemStatus::Diterima, $this->item()->status);
    }

    public function test_two_people_acting_on_the_same_page_leave_one_result(): void
    {
        $this->upload();
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        // Dua orang memuat dokumen yang sama sebelum salah satunya menyimpan.
        [$first, $second] = [$this->item(), $this->item()];
        app(ReviewRequestItem::class)->handle($this->auditor, $first, RequestItemStatus::Diterima, 'Lengkap.', $first->file->current_version_id);
        $this->assertRejected(fn () => app(ReviewRequestItem::class)->handle($headOfSpi, $second, RequestItemStatus::PerluPerbaikan, 'Kurang.', $second->file->current_version_id));
        $this->assertSame('Lengkap.', $this->item()->reviewer_note);

        [$first, $second] = [$this->item(), $this->item()];
        app(ReopenRequestItem::class)->handle($this->auditor, $first, 'Keliru.', null);
        $this->assertRejected(fn () => app(ReopenRequestItem::class)->handle($headOfSpi, $second, 'Lain.', null));
        $this->assertSame('Keliru.', $this->item()->reviewer_note);

        // Unit mengunggah versi baru saat auditor masih melihat versi lama.
        $this->upload();
        $seen = $this->item();
        $seenVersionId = $seen->file->current_version_id;
        $this->upload();
        $this->assertRejected(fn () => app(ReviewRequestItem::class)->handle($this->auditor, $seen, RequestItemStatus::Diterima, 'Lengkap.', $seenVersionId));
        $this->assertSame(RequestItemStatus::Diunggah, $this->item()->status);
    }

    private function assertRejected(callable $action): void
    {
        try {
            $action();
            $this->fail('Tindakan kedua seharusnya ditolak.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_room_page_offers_reopening_only_for_accepted_documents(): void
    {
        $url = route('permintaan-dokumen.ruang.show', $this->roomRoute($this->room));
        $this->upload();
        $this->actingAsVerified($this->auditor)->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.can_reopen', false)->where('items.0.can_review', true));

        $this->review(RequestItemStatus::Diterima);

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.can_reopen', true)->where('items.0.can_review', false));
        $this->actingAsVerified($this->treasurer)->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.can_reopen', false));
    }
}
