<?php

namespace Tests\Feature\Http\Controllers;

use App\Actions\CreateAssignment;
use App\Enums\AuditAction;
use App\Enums\Classification;
use App\Enums\EscalationType;
use App\Enums\FolderPurpose;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Enums\SharePermission;
use App\Models\Assignment;
use App\Models\AssignmentMember;
use App\Models\Escalation;
use App\Models\File;
use App\Models\FileLink;
use App\Models\FileVersion;
use App\Models\Folder;
use App\Models\FollowUp;
use App\Models\Share;
use App\Models\User;
use App\Services\Reports\AssignmentReport;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\BuildsRequestBatches;
use Tests\Concerns\InteractsWithRoles;
use Tests\Concerns\ReadsReports;
use Tests\TestCase;

/**
 * H-19 laporan penugasan (US-59, US-60).
 */
class AssignmentReportControllerTest extends TestCase
{
    use AssertsAuditLog;
    use BuildsRequestBatches;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;
    use ReadsReports;

    private User $headOfSpi;

    private User $auditor;

    private Assignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-01 02:00:00');
        config(['peran.pengurus_baca_permintaan' => true, 'peran.auditor_lihat_semua_permintaan' => true]);
        $this->headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $this->auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->assignment = app(CreateAssignment::class)->handle($this->headOfSpi, [
            'title' => 'Audit Kas',
            'year' => 2027,
            'unit_id' => $this->unit('SMP')->id,
            'start_date' => '2027-02-01',
            'end_date' => null,
            'team_lead_id' => $this->auditor->id,
            'auditor_ids' => [$this->auditor->id],
        ])->fresh();
    }

    private function folder(string $name): Folder
    {
        return $this->assignment->folders()->where('name', $name)->sole();
    }

    private function file(Folder $folder, string $name, Classification $classification = Classification::Internal): File
    {
        return File::factory()->for($folder)->withVersion()->create(['original_name' => $name, 'classification' => $classification, 'created_by' => $this->auditor->id]);
    }

    /**
     * Dokumen unit yang Diterima, ditautkan ke folder penugasan.
     */
    private function linkedDocument(Folder $folder, string $name, string $unit = 'SMP', Classification $classification = Classification::Internal): FileLink
    {
        $batch = $this->requestBatch($this->headOfSpi, [$unit => ['Bendahara']], assignment: $this->assignment);
        $file = $this->freeUpload($this->divisionFolder($this->room($batch, $unit), 'Bendahara'), $this->picOf($unit, 'Bendahara'), "{$name}.pdf");
        $file->forceFill(['classification' => $classification])->save();
        $file->requestItem->forceFill(['status' => RequestItemStatus::Diterima, 'accepted_version_id' => $file->current_version_id])->save();

        return FileLink::factory()->create(['folder_id' => $folder->id, 'file_id' => $file->id, 'created_by' => $this->auditor->id]);
    }

    public function test_report_matches_the_data_of_the_assignment(): void
    {
        $workingPapers = $this->folder('03 Kertas Kerja');
        $subfolder = Folder::factory()->childOf($workingPapers)->create(['name' => 'KKA Kas']);
        $this->file($subfolder, 'KKA-01.xlsx');
        $link = $this->linkedDocument($workingPapers, 'Buku besar');
        $newVersion = FileVersion::factory()->for($link->file)->create(['version_number' => 2]);
        $link->file->requestItem->forceFill(['accepted_version_id' => $newVersion->id])->save();
        $this->file($this->folder('06 Daftar Keluaran Audit'), 'Daftar keluaran.xlsx');
        $this->file(Folder::factory()->childOf($this->folder('07 Laporan'))->create(['name' => 'Final']), 'LHA final.pdf');
        $this->file($workingPapers, 'Dibuang.pdf')->delete();
        FollowUp::factory()->for($this->assignment)->create(['delivered_on' => '2027-01-10', 'due_on' => '2027-02-09', 'completed_on' => '2027-02-08']);
        $late = FollowUp::factory()->for($this->assignment)->create(['title' => 'Kas kecil', 'delivered_on' => '2027-01-20', 'due_on' => '2027-02-19']);
        Escalation::factory()->create(['type' => EscalationType::TindakLanjut, 'subject_type' => $late->getMorphClass(), 'subject_id' => $late->id]);

        $report = $this->report(route('penugasan.laporan', $this->assignment), $this->headOfSpi);

        $this->assertSame($this->assignment->code, $report['title']);
        $this->assertSame(
            ['Kode' => $this->assignment->code, 'Judul' => 'Audit Kas', 'Unit' => 'SMP YPVDP', 'Tahun' => '2027', 'Status' => 'Aktif', 'Mulai' => '1 Februari 2027', 'Ketua tim' => $this->auditor->name],
            $this->facts($report),
        );
        $this->assertSame(['Berkas' => '3', 'Tautan dokumen unit' => '1', 'Permintaan terkait' => '1', 'Tindak lanjut selesai' => '1 dari 2'], $this->totals($report));
        $this->assertNull($report['totals_note']);
        $this->assertSame([[$this->auditor->name, 'Ketua tim', 'Tidak']], $this->rows($report, 'Tim'));

        $this->assertSame(['03 Kertas Kerja', '03 Kertas Kerja / KKA Kas', null], $this->tableTitles($report, 'Berkas dan tautan per folder'));
        $this->assertSame(
            [['Buku besar | SMP YPVDP · Bendahara | Ada versi 2 yang lebih baru', 'Tautan', '1', "1 Maret 2027 | {$this->auditor->name}"]],
            $this->rows($report, 'Berkas dan tautan per folder', '03 Kertas Kerja'),
        );
        $this->assertSame([['KKA-01.xlsx', 'Berkas', '1', "1 Maret 2027 | {$this->auditor->name}"]], $this->rows($report, 'Berkas dan tautan per folder', '03 Kertas Kerja / KKA Kas'));
        $this->assertStringContainsString('Folder yang masih kosong: 01 Perencanaan; 04 Bukti Unit;', $this->text($report));

        $this->assertSame(['06 Daftar Keluaran Audit', '07 Laporan', '07 Laporan / Final'], $this->tableTitles($report, 'Keluaran audit dan laporan'));
        $this->assertSame('LHA final.pdf', $this->rows($report, 'Keluaran audit dan laporan', '07 Laporan / Final')[0][0]);
        $this->assertSame([['Pemeriksaan kas', '8 Maret 2027', 'Terbuka', '0 dari 1', '0 dari 0']], $this->rows($report, 'Permintaan dokumen terkait'));
        $this->assertSame([
            ['Rencana aksi atas LHA final', '10 Januari 2027', '9 Februari 2027', 'Selesai 8 Februari 2027', '-'],
            ['Rencana aksi atas LHA final: Kas kecil', '20 Januari 2027', '19 Februari 2027', 'Lewat 10 hari', 'Diteruskan'],
        ], $this->rows($report, 'Tindak lanjut'));
        $this->assertStringNotContainsString('Dibuang.pdf', $this->text($report));
    }

    /**
     * Penugasan yang ditutup sebelum r3 tetap 7 folder; laporannya menyebut folder 06 tidak ada dan membaca Laporan dari
     * kegunaannya, bukan nomornya.
     */
    public function test_closed_assignment_without_the_output_folder_still_has_a_report(): void
    {
        Folder::query()->whereKey($this->folder('06 Daftar Keluaran Audit')->id)->delete();
        $reports = $this->folder('07 Laporan');
        $reports->forceFill(['name' => '06 Hasil'])->save();
        $this->file($reports, 'LHA lama.pdf');
        $this->assignment->forceFill(['status' => 'ditutup', 'closed_at' => '2027-02-20 16:30:00', 'closed_by' => $this->headOfSpi->id])->save();

        $report = $this->report(route('penugasan.laporan', $this->assignment), $this->auditor);

        $this->assertSame('Ditutup 21 Februari 2027', $this->facts($report)['Status']);
        $this->assertSame('LHA lama.pdf', $this->rows($report, 'Keluaran audit dan laporan', '06 Hasil')[0][0]);
        $this->assertStringContainsString('Penugasan ini tidak memiliki folder Daftar Keluaran Audit.', $this->text($report));
    }

    /**
     * @return array<string, array{RoleSlug, int, int}>
     */
    public static function accessByRole(): array
    {
        return [
            'kepala spi' => [RoleSlug::KepalaSpi, 200, 200],
            'dewan pengawas' => [RoleSlug::DewanPengawas, 200, 200],
            'auditor di luar penugasan' => [RoleSlug::AuditorSpi, 403, 403],
            'pengurus yayasan' => [RoleSlug::PengurusYayasan, 200, 403],
            'super admin' => [RoleSlug::SuperAdmin, 403, 403],
            'peninjau tamu' => [RoleSlug::PeninjauTamu, 403, 403],
        ];
    }

    #[DataProvider('accessByRole')]
    public function test_access_follows_the_role(RoleSlug $roleSlug, int $viewStatus, int $exportStatus): void
    {
        $user = $this->userWithRole($roleSlug);

        $view = $this->actingAsVerified($user)->get(route('penugasan.laporan', $this->assignment))->assertStatus($viewStatus);
        $this->get(route('penugasan.laporan.pdf', $this->assignment))->assertStatus($exportStatus);

        if ($viewStatus === 200) {
            $view->assertInertia(fn (AssertableInertia $page) => $page->where('watermark', $exportStatus === 200 ? null : "{$user->name} · {$user->email} · 01-03-2027 10:00 WITA"));
        }
    }

    public function test_assigned_auditor_exports_but_units_and_share_recipients_do_not(): void
    {
        $this->actingAsVerified($this->auditor)->get(route('penugasan.laporan', $this->assignment))->assertOk();
        $this->get(route('penugasan.laporan.pdf', $this->assignment))->assertOk();

        $recipient = $this->userWithRole(RoleSlug::AuditorSpi);
        Share::factory()->of($this->folder('03 Kertas Kerja'))->toUser($recipient)->permission(SharePermission::Baca)->create();
        $this->actingAsVerified($recipient)->get(route('penugasan.show', $this->assignment))->assertOk();
        $this->get(route('penugasan.laporan', $this->assignment))->assertForbidden();
        $this->get(route('penugasan.laporan.pdf', $this->assignment))->assertForbidden();
        $this->actingAsVerified($this->picOf('SMP'))->get(route('penugasan.laporan', $this->assignment))->assertForbidden();
    }

    /**
     * Peran aktif Auditor SPI (US-56) juga membatasi laporan.
     */
    public function test_report_follows_the_role_in_use(): void
    {
        $user = $this->internalAuditor();

        $this->actingAsRole($user, RoleSlug::KepalaSpi)->get(route('penugasan.laporan', $this->assignment))->assertOk();
        $this->actingAsRole($user, RoleSlug::AuditorSpi)->get(route('penugasan.laporan', $this->assignment))->assertForbidden();
    }

    public function test_list_of_assignment_reports_is_only_for_pengurus_while_the_setting_is_on(): void
    {
        $pengurus = $this->userWithRole(RoleSlug::PengurusYayasan);

        $this->actingAsVerified($pengurus)->get(route('laporan.penugasan.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Laporan/Penugasan')
            ->where('auth.can.viewAssignmentReports', true)
            ->where('auth.can.viewAssignments', false)
            ->has('assignments', 1)
            ->where('assignments.0.code', $this->assignment->code));
        $this->actingAsVerified($this->headOfSpi)->get(route('laporan.penugasan.index'))->assertForbidden();

        config(['peran.pengurus_baca_permintaan' => false]);
        $this->actingAsVerified($pengurus)->get(route('laporan.penugasan.index'))->assertForbidden();
        $this->get(route('penugasan.laporan', $this->assignment))->assertForbidden();
        $this->get(route('dasbor'))->assertInertia(fn (AssertableInertia $page) => $page->where('auth.can.viewAssignmentReports', false));
    }

    /**
     * Folder Rahasia, subfoldernya, berkas berlabel Rahasia, dan tautan ke dokumen Rahasia: hanya jumlahnya.
     */
    public function test_confidential_contents_are_only_counted_for_readers_without_access(): void
    {
        $evidence = $this->folder('04 Bukti Unit');
        $this->file($evidence, 'Bukti biasa.pdf');
        $this->file($evidence, 'Berkas tertutup.pdf', Classification::Rahasia);
        $this->linkedDocument($evidence, 'Tautan terbuka');
        $this->linkedDocument($evidence, 'Tautan tertutup', 'SD', Classification::Rahasia);
        $secretFolder = Folder::factory()->childOf($this->folder('05 Temuan dan Tanggapan'))->confidential()->create(['name' => 'Investigasi X']);
        $this->file(Folder::factory()->childOf($secretFolder)->create(['name' => 'Wawancara Y']), 'Isi folder tertutup.pdf');
        $this->folder('07 Laporan')->forceFill(['classification' => Classification::Rahasia])->save();
        $this->file($this->folder('07 Laporan'), 'LHA tertutup.pdf');
        $trusted = $this->userWithRole(RoleSlug::AuditorSpi);
        AssignmentMember::factory()->create(['assignment_id' => $this->assignment->id, 'user_id' => $trusted->id, 'can_access_confidential' => true]);
        $url = route('penugasan.laporan', $this->assignment);
        $secrets = ['Berkas tertutup', 'Tautan tertutup', 'Investigasi X', 'Wawancara Y', 'Isi folder tertutup', 'LHA tertutup'];

        foreach ([$this->headOfSpi, $trusted, $this->userWithRole(RoleSlug::DewanPengawas)] as $reader) {
            $report = $this->report($url, $reader);
            $this->assertTrue($report['has_confidential']);
            $this->assertNull($report['totals_note']);
            foreach ($secrets as $secret) {
                $this->assertStringContainsString($secret, $this->text($report));
            }
        }

        foreach ([$this->auditor, $this->userWithRole(RoleSlug::PengurusYayasan)] as $reader) {
            $report = $this->report($url, $reader);
            $text = $this->text($report);

            $this->assertFalse($report['has_confidential']);
            $this->assertSame('4', $this->totals($report)['Berkas']);
            $this->assertSame('2', $this->totals($report)['Tautan dokumen unit']);
            $this->assertStringContainsString('termasuk 4 berkas atau tautan', $report['totals_note']);
            $this->assertStringContainsString('1 berkas Rahasia tidak ditampilkan.', $text);
            $this->assertStringContainsString('1 tautan ke dokumen yang tidak boleh Anda buka tidak ditampilkan.', $text);
            $this->assertStringContainsString('Folder Laporan Rahasia, jadi isinya tidak ditampilkan.', $text);
            $this->assertStringContainsString('Bukti biasa.pdf', $text);
            $this->assertStringContainsString('Tautan terbuka', $text);
            foreach ($secrets as $secret) {
                $this->assertStringNotContainsString($secret, $text);
            }
        }
    }

    /**
     * Permintaan yang seluruh ruangnya Rahasia tidak bisa dibuka Pengurus Yayasan, jadi namanya tidak disebut.
     */
    public function test_pengurus_only_sees_the_number_of_confidential_requests(): void
    {
        $this->assignment->standardFolder(FolderPurpose::PermintaanDokumen)->forceFill(['classification' => Classification::Rahasia])->save();
        $batch = $this->requestBatch($this->headOfSpi, ['SMP' => ['Bendahara']], assignment: $this->assignment->fresh());
        $url = route('penugasan.laporan', $this->assignment);

        $report = $this->report($url, $this->userWithRole(RoleSlug::PengurusYayasan));
        $this->assertSame([], $this->rows($report, 'Permintaan dokumen terkait'));
        $this->assertStringContainsString('1 permintaan Rahasia tidak ditampilkan.', $this->text($report));
        $this->assertStringNotContainsString($batch->name, $this->text($report));
        $this->assertStringNotContainsString('Akses Rahasia', $this->text($report));
        $this->assertCount(1, $this->rows($this->report($url, $this->auditor), 'Permintaan dokumen terkait'));
    }

    public function test_opening_and_exporting_are_logged_under_the_assignment(): void
    {
        $this->actingAsVerified($this->auditor)->get(route('penugasan.laporan', $this->assignment));
        $response = $this->get(route('penugasan.laporan.pdf', $this->assignment));

        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $viewed = $this->assertAuditLogged(AuditAction::AssignmentReportViewed, $this->assignment, ['code' => $this->assignment->code], $this->auditor);
        $this->assertAuditLogged(AuditAction::AssignmentReportExported, $this->assignment, ['code' => $this->assignment->code], $this->auditor);
        $this->assertSame($this->assignment->id, $viewed->assignment_id);
    }

    public function test_query_count_does_not_grow_with_the_number_of_files_and_links(): void
    {
        $count = function (int $files): int {
            for ($number = 0; $number < $files; $number++) {
                $this->file($this->folder('03 Kertas Kerja'), "Berkas {$files}-{$number}.pdf");
            }
            $assignment = Assignment::query()->findOrFail($this->assignment->id);
            $reader = $this->auditor->fresh()->load(['roles', 'divisions']);
            DB::enableQueryLog();
            DB::flushQueryLog();
            app(AssignmentReport::class)->build($assignment, $reader);

            return tap(count(DB::getQueryLog()), fn () => DB::disableQueryLog());
        };
        $this->linkedDocument($this->folder('04 Bukti Unit'), 'Satu');
        $first = $count(1);

        $this->assertSame($first, $count(6));
    }
}
