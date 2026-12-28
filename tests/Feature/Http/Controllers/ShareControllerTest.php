<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Enums\SharePermission;
use App\Enums\ShareStatus;
use App\Models\Assignment;
use App\Models\File;
use App\Models\Folder;
use App\Models\Share;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\ShareUpdated;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class ShareControllerTest extends TestCase
{
    use AssertsAuditLog;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private function nextWeek(): string
    {
        return now(config('app.business_timezone'))->addWeek()->toDateString();
    }

    public function test_assigned_auditor_shares_a_folder_with_another_auditor_who_is_notified(): void
    {
        Notification::fake();
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $recipient = $this->userWithRole(RoleSlug::AuditorSpi);
        $folder = Folder::factory()->for(Assignment::factory()->withAuditor($auditor))->create();

        $response = $this->actingAsVerified($auditor)->from(route('penugasan.show', $folder->assignment_id))->post(route('folder.bagikan', $folder), [
            'recipient_type' => 'pengguna',
            'recipient_user_id' => $recipient->id,
            'permission' => 'unggah',
            'expires_on' => $this->nextWeek(),
        ]);

        $response->assertRedirect(route('penugasan.show', $folder->assignment_id));
        $share = Share::query()->sole();
        $this->assertSame(ShareStatus::Aktif, $share->status);
        $this->assertSame(SharePermission::Unggah, $share->permission);
        $this->assertSame($recipient->id, $share->recipient_user_id);
        $this->assertTrue($share->shareable->is($folder));
        $this->assertAuditLogged(AuditAction::ShareCreated, $share, [
            'shareable' => "folder:{$folder->id}",
            'recipient' => "{$recipient->name} ({$recipient->email})",
            'permission' => 'unggah',
            'allow_download' => false,
            'expires_on' => $this->nextWeek(),
            'status' => 'aktif',
        ], $auditor);
        Notification::assertSentTo($recipient, ShareUpdated::class);
    }

    public function test_auditor_cannot_share_outside_the_spi_team(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $folder = Folder::factory()->for(Assignment::factory()->withAuditor($auditor))->create();

        $toPengurus = $this->actingAsVerified($auditor)->post(route('folder.bagikan', $folder), [
            'recipient_type' => 'peran',
            'recipient_role' => 'pengurus-yayasan',
            'permission' => 'baca',
            'expires_on' => $this->nextWeek(),
        ]);
        $toUnit = $this->actingAsVerified($auditor)->post(route('folder.bagikan', $folder), [
            'recipient_type' => 'unit',
            'recipient_unit_id' => Unit::factory()->create()->id,
            'permission' => 'baca',
            'expires_on' => $this->nextWeek(),
        ]);

        $toPengurus->assertSessionHasErrors(['recipient_type' => 'Auditor hanya bisa berbagi ke sesama Auditor SPI.']);
        $toUnit->assertSessionHasErrors('recipient_type');
        $this->assertDatabaseCount('shares', 0);
    }

    public function test_recipients_outside_the_spi_team_only_get_read_rights(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $folder = Folder::factory()->create();

        $response = $this->actingAsVerified($headOfSpi)->post(route('folder.bagikan', $folder), [
            'recipient_type' => 'peran',
            'recipient_role' => 'pengurus-yayasan',
            'permission' => 'unggah',
            'expires_on' => $this->nextWeek(),
        ]);

        $response->assertSessionHasErrors(['permission' => 'Penerima di luar tim SPI hanya bisa diberi hak baca.']);
    }

    public function test_head_of_spi_shares_a_non_confidential_report_with_a_unit_directly(): void
    {
        Notification::fake();
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $unit = Unit::factory()->create();
        $pic = User::factory()->picOf($unit)->create();
        $file = File::factory()->withVersion()->create();

        $this->actingAsVerified($headOfSpi)->post(route('berkas.bagikan', $file), [
            'recipient_type' => 'unit',
            'recipient_unit_id' => $unit->id,
            'permission' => 'baca',
            'expires_on' => $this->nextWeek(),
        ])->assertSessionHasNoErrors();

        $share = Share::query()->sole();
        $this->assertSame(ShareStatus::Aktif, $share->status);
        $this->assertSame($unit->id, $share->recipient_unit_id);
        Notification::assertSentTo($pic, ShareUpdated::class);
    }

    public function test_confidential_share_outside_the_spi_team_waits_for_approval_without_notifying_the_recipient(): void
    {
        Notification::fake();
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $pengurus = $this->userWithRole(RoleSlug::PengurusYayasan);
        $file = File::factory()->confidential()->withVersion()->create();

        $this->actingAsVerified($headOfSpi)->post(route('berkas.bagikan', $file), [
            'recipient_type' => 'pengguna',
            'recipient_user_id' => $pengurus->id,
            'permission' => 'baca',
            'expires_on' => $this->nextWeek(),
        ])->assertSessionHasNoErrors();

        $this->assertSame(ShareStatus::Menunggu, Share::query()->sole()->status);
        Notification::assertNotSentTo($pengurus, ShareUpdated::class);
    }

    public function test_only_pdf_or_image_files_are_shared_outside_the_spi_team(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $file = File::factory()->withVersion(versionAttributes: ['mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->create();

        $response = $this->actingAsVerified($headOfSpi)->post(route('berkas.bagikan', $file), [
            'recipient_type' => 'peran',
            'recipient_role' => 'pengurus-yayasan',
            'permission' => 'baca',
            'expires_on' => $this->nextWeek(),
        ]);

        $response->assertSessionHasErrors(['recipient_type' => 'Penerima di luar tim SPI hanya membaca PDF atau gambar di browser. Bagikan versi PDF berkas ini.']);
    }

    public function test_confidential_share_within_the_spi_team_is_active_immediately(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $folder = Folder::factory()->confidential()->create();

        $this->actingAsVerified($headOfSpi)->post(route('folder.bagikan', $folder), [
            'recipient_type' => 'pengguna',
            'recipient_user_id' => $auditor->id,
            'permission' => 'kelola',
            'expires_on' => $this->nextWeek(),
        ])->assertSessionHasNoErrors();

        $this->assertSame(ShareStatus::Aktif, Share::query()->sole()->status);
    }

    public function test_auditor_cannot_share_confidential_items(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $folder = Folder::factory()->for(Assignment::factory()->withAuditor($auditor, canAccessConfidential: true))->confidential()->create();

        $response = $this->actingAsVerified($auditor)->post(route('folder.bagikan', $folder), [
            'recipient_type' => 'peran',
            'recipient_role' => 'auditor-spi',
            'permission' => 'baca',
            'expires_on' => $this->nextWeek(),
        ]);

        $response->assertForbidden();
    }

    public function test_expiry_date_is_required_and_not_in_the_past(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $folder = Folder::factory()->create();
        $data = ['recipient_type' => 'pengguna', 'recipient_user_id' => $auditor->id, 'permission' => 'baca'];

        $this->actingAsVerified($headOfSpi)->post(route('folder.bagikan', $folder), $data)
            ->assertSessionHasErrors(['expires_on' => 'Tanggal kedaluwarsa wajib diisi.']);
        $this->actingAsVerified($headOfSpi)->post(route('folder.bagikan', $folder), [...$data, 'expires_on' => now(config('app.business_timezone'))->subDay()->toDateString()])
            ->assertSessionHasErrors(['expires_on' => 'Tanggal kedaluwarsa paling cepat hari ini.']);
    }

    public function test_download_permission_is_kept_only_for_guest_reviewers(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $guest = $this->userWithRole(RoleSlug::PeninjauTamu);
        $pengurus = $this->userWithRole(RoleSlug::PengurusYayasan);
        $file = File::factory()->withVersion()->create();

        foreach ([$guest, $pengurus] as $recipient) {
            $this->actingAsVerified($headOfSpi)->post(route('berkas.bagikan', $file), [
                'recipient_type' => 'pengguna',
                'recipient_user_id' => $recipient->id,
                'permission' => 'baca',
                'allow_download' => '1',
                'expires_on' => $this->nextWeek(),
            ])->assertSessionHasNoErrors();
        }

        $this->assertTrue(Share::query()->where('recipient_user_id', $guest->id)->sole()->allow_download);
        $this->assertFalse(Share::query()->where('recipient_user_id', $pengurus->id)->sole()->allow_download);
    }

    public function test_guest_reviewer_cannot_be_given_access_to_a_closed_assignment(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $guest = $this->userWithRole(RoleSlug::PeninjauTamu);
        $folder = Folder::factory()->for(Assignment::factory()->closed())->locked()->create();

        $response = $this->actingAsVerified($headOfSpi)->post(route('folder.bagikan', $folder), [
            'recipient_type' => 'pengguna',
            'recipient_user_id' => $guest->id,
            'permission' => 'baca',
            'expires_on' => $this->nextWeek(),
        ]);

        $response->assertSessionHasErrors(['recipient_user_id' => 'Penugasan sudah ditutup, jadi Peninjau Tamu tidak bisa diberi akses.']);
    }

    public function test_users_who_already_see_everything_or_hold_no_recipient_role_cannot_receive_shares(): void
    {
        $headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $folder = Folder::factory()->create();

        foreach ([RoleSlug::DewanPengawas, RoleSlug::SuperAdmin] as $roleSlug) {
            $this->actingAsVerified($headOfSpi)->post(route('folder.bagikan', $folder), [
                'recipient_type' => 'pengguna',
                'recipient_user_id' => $this->userWithRole($roleSlug)->id,
                'permission' => 'baca',
                'expires_on' => $this->nextWeek(),
            ])->assertSessionHasErrors('recipient_user_id');
        }

        $this->assertDatabaseCount('shares', 0);
    }

    public function test_sharer_revokes_a_share_and_access_ends(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $recipient = $this->userWithRole(RoleSlug::AuditorSpi);
        $folder = Folder::factory()->for(Assignment::factory()->withAuditor($auditor))->create();
        $share = Share::factory()->of($folder)->toUser($recipient)->create(['shared_by' => $auditor->id]);

        $this->actingAsVerified($auditor)->delete(route('bagikan.destroy', $share))
            ->assertRedirect()
            ->assertInertiaFlash('success', "Akses {$share->recipientLabel()} dicabut.");

        $share->refresh();
        $this->assertSame(ShareStatus::Dicabut, $share->status);
        $this->assertSame($auditor->id, $share->ended_by);
        $this->assertAuditLogged(AuditAction::ShareRevoked, $share, user: $auditor);
        $this->actingAsVerified($recipient)->get(route('penugasan.show', $folder->assignment_id))->assertForbidden();
    }

    public function test_sharer_cancels_a_share_still_awaiting_approval_and_it_is_logged_as_a_cancellation(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $folder = Folder::factory()->for(Assignment::factory()->withAuditor($auditor))->create();
        $share = Share::factory()->of($folder)->toUser($this->userWithRole(RoleSlug::PengurusYayasan))->pending()->create(['shared_by' => $auditor->id]);

        $this->actingAsVerified($auditor)->delete(route('bagikan.destroy', $share))
            ->assertRedirect()
            ->assertInertiaFlash('success', "Pengajuan berbagi kepada {$share->recipientLabel()} dibatalkan.");

        $this->assertSame(ShareStatus::Dicabut, $share->refresh()->status);
        $this->assertAuditLogged(AuditAction::ShareCancelled, $share, user: $auditor);
        $this->assertDatabaseMissing('audit_logs', ['action' => AuditAction::ShareRevoked->value]);
        $this->assertSame('Membatalkan pengajuan berbagi', AuditAction::ShareCancelled->label());
    }

    public function test_other_auditors_cannot_revoke_a_share(): void
    {
        $share = Share::factory()->create();

        $this->actingAsVerified($this->userWithRole(RoleSlug::AuditorSpi))->delete(route('bagikan.destroy', $share))->assertForbidden();
        $this->assertSame(ShareStatus::Aktif, $share->fresh()->status);
    }

    public function test_file_page_offers_sharing_with_the_sharers_recipient_options(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $otherAuditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->userWithRole(RoleSlug::PengurusYayasan);
        $file = File::factory()->for(Folder::factory()->for(Assignment::factory()->withAuditor($auditor)))->withVersion()->create();

        $response = $this->actingAsVerified($auditor)->get(route('berkas.show', $file));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('sharing.url', route('berkas.bagikan', $file))
            ->has('sharing.recipients.users', 1)
            ->where('sharing.recipients.users.0.id', $otherAuditor->id)
            ->where('sharing.recipients.roles', [['value' => 'auditor-spi', 'label' => 'Auditor SPI', 'is_outside_spi' => false]])
            ->where('sharing.recipients.units', []));
    }

    public function test_share_recipient_sees_only_the_shared_folders_of_an_assignment_without_its_team(): void
    {
        $recipient = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($this->userWithRole(RoleSlug::AuditorSpi))->create();
        $shared = Folder::factory()->for($assignment)->create();
        Folder::factory()->for($assignment)->create();
        Share::factory()->of($shared)->toUser($recipient)->create();

        $response = $this->actingAsVerified($recipient)->get(route('penugasan.show', ['assignment' => $assignment, 'folder' => $shared->id, 'tab' => 'tim']));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'dokumen')
            ->has('folders', 1)
            ->where('folders.0.id', $shared->id)
            ->where('members', [])
            ->where('can.viewDetails', false)
            ->where('selectedFolder.sharing', null));
    }
}
