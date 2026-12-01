<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\ApprovalRequest;
use App\Models\Assignment;
use App\Models\Folder;
use App\Models\User;
use App\Notifications\ApprovalRequestUpdated;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithFiles;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Pengajuan hapus berkas milik orang lain (Langkah 4a).
 */
class FileDeletionRequestControllerTest extends TestCase
{
    use AssertsAuditLog;
    use InteractsWithFiles;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    public function test_assigned_auditor_requests_deleting_a_colleagues_file_which_stays_until_approved(): void
    {
        Notification::fake();
        $this->fakeFileDisk();
        $uploader = $this->userWithRole(RoleSlug::AuditorSpi);
        $colleague = $this->userWithRole(RoleSlug::AuditorSpi);
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);
        $file = $this->storedFile(Folder::factory()->for(Assignment::factory()->withAuditor($uploader)->withAuditor($colleague))->create(), $uploader);

        $this->actingAsVerified($colleague)->post(route('berkas.pengajuan-hapus', $file))
            ->assertSessionHasErrors(['reason' => 'Alasan pengajuan wajib diisi.']);
        $response = $this->actingAsVerified($colleague)->post(route('berkas.pengajuan-hapus', $file), ['reason' => 'Salah unggah, duplikat KKA-03.']);

        $response->assertRedirect(route('berkas.show', $file));
        $this->assertSame(ApprovalType::HapusBerkas, ApprovalRequest::query()->sole()->type);
        $this->assertFalse($file->fresh()->trashed());
        Notification::assertSentTo($dewanPengawas, ApprovalRequestUpdated::class);
        $this->actingAsVerified($colleague)->get(route('berkas.show', $file))->assertInertia(fn (Assert $page) => $page
            ->where('can.requestDeletion', true)
            ->where('deletionRequestPending', true));
    }

    public function test_approved_request_moves_the_file_to_the_trash_in_the_requesters_name(): void
    {
        $this->fakeFileDisk();
        $uploader = $this->userWithRole(RoleSlug::AuditorSpi);
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $chair = User::factory()->withRole(RoleSlug::DewanPengawas, isChair: true)->withTwoFactor()->acceptedConfidentiality()->create();
        $file = $this->storedFile(Folder::factory()->for(Assignment::factory()->withAuditor($uploader))->create(), $uploader);
        $this->actingAsVerified($headOfSpi)->post(route('berkas.pengajuan-hapus', $file), ['reason' => 'Duplikat.']);
        $approvalRequest = ApprovalRequest::query()->sole();

        $this->actingAsVerified($chair)->post(route('persetujuan.pengajuan.store', $approvalRequest), [
            'decision' => 'setujui',
            'code' => (new Google2FA)->getCurrentOtp($chair->two_factor_secret),
        ])->assertSessionHasNoErrors();

        $file->refresh();
        $this->assertTrue($file->trashed());
        $this->assertSame($headOfSpi->id, $file->deleted_by);
        $this->assertAuditLogged(AuditAction::FileDeleted, $file, [
            'name' => $file->original_name,
            'folder_id' => $file->folder_id,
            'approval_request_id' => $approvalRequest->id,
        ], $chair);
    }

    public function test_owner_and_outsiders_cannot_request(): void
    {
        $this->fakeFileDisk();
        $uploader = $this->userWithRole(RoleSlug::AuditorSpi);
        $file = $this->storedFile(Folder::factory()->for(Assignment::factory()->withAuditor($uploader))->create(), $uploader);

        $this->actingAsVerified($uploader)->post(route('berkas.pengajuan-hapus', $file), ['reason' => 'Hapus.'])->assertForbidden();
        $this->actingAsVerified($this->userWithRole(RoleSlug::AuditorSpi))->post(route('berkas.pengajuan-hapus', $file), ['reason' => 'Hapus.'])->assertForbidden();
        $this->assertDatabaseCount('approval_requests', 0);
    }
}
