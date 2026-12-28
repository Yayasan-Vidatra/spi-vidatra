<?php

namespace Tests\Feature\Database;

use App\Enums\ApprovalStatus;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Enums\ScanStatus;
use App\Enums\ShareStatus;
use App\Models\ApprovalRequest;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\Folder;
use App\Models\RequestItem;
use App\Models\Share;
use App\Models\Unit;
use App\Models\User;
use App\Services\AuditChainVerifier;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithFiles;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Penggabungan unit YYS ke PH (US-61): semua rujukan pindah tanpa ada yang hilang, kode dan nama lama tetap, dan
 * berbagi Rahasia yang penerimanya bertambah dicabut.
 */
class MergeFoundationUnitTest extends TestCase
{
    use AssertsAuditLog;
    use InteractsWithFiles;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private const string MergedName = 'Pelaksana Harian (Yayasan)';

    /**
     * Migrasi ini berjalan sebelum permintaan dokumen punya bidang, jadi data buatan factory dikembalikan ke bentuk itu.
     */
    private function runMigration(): void
    {
        DB::table('document_request_division')->delete();
        DB::table('folders')->update(['unit_division_id' => null]);
        DB::table('request_items')->update(['unit_division_id' => null]);
        (require database_path('migrations/2026_12_23_050737_merge_foundation_unit_into_daily_executive_unit.php'))->up();
    }

    private function target(): Unit
    {
        $unit = Unit::query()->where('code', 'PH')->sole();
        $unit->update(['name' => 'Pelaksana Harian']);

        return $unit;
    }

    private function foundation(): Unit
    {
        return Unit::factory()->create(['code' => 'YYS', 'name' => 'Yayasan']);
    }

    private function picOf(Unit $unit): User
    {
        return User::factory()->picOf($unit)->withTwoFactor()->acceptedConfidentiality()->create();
    }

    private function assertChainIsIntact(): void
    {
        $this->assertTrue(app(AuditChainVerifier::class)->verify()['is_valid']);
    }

    public function test_moves_every_reference_and_keeps_old_codes_names_and_log_rows(): void
    {
        $target = $this->target();
        $foundation = $this->foundation();
        $pic = $this->picOf($foundation);
        $assignment = Assignment::factory()->create(['unit_id' => $foundation->id, 'code' => '2026-03-YYS-Kas']);
        $documentRequest = DocumentRequest::factory()->forAssignment($assignment)->create();
        $documentRequest->folder->forceFill(['name' => 'Permintaan 01 - YYS'])->save();
        $share = Share::factory()->of(Folder::factory()->for($assignment)->create())->toUnit($foundation)->create();
        $pending = ApprovalRequest::factory()->roleChange([RoleSlug::PicUnit], unitId: $foundation->id)->create();
        $decided = ApprovalRequest::factory()->roleChange([RoleSlug::PicUnit], unitId: $foundation->id)->create(['status' => ApprovalStatus::Disetujui]);
        $otherUnitId = Unit::query()->where('code', 'SMP')->value('id');
        $unrelated = ApprovalRequest::factory()->roleChange([RoleSlug::PicUnit], unitId: $otherUnitId)->create();
        $withoutUnit = ApprovalRequest::factory()->roleChange([RoleSlug::AuditorSpi])->create();
        app(AuditLogger::class)->record(AuditAction::AssignmentCreated, $assignment, ['code' => $assignment->code, 'unit' => 'YYS']);
        $previousLogs = DB::table('audit_logs')->orderBy('id')->get()->toArray();

        $this->runMigration();

        $this->assertSame(['SD', 'SMP', 'SMA', 'PH'], Unit::query()->orderBy('id')->pluck('code')->all());
        $this->assertSame(self::MergedName, $target->fresh()->name);
        $this->assertSame($target->id, $pic->fresh()->unit_id);
        $this->assertSame($target->id, $assignment->fresh()->unit_id);
        $this->assertSame($target->id, $documentRequest->fresh()->unit_id);
        $this->assertSame($target->id, $share->fresh()->recipient_unit_id);
        $this->assertSame(ShareStatus::Aktif, $share->fresh()->status);
        $this->assertSame($target->id, $pending->fresh()->payload['unit_id']);
        $this->assertSame(ApprovalStatus::Menunggu, $pending->fresh()->status);
        $this->assertSame('PIC Unit, unit '.self::MergedName, $decided->fresh()->newRolesLabel());
        $this->assertSame($otherUnitId, $unrelated->fresh()->payload['unit_id']);
        $this->assertNull($withoutUnit->fresh()->payload['unit_id']);
        $this->assertSame('2026-03-YYS-Kas', $assignment->fresh()->code);
        $this->assertSame('Permintaan 01 - YYS', $documentRequest->folder->fresh()->name);
        $this->assertEquals($previousLogs, DB::table('audit_logs')->orderBy('id')->limit(count($previousLogs))->get()->toArray());
        $this->assertAuditLogged(AuditAction::UnitMerged, $target, [
            'code' => 'PH',
            'merged_code' => 'YYS',
            'merged_name' => 'Yayasan',
            'from' => 'Pelaksana Harian',
            'to' => self::MergedName,
            'moved_users' => 1,
            'moved_assignments' => 1,
            'moved_document_requests' => 1,
            'moved_shares' => 1,
            'moved_approval_requests' => 2,
            'revoked_confidential_shares' => 0,
        ]);
        $this->assertChainIsIntact();
    }

    public function test_pic_of_the_merged_unit_still_opens_and_uploads_to_the_old_request(): void
    {
        Queue::fake();
        $this->fakeFileDisk();
        $this->target();
        $foundation = $this->foundation();
        $pic = $this->picOf($foundation);
        $documentRequest = DocumentRequest::factory()->create(['unit_id' => $foundation->id]);
        $item = RequestItem::factory()->for($documentRequest)->create();

        $this->runMigration();

        $documentRequest->divisions()->attach($documentRequest->fresh()->unit->headDivision);
        $this->assertTrue($pic->fresh()->can('view', $documentRequest->fresh()));
        $this->assertTrue($pic->fresh()->can('upload', $item->fresh()));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function widenedDirections(): array
    {
        return [
            'share to YYS while PH has a PIC' => ['YYS', 'PH'],
            'share to PH while YYS has a PIC' => ['PH', 'YYS'],
        ];
    }

    #[DataProvider('widenedDirections')]
    public function test_revokes_a_running_confidential_share_whose_recipients_grow(string $recipientCode, string $otherCode): void
    {
        $target = $this->target();
        $units = ['PH' => $target, 'YYS' => $this->foundation()];
        $this->picOf($units[$otherCode]);
        $sharer = $this->userWithRole(RoleSlug::KepalaSpi);
        $folder = Folder::factory()->confidential()->create(['name' => 'Investigasi']);
        $confidential = Share::factory()->of($folder)->toUnit($units[$recipientCode])->for($sharer, 'sharer')->create();
        $ordinary = Share::factory()->toUnit($units[$recipientCode])->create();
        $pending = Share::factory()->of($folder)->toUnit($units[$recipientCode])->pending()->create();

        $this->runMigration();

        $this->assertSame(ShareStatus::Dicabut, $confidential->fresh()->status);
        $this->assertSame(ShareStatus::Aktif, $ordinary->fresh()->status);
        $this->assertSame(ShareStatus::Menunggu, $pending->fresh()->status);
        $this->assertSame([$target->id], Share::query()->distinct()->pluck('recipient_unit_id')->all());

        $log = $this->assertAuditLogged(AuditAction::ShareRevoked, $confidential);
        $this->assertStringContainsString('penerimanya bertambah', $log->properties['reason']);
        $this->assertSame(1, $this->assertAuditLogged(AuditAction::UnitMerged, $target)->properties['revoked_confidential_shares']);

        $notification = $sharer->notifications()->sole();
        $this->assertSame($confidential->id, $notification->data['share_id']);
        $this->assertStringContainsString('folder Investigasi', $notification->data['message']);
        $this->assertStringContainsString('Bagikan lagi', $notification->data['message']);
        $this->assertDatabaseEmpty('jobs');
        $this->assertChainIsIntact();
    }

    public function test_keeps_confidential_shares_whose_recipients_do_not_grow(): void
    {
        $target = $this->target();
        $foundation = $this->foundation();
        $this->picOf($foundation);
        User::factory()->picOf($target)->inactive()->create();
        $folder = Folder::factory()->confidential()->create();
        $running = Share::factory()->of($folder)->toUnit($foundation)->create();
        $expired = Share::factory()->of($folder)->toUnit($target)->expiresOn('2026-01-01')->create();

        $this->runMigration();

        $this->assertSame(ShareStatus::Aktif, $running->fresh()->status);
        $this->assertSame(ShareStatus::Aktif, $expired->fresh()->status);
        $this->assertSame(0, $this->assertAuditLogged(AuditAction::UnitMerged, $target)->properties['revoked_confidential_shares']);
    }

    public function test_revokes_a_share_of_a_confidential_file_that_is_in_the_trash(): void
    {
        $this->fakeFileDisk();
        $this->picOf($this->target());
        $file = $this->storedFile(Folder::factory()->confidential()->create(), User::factory()->create(), ScanStatus::Bersih);
        $share = Share::factory()->of($file)->toUnit($this->foundation())->create();
        File::query()->findOrFail($file->id)->delete();

        $this->runMigration();

        $this->assertSame(ShareStatus::Dicabut, $share->fresh()->status);
    }

    public function test_changes_nothing_when_there_are_no_units(): void
    {
        Unit::query()->delete();
        $logCount = AuditLog::query()->count();

        $this->runMigration();

        $this->assertDatabaseEmpty('units');
        $this->assertSame($logCount, AuditLog::query()->count());
    }

    public function test_only_renames_the_target_when_the_foundation_unit_is_already_gone(): void
    {
        $target = $this->target();

        $this->runMigration();
        $this->runMigration();

        $this->assertSame(self::MergedName, $target->fresh()->name);
        $this->assertAuditLogged(AuditAction::UnitUpdated, $target, ['code' => 'PH', 'from' => 'Pelaksana Harian', 'to' => self::MergedName]);
        $this->assertFalse(AuditLog::query()->where('action', AuditAction::UnitMerged)->exists());
    }

    public function test_keeps_a_target_name_that_was_changed_in_the_panel(): void
    {
        $this->target()->update(['name' => 'Pengurus Harian']);

        $this->runMigration();

        $this->assertSame('Pengurus Harian', Unit::query()->where('code', 'PH')->value('name'));
    }

    public function test_turns_the_foundation_unit_into_the_target_when_the_target_does_not_exist(): void
    {
        $this->target()->delete();
        $foundation = $this->foundation();
        $assignment = Assignment::factory()->create(['unit_id' => $foundation->id, 'code' => '2026-03-YYS-Kas']);

        $this->runMigration();

        $this->assertSame(['PH', self::MergedName], [$foundation->fresh()->code, $foundation->fresh()->name]);
        $this->assertSame($foundation->id, $assignment->fresh()->unit_id);
        $this->assertSame('2026-03-YYS-Kas', $assignment->fresh()->code);
        $this->assertAuditLogged(AuditAction::UnitUpdated, $foundation, ['code' => 'PH', 'previous_code' => 'YYS', 'from' => 'Yayasan', 'to' => self::MergedName]);
        $this->assertFalse(AuditLog::query()->where('action', AuditAction::UnitMerged)->exists());
        $this->assertChainIsIntact();
    }
}
