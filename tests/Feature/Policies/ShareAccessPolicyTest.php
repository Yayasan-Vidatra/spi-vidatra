<?php

namespace Tests\Feature\Policies;

use App\Enums\RoleSlug;
use App\Enums\SharePermission;
use App\Models\Assignment;
use App\Models\File;
use App\Models\Folder;
use App\Models\Share;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

/**
 * Akses lewat berbagi (US-19) di FolderPolicy, FilePolicy, AssignmentPolicy, dan SharePolicy.
 */
class ShareAccessPolicyTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function auditor(): User
    {
        return User::factory()->withRole(RoleSlug::AuditorSpi)->create();
    }

    public function test_folder_share_opens_the_folder_and_its_non_confidential_contents_to_an_unassigned_auditor(): void
    {
        $auditor = $this->auditor();
        $assignment = Assignment::factory()->create();
        $folder = Folder::factory()->for($assignment)->create();
        $child = Folder::factory()->childOf($folder)->create();
        $confidentialChild = Folder::factory()->childOf($folder)->confidential()->create();
        $sibling = Folder::factory()->for($assignment)->create();
        $file = File::factory()->for($child)->withVersion()->create();
        $confidentialFile = File::factory()->for($child)->confidential()->withVersion()->create();
        Share::factory()->of($folder)->toUser($auditor)->create();

        $this->assertTrue($auditor->can('view', $folder));
        $this->assertTrue($auditor->can('view', $child));
        $this->assertTrue($auditor->can('view', $file));
        $this->assertTrue($auditor->can('download', [$file, $file->currentVersion]));
        $this->assertTrue($auditor->can('viewShared', $assignment));
        $this->assertFalse($auditor->can('view', $confidentialChild));
        $this->assertFalse($auditor->can('view', $confidentialFile));
        $this->assertFalse($auditor->can('view', $sibling));
        $this->assertFalse($auditor->can('view', $assignment));
    }

    public function test_confidential_folder_share_opens_its_confidential_contents(): void
    {
        $auditor = $this->auditor();
        $folder = Folder::factory()->confidential()->create();
        $confidentialFile = File::factory()->for($folder)->confidential()->withVersion()->create();
        Share::factory()->of($folder)->toUser($auditor)->create();

        $this->assertTrue($auditor->can('view', $folder));
        $this->assertTrue($auditor->can('view', $confidentialFile));
    }

    public function test_share_permission_decides_upload_and_manage_rights(): void
    {
        $reader = $this->auditor();
        $uploader = $this->auditor();
        $manager = $this->auditor();
        $folder = Folder::factory()->create();
        Share::factory()->of($folder)->toUser($reader)->create();
        Share::factory()->of($folder)->toUser($uploader)->permission(SharePermission::Unggah)->create();
        Share::factory()->of($folder)->toUser($manager)->permission(SharePermission::Kelola)->create();

        $this->assertFalse($reader->can('uploadFile', $folder));
        $this->assertTrue($uploader->can('uploadFile', $folder));
        $this->assertFalse($uploader->can('rename', $folder));
        $this->assertTrue($manager->can('uploadFile', $folder));
        $this->assertTrue($manager->can('rename', $folder));
        $this->assertTrue($manager->can('createSubfolder', $folder));
    }

    public function test_share_grants_nothing_in_a_locked_folder_beyond_reading(): void
    {
        $manager = $this->auditor();
        $folder = Folder::factory()->for(Assignment::factory()->closed())->locked()->create();
        Share::factory()->of($folder)->toUser($manager)->permission(SharePermission::Kelola)->create();

        $this->assertTrue($manager->can('view', $folder));
        $this->assertFalse($manager->can('uploadFile', $folder));
        $this->assertFalse($manager->can('rename', $folder));
    }

    public function test_access_ends_after_the_expiry_date_even_before_the_scheduled_command_runs(): void
    {
        $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 12, 10)->setTime(23, 59));
        $auditor = $this->auditor();
        $expired = Folder::factory()->create();
        $lastDay = Folder::factory()->create();
        Share::factory()->of($expired)->toUser($auditor)->expiresOn('2026-12-09')->create();
        Share::factory()->of($lastDay)->toUser($auditor)->expiresOn('2026-12-10')->create();

        $this->assertFalse($auditor->can('view', $expired));
        $this->assertTrue($auditor->can('view', $lastDay));
    }

    public function test_pending_revoked_and_expired_shares_grant_nothing(): void
    {
        $auditor = $this->auditor();
        $pending = Folder::factory()->create();
        $revoked = Folder::factory()->create();
        Share::factory()->of($pending)->toUser($auditor)->pending()->create();
        Share::factory()->of($revoked)->toUser($auditor)->create(['status' => 'dicabut']);

        $this->assertFalse($auditor->can('view', $pending));
        $this->assertFalse($auditor->can('view', $revoked));
    }

    public function test_role_share_reaches_every_holder_of_the_role(): void
    {
        $folder = Folder::factory()->create();
        Share::factory()->of($folder)->toRole(RoleSlug::AuditorSpi)->create();

        $this->assertTrue($this->auditor()->can('view', $folder));
    }

    public function test_recipients_outside_the_spi_team_cannot_open_shared_items_through_the_regular_pages(): void
    {
        $unit = Unit::factory()->create();
        $pengurus = User::factory()->withRole(RoleSlug::PengurusYayasan)->create();
        $pic = User::factory()->picOf($unit)->create();
        $file = File::factory()->withVersion()->create();
        Share::factory()->of($file)->toUser($pengurus)->create();
        Share::factory()->of($file)->toUnit($unit)->create();

        foreach ([$pengurus, $pic] as $recipient) {
            $this->assertFalse($recipient->can('view', $file));
            $this->assertFalse($recipient->can('view', $file->folder));
            $this->assertFalse($recipient->can('download', [$file, $file->currentVersion]));
            $this->assertFalse($recipient->can('preview', [$file, $file->currentVersion]));
        }
    }

    public function test_guest_reviewer_downloads_only_when_the_sharer_allowed_it(): void
    {
        $allowedGuest = User::factory()->withRole(RoleSlug::PeninjauTamu)->create();
        $otherGuest = User::factory()->withRole(RoleSlug::PeninjauTamu)->create();
        $file = File::factory()->withVersion()->create();
        Share::factory()->of($file)->toUser($allowedGuest)->create(['allow_download' => true]);
        Share::factory()->of($file)->toUser($otherGuest)->create();

        $this->assertTrue($allowedGuest->can('download', [$file, $file->currentVersion]));
        $this->assertFalse($allowedGuest->can('view', $file));
        $this->assertFalse($otherGuest->can('download', [$file, $file->currentVersion]));
    }

    public function test_share_recipients_cannot_share_further(): void
    {
        $auditor = $this->auditor();
        $folder = Folder::factory()->create();
        $file = File::factory()->for($folder)->withVersion()->create();
        Share::factory()->of($folder)->toUser($auditor)->permission(SharePermission::Kelola)->create();

        $this->assertFalse($auditor->can('share', $folder));
        $this->assertFalse($auditor->can('share', $file));
    }

    public function test_assigned_auditor_shares_non_confidential_items_only(): void
    {
        $auditor = $this->auditor();
        $assignment = Assignment::factory()->withAuditor($auditor, canAccessConfidential: true)->create();
        $folder = Folder::factory()->for($assignment)->create();
        $confidentialFolder = Folder::factory()->for($assignment)->confidential()->create();
        $confidentialFile = File::factory()->for($folder)->confidential()->withVersion()->create();
        $headOfSpi = User::factory()->withRole(RoleSlug::KepalaSpi)->create();

        $this->assertTrue($auditor->can('share', $folder));
        $this->assertFalse($auditor->can('share', $confidentialFolder));
        $this->assertFalse($auditor->can('share', $confidentialFile));
        $this->assertTrue($headOfSpi->can('share', $confidentialFolder));
        $this->assertTrue($headOfSpi->can('share', $confidentialFile));
    }

    public function test_sharer_and_spi_owners_revoke_open_shares(): void
    {
        $sharer = $this->auditor();
        $share = Share::factory()->create(['shared_by' => $sharer->id]);
        $revoked = Share::factory()->create(['shared_by' => $sharer->id, 'status' => 'dicabut']);

        $this->assertTrue($sharer->can('revoke', $share));
        $this->assertTrue(User::factory()->withRole(RoleSlug::KepalaSpi)->create()->can('revoke', $share));
        $this->assertTrue(User::factory()->withRole(RoleSlug::DewanPengawas)->create()->can('revoke', $share));
        $this->assertFalse($this->auditor()->can('revoke', $share));
        $this->assertFalse($sharer->can('revoke', $revoked));
    }
}
