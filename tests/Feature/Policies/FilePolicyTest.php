<?php

namespace Tests\Feature\Policies;

use App\Enums\Classification;
use App\Enums\RoleSlug;
use App\Enums\ScanStatus;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\FileVersion;
use App\Models\Folder;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class FilePolicyTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private function auditor(): User
    {
        return User::factory()->withRole(RoleSlug::AuditorSpi)->create();
    }

    private function dewanPengawas(): User
    {
        return User::factory()->withRole(RoleSlug::DewanPengawas)->create();
    }

    private function fileIn(Folder $folder, ScanStatus $scanStatus = ScanStatus::Bersih, Classification $classification = Classification::Internal): File
    {
        return File::factory()->for($folder)->withVersion($scanStatus)->create(['classification' => $classification])->fresh();
    }

    public function test_pic_opens_only_files_in_the_request_rooms_of_their_unit_including_rahasia(): void
    {
        $unit = Unit::factory()->create();
        $pic = User::factory()->picOf($unit)->create();
        $otherUnitPic = User::factory()->picOf(Unit::factory()->create())->create();
        $documentRequest = DocumentRequest::factory()->create(['unit_id' => $unit->id]);
        $divisionFolder = $documentRequest->divisionFolder($documentRequest->divisions()->value('unit_divisions.id'));
        $slotFile = $this->fileIn($divisionFolder);
        $confidentialSlotFile = $this->fileIn($divisionFolder, classification: Classification::Rahasia);
        $pendingSlotFile = $this->fileIn($divisionFolder, ScanStatus::Menunggu);
        foreach ([$slotFile, $confidentialSlotFile, $pendingSlotFile] as $file) {
            RequestItem::factory()->for($documentRequest)->create(['file_id' => $file->id]);
        }
        $otherFileInTheSameFolder = $this->fileIn($divisionFolder);
        $evidenceCopy = $this->fileIn(Folder::factory()->for($documentRequest->assignment)->create());
        RequestItem::factory()->for($documentRequest)->create(['evidence_file_id' => $evidenceCopy->id]);

        $this->assertTrue($pic->can('download', [$slotFile, $slotFile->currentVersion]));
        $this->assertTrue($pic->can('preview', [$slotFile, $slotFile->currentVersion]));
        $this->assertTrue($pic->can('download', [$confidentialSlotFile, $confidentialSlotFile->currentVersion]));
        $this->assertFalse($pic->can('download', [$pendingSlotFile, $pendingSlotFile->currentVersion]));
        $this->assertTrue($pic->can('download', [$otherFileInTheSameFolder, $otherFileInTheSameFolder->currentVersion]));
        $this->assertFalse($pic->can('download', [$evidenceCopy, $evidenceCopy->currentVersion]));
        $this->assertFalse($otherUnitPic->can('download', [$slotFile, $slotFile->currentVersion]));
        $this->assertTrue($pic->can('view', $slotFile));
        // Berkas ini diunggah orang lain, jadi PIC hanya bisa menambah versinya.
        $this->assertTrue($pic->can('uploadVersion', $slotFile));
        foreach (['tidy', 'changeLabel', 'delete', 'requestDeletion', 'share'] as $ability) {
            $this->assertFalse($pic->can($ability, $slotFile), "PIC seharusnya tidak bisa {$ability}.");
        }
    }

    public function test_assigned_auditor_views_downloads_and_manages_an_internal_file(): void
    {
        $auditor = $this->auditor();
        $file = $this->fileIn(Folder::factory()->for(Assignment::factory()->withAuditor($auditor))->create());

        $this->assertTrue($auditor->can('view', $file));
        $this->assertTrue($auditor->can('download', [$file, $file->currentVersion]));
        $this->assertTrue($auditor->can('preview', [$file, $file->currentVersion]));
        $this->assertTrue($auditor->can('uploadVersion', $file));
        $this->assertTrue($auditor->can('changeLabel', [$file, Classification::Umum]));
        $this->assertFalse($auditor->can('viewAccessHistory', $file));
    }

    public function test_rahasia_file_in_an_internal_folder_needs_confidential_access(): void
    {
        $auditor = $this->auditor();
        $confidentialAuditor = $this->auditor();
        $assignment = Assignment::factory()->withAuditor($auditor)->withAuditor($confidentialAuditor, canAccessConfidential: true)->create();
        $file = $this->fileIn(Folder::factory()->for($assignment)->create(), classification: Classification::Rahasia);

        $this->assertFalse($auditor->can('view', $file));
        $this->assertFalse($auditor->can('download', [$file, $file->currentVersion]));
        $this->assertTrue($confidentialAuditor->can('view', $file));
        $this->assertTrue($this->dewanPengawas()->can('view', $file));
    }

    public function test_file_in_a_rahasia_folder_is_hidden_whatever_its_own_label(): void
    {
        $auditor = $this->auditor();
        $assignment = Assignment::factory()->withAuditor($auditor)->create();
        $confidentialFolder = Folder::factory()->for($assignment)->confidential()->create();
        $file = $this->fileIn(Folder::factory()->childOf($confidentialFolder)->create(), classification: Classification::Umum);

        $this->assertFalse($auditor->can('view', $file));
    }

    public function test_pending_and_quarantined_versions_cannot_be_downloaded_or_restored(): void
    {
        $dewanPengawas = $this->dewanPengawas();
        $file = $this->fileIn(Folder::factory()->create());
        $pending = FileVersion::factory()->for($file)->pending()->create();
        $infected = FileVersion::factory()->for($file)->create(['scan_status' => ScanStatus::Terinfeksi]);

        foreach ([$pending, $infected] as $version) {
            $this->assertFalse($dewanPengawas->can('download', [$file, $version]));
            $this->assertFalse($dewanPengawas->can('preview', [$file, $version]));
            $this->assertFalse($dewanPengawas->can('restoreVersion', [$file, $version]));
        }
    }

    public function test_version_of_another_file_is_refused(): void
    {
        $dewanPengawas = $this->dewanPengawas();
        $file = $this->fileIn(Folder::factory()->create());
        $otherFile = $this->fileIn(Folder::factory()->create());

        $this->assertFalse($dewanPengawas->can('download', [$file, $otherFile->currentVersion]));
        $this->assertFalse($dewanPengawas->can('restoreVersion', [$file, $otherFile->currentVersion]));
    }

    public function test_closed_assignment_keeps_view_and_download_but_refuses_changes(): void
    {
        $dewanPengawas = $this->dewanPengawas();
        $file = $this->fileIn(Folder::factory()->for(Assignment::factory()->closed())->locked()->create());
        $oldVersion = FileVersion::factory()->for($file)->create();

        $this->assertTrue($dewanPengawas->can('view', $file));
        $this->assertTrue($dewanPengawas->can('download', [$file, $file->currentVersion]));
        $this->assertFalse($dewanPengawas->can('uploadVersion', $file));
        $this->assertFalse($dewanPengawas->can('changeLabel', $file));
        $this->assertFalse($dewanPengawas->can('restoreVersion', [$file, $oldVersion]));
    }

    public function test_label_rules_follow_the_folder_label_rules(): void
    {
        $auditor = $this->auditor();
        $confidentialAuditor = $this->auditor();
        $assignment = Assignment::factory()->withAuditor($auditor)->withAuditor($confidentialAuditor, canAccessConfidential: true)->create();
        $folder = Folder::factory()->for($assignment)->create();
        $internalFile = $this->fileIn($folder);
        $confidentialFile = $this->fileIn($folder, classification: Classification::Rahasia);

        $this->assertFalse($auditor->can('changeLabel', [$internalFile, Classification::Rahasia]));
        $this->assertTrue($confidentialAuditor->can('changeLabel', [$internalFile, Classification::Rahasia]));
        $this->assertFalse($confidentialAuditor->can('changeLabel', [$confidentialFile, Classification::Internal]));
        $this->assertTrue($this->dewanPengawas()->can('changeLabel', [$confidentialFile, Classification::Internal]));
    }

    public function test_general_folder_files_are_managed_by_dewan_pengawas_and_viewed_by_auditors(): void
    {
        $auditor = $this->auditor();
        $dewanPengawas = $this->dewanPengawas();
        $folder = Folder::query()->whereNull('assignment_id')->where('name', 'Templat')->sole();
        $file = $this->fileIn($folder);
        $confidentialFile = $this->fileIn($folder, classification: Classification::Rahasia);

        $this->assertTrue($auditor->can('view', $file));
        $this->assertTrue($auditor->can('download', [$file, $file->currentVersion]));
        $this->assertFalse($auditor->can('uploadVersion', $file));
        $this->assertFalse($auditor->can('view', $confidentialFile));
        $this->assertTrue($dewanPengawas->can('uploadVersion', $file));
        $this->assertTrue($dewanPengawas->can('view', $confidentialFile));
    }

    public function test_only_dewan_pengawas_views_the_access_history(): void
    {
        $auditor = $this->auditor();
        $file = $this->fileIn(Folder::factory()->for(Assignment::factory()->withAuditor($auditor))->create());

        $this->assertFalse($auditor->can('viewAccessHistory', $file));
        $this->assertTrue($this->dewanPengawas()->can('viewAccessHistory', $file));
    }

    #[DataProvider('rolesWithoutAssignmentAccess')]
    public function test_roles_without_assignment_access_have_no_file_access(RoleSlug $roleSlug): void
    {
        $user = User::factory()->withRole($roleSlug)->create();
        $assignmentFile = $this->fileIn(Folder::factory()->create());
        $generalFile = $this->fileIn(Folder::query()->whereNull('assignment_id')->where('name', 'Regulasi dan Pedoman')->sole());

        foreach ([$assignmentFile, $generalFile] as $file) {
            $this->assertFalse($user->can('view', $file));
            $this->assertFalse($user->can('download', [$file, $file->currentVersion]));
            $this->assertFalse($user->can('uploadVersion', $file));
            $this->assertFalse($user->can('delete', $file));
        }

        $this->assertFalse($user->can('viewAny', File::class));
    }

    public function test_delete_rules_follow_ownership_of_every_version(): void
    {
        $auditor = $this->auditor();
        $dewanPengawas = $this->dewanPengawas();
        $folder = Folder::factory()->for(Assignment::factory()->withAuditor($auditor))->create();
        $ownFile = File::factory()->for($folder)->withVersion()->create(['created_by' => $auditor->id]);
        $sharedFile = File::factory()->for($folder)->withVersion()->create(['created_by' => $auditor->id]);
        FileVersion::factory()->for($sharedFile)->create(['uploaded_by' => $dewanPengawas->id]);
        $generalFile = $this->fileIn(Folder::query()->whereNull('assignment_id')->where('name', 'Templat')->sole());

        $headOfSpi = User::factory()->withRole(RoleSlug::KepalaSpi)->create();
        $headOfSpiFile = File::factory()->for($folder)->create(['created_by' => $headOfSpi->id]);
        FileVersion::factory()->for($headOfSpiFile)->create(['uploaded_by' => $headOfSpi->id]);

        $this->assertTrue($auditor->can('delete', $ownFile));
        $this->assertFalse($auditor->can('delete', $sharedFile));
        $this->assertFalse($auditor->can('delete', $generalFile));
        $this->assertTrue($headOfSpi->can('delete', $headOfSpiFile));
        // Berkas milik orang lain menunggu alur pengajuan hapus di Langkah 4 (log deviasi).
        foreach ([$dewanPengawas, $headOfSpi] as $user) {
            $this->assertFalse($user->can('delete', $ownFile));
            $this->assertFalse($user->can('delete', $sharedFile));
            $this->assertFalse($user->can('delete', $generalFile));
        }
    }

    public function test_trashed_file_is_restored_by_kepala_spi_or_dewan_pengawas_who_may_also_request_purge(): void
    {
        $auditor = $this->auditor();
        $dewanPengawas = $this->dewanPengawas();
        $file = File::factory()->for(Folder::factory()->for(Assignment::factory()->withAuditor($auditor))->create())->withVersion()->create(['created_by' => $auditor->id]);
        $file->delete();

        $headOfSpi = User::factory()->withRole(RoleSlug::KepalaSpi)->withRole(RoleSlug::AuditorSpi)->create();
        $this->travel(30)->days();

        $this->assertFalse($dewanPengawas->can('view', $file));
        $this->assertFalse($dewanPengawas->can('delete', $file));
        $this->assertTrue($dewanPengawas->can('restore', $file));
        $this->assertTrue($dewanPengawas->can('forceDelete', $file));
        $this->assertTrue($headOfSpi->can('restore', $file));
        $this->assertTrue($headOfSpi->can('forceDelete', $file));
        $this->assertFalse($auditor->can('restore', $file));
        $this->assertFalse($auditor->can('forceDelete', $file));
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function oversightOperationalSwitch(): array
    {
        return [
            'hak operasional aktif' => [true],
            'hak operasional nonaktif' => [false],
        ];
    }

    #[DataProvider('oversightOperationalSwitch')]
    public function test_dewan_pengawas_restores_and_purges_regardless_of_the_operational_switch(bool $isOperational): void
    {
        config(['peran.dewan_pengawas_operasional' => $isOperational]);
        $file = File::factory()->for(Folder::factory()->for(Assignment::factory()))->withVersion()->create();
        $file->delete();
        $this->travel(30)->days();

        $this->assertTrue($this->dewanPengawas()->can('restore', $file));
        $this->assertTrue($this->dewanPengawas()->can('forceDelete', $file));
    }

    /**
     * Berkas buangan dari penugasan yang kemudian ditutup tetap di Tempat Sampah sampai penugasan dibuka kembali (KF-13).
     */
    public function test_trashed_file_of_an_assignment_closed_later_cannot_be_restored_or_purged(): void
    {
        $assignment = Assignment::factory()->create();
        $folder = Folder::factory()->for($assignment)->create();
        $file = File::factory()->for($folder)->withVersion()->create();
        $file->delete();
        $assignment->forceFill(['status' => 'ditutup', 'closed_at' => now()])->save();
        $folder->forceFill(['is_locked' => true])->save();
        $file->setRelation('folder', $folder->fresh());
        $this->travel(30)->days();

        foreach ([$this->dewanPengawas(), User::factory()->withRole(RoleSlug::KepalaSpi)->create()] as $user) {
            $this->assertFalse($user->can('restore', $file));
            $this->assertFalse($user->can('forceDelete', $file));
        }
    }

    public function test_dewan_pengawas_purges_only_after_thirty_days_in_the_trash(): void
    {
        $this->freezeSecond();
        $file = File::factory()->for(Folder::factory()->create())->withVersion()->create();
        $file->delete();
        $dewanPengawas = $this->dewanPengawas();

        $this->travel(30)->days();
        $this->travel(-1)->second();
        $this->assertFalse($file->isReadyForPurge());
        $this->assertFalse($dewanPengawas->can('forceDelete', $file));
        $this->assertTrue($dewanPengawas->can('restore', $file));

        $this->travel(1)->second();
        $this->assertTrue($file->isReadyForPurge());
        $this->assertTrue($dewanPengawas->can('forceDelete', $file));
    }

    public function test_active_file_cannot_be_restored_or_purged(): void
    {
        $file = $this->fileIn(Folder::factory()->create());

        $this->assertFalse($this->dewanPengawas()->can('restore', $file));
        $this->assertFalse($this->dewanPengawas()->can('forceDelete', $file));
    }

    public function test_others_files_are_deleted_only_through_a_request_by_kepala_spi_or_the_assigned_auditor(): void
    {
        $uploader = $this->auditor();
        $colleague = $this->auditor();
        $assignment = Assignment::factory()->withAuditor($uploader)->withAuditor($colleague)->create();
        $file = File::factory()->for(Folder::factory()->for($assignment))->withVersion(versionAttributes: ['uploaded_by' => $uploader->id])->create(['created_by' => $uploader->id]);
        $headOfSpi = User::factory()->withRole(RoleSlug::KepalaSpi)->create();

        $this->assertTrue($uploader->can('delete', $file));
        $this->assertFalse($uploader->can('requestDeletion', $file));
        $this->assertFalse($colleague->can('delete', $file));
        $this->assertTrue($colleague->can('requestDeletion', $file));
        $this->assertTrue($headOfSpi->can('requestDeletion', $file));
        $this->assertFalse($this->auditor()->can('requestDeletion', $file));
        $this->assertFalse($this->dewanPengawas()->can('requestDeletion', $file));
    }
}
