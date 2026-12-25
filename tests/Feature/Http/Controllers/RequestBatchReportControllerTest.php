<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\Classification;
use App\Enums\EscalationStatus;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\Escalation;
use App\Models\FileVersion;
use App\Models\RequestBatch;
use App\Models\RequestItem;
use App\Models\User;
use App\Services\AuditChainVerifier;
use App\Services\Reports\ReportPdf;
use App\Services\Reports\RequestBatchReport;
use Illuminate\Database\Eloquent\Factories\Sequence;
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
 * H-19 laporan permintaan dokumen (US-58, US-60).
 */
class RequestBatchReportControllerTest extends TestCase
{
    use AssertsAuditLog;
    use BuildsRequestBatches;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;
    use ReadsReports;

    private User $headOfSpi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-01 02:00:00');
        config(['peran.pengurus_baca_permintaan' => true, 'peran.auditor_lihat_semua_permintaan' => true]);
        $this->headOfSpi = $this->userWithRole(RoleSlug::KepalaSpi);
    }

    /**
     * Unggahan ke satu dokumen yang diminta, dengan sejumlah versi oleh PIC itu.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function upload(DocumentRequest $room, string $name, User $pic, RequestItemStatus $status, int $versions = 1, array $attributes = []): RequestItem
    {
        $item = $room->requestedItems()->where('name', $name)->sole();
        $file = $this->freeUpload($this->divisionFolder($room, $item->division->name), $pic, "{$name}.pdf");
        $file->requestItem()->delete();

        for ($number = 2; $number <= $versions; $number++) {
            $version = FileVersion::factory()->for($file)->create(['version_number' => $number, 'uploaded_by' => $pic->id]);
            $file->forceFill(['current_version_id' => $version->id])->save();
        }

        $item->forceFill(['file_id' => $file->id, 'status' => $status, 'submitted_at' => now(), ...$attributes])->save();

        return $item;
    }

    public function test_report_matches_the_data_of_every_unit(): void
    {
        $assignment = Assignment::factory()->create(['code' => '2027-01-SMP-Audit Kas']);
        $batch = $this->requestBatch($this->headOfSpi, ['SMP' => ['Bendahara', 'Sarpras'], 'SD' => ['Bendahara', 'Sarpras']], ['Laporan kas' => 'Bendahara', 'Rekening koran' => 'Bendahara', 'Daftar aset' => 'Sarpras'], $assignment, '2027-03-05');
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $smpPic = $this->picOf('SMP', 'Bendahara');
        $sdPic = $this->picOf('SD', 'Sarpras');
        $smp = $this->room($batch, 'SMP');
        $sd = $this->room($batch, 'SD');
        $this->upload($smp, 'Laporan kas', $smpPic, RequestItemStatus::Diterima, versions: 3, attributes: ['reviewed_by' => $auditor->id, 'reviewed_at' => now()]);
        $this->travelTo('2027-03-08 02:00:00');
        $this->upload($sd, 'Daftar aset', $sdPic, RequestItemStatus::Diunggah);
        $this->freeUpload($this->divisionFolder($smp, 'Bendahara'), $smpPic, 'Nota tambahan.pdf');
        $overdue = $smp->requestedItems()->where('name', 'Rekening koran')->sole();
        Escalation::factory()->create(['subject_id' => $overdue->id, 'charter_deadline' => '2027-03-19']);

        $report = $this->report(route('permintaan-dokumen.laporan', $batch), $this->headOfSpi);

        $this->assertSame($batch->name, $report['title']);
        $this->assertSame('2027-01-SMP-Audit Kas', $this->facts($report)['Penugasan terkait']);
        $this->assertSame('5 Maret 2027 (sudah lewat)', $this->facts($report)['Tenggat']);
        $this->assertSame("1 Maret 2027 oleh {$this->headOfSpi->name}", $this->facts($report)['Dibuat']);
        $this->assertSame('0 dari 2', $this->facts($report)['Unit yang selesai']);
        $this->assertSame(
            ['Diminta' => '6', 'Diterima' => '1', 'Menunggu diperiksa' => '2', 'Perlu perbaikan' => '0', 'Belum diunggah' => '4', 'Terlambat' => '4', 'Di luar daftar' => '1'],
            $this->totals($report),
        );
        $this->assertNull($report['totals_note']);
        $this->assertSame(['SD YPVDP', 'SMP YPVDP'], $this->tableTitles($report, 'Dokumen per unit'));

        $rows = $this->rows($report, 'Dokumen per unit', 'SMP YPVDP');
        $this->assertSame(['Laporan kas', 'Bendahara', 'Diterima', '3', "1 Maret 2027 | {$smpPic->name}", "1 Maret 2027 | {$auditor->name}"], $rows[0]);
        $this->assertSame(['Rekening koran', 'Bendahara', 'Menunggu | Terlambat', '-', '-', '-'], $rows[1]);
        $this->assertSame('Nota tambahan.pdf | Di luar daftar permintaan', $rows[2][0]);
        $this->assertSame("8 Maret 2027 | {$sdPic->name} | Diunggah terlambat", $this->rows($report, 'Dokumen per unit', 'SD YPVDP')[2][4]);

        $late = collect($this->rows($report, 'Keterlambatan'));
        // Empat belum diunggah, dan dua diunggah sesudah tenggat.
        $this->assertCount(6, $late);
        $this->assertSame(['Rekening koran', 'SMP YPVDP | Bendahara', '5 Maret 2027', 'Belum diunggah, lewat 3 hari'], $late->first(fn (array $row): bool => $row[0] === 'Rekening koran' && str_starts_with($row[1], 'SMP')));
        $this->assertSame('Diunggah 3 hari setelah tenggat', $late->first(fn (array $row): bool => $row[0] === 'Daftar aset' && str_starts_with($row[1], 'SD'))[3]);
        $this->assertSame([['Rekening koran', 'SMP YPVDP', '8 Maret 2027 | Batas Piagam 19 Maret 2027', 'Diteruskan']], $this->rows($report, 'Eskalasi ke Dewan Pengawas'));

        $people = collect($this->rows($report, 'Orang yang terlibat'))->pluck(1, 0);
        $this->assertSame('Membuat permintaan', $people[$this->headOfSpi->name]);
        $this->assertSame('PIC Bendahara, SMP YPVDP; Mengunggah 2 dokumen', $people[$smpPic->name]);
        $this->assertSame('PIC Sarpras, SD YPVDP; Mengunggah 1 dokumen', $people[$sdPic->name]);
        $this->assertSame('Memeriksa 1 dokumen', $people[$auditor->name]);
    }

    public function test_late_units_without_a_document_list_and_finished_escalations_are_listed(): void
    {
        $batch = $this->requestBatch($this->headOfSpi, ['SMP' => ['Bendahara']], dueDate: '2027-03-05');
        $room = $this->room($batch);
        Escalation::factory()->resolved()->create(['subject_type' => $room->getMorphClass(), 'subject_id' => $room->id, 'status' => EscalationStatus::Selesai]);
        $this->travelTo('2027-03-07 20:00:00');

        $report = $this->report(route('permintaan-dokumen.laporan', $batch), $this->headOfSpi);

        // 20.00 UTC sudah tanggal 8 di WITA.
        $this->assertSame([['Seluruh unit | Tanpa daftar dokumen', 'SMP YPVDP', '5 Maret 2027', 'Belum ditandai selesai, lewat 3 hari']], $this->rows($report, 'Keterlambatan'));
        $this->assertSame('Selesai 1 Maret 2027', $this->rows($report, 'Eskalasi ke Dewan Pengawas')[0][3]);
    }

    /**
     * Setiap baris "Lihat laporan permintaan" di PRD r3 Bagian 5, termasuk yang jawabannya Tidak.
     *
     * @return array<string, array{RoleSlug, bool, bool}>
     */
    public static function accessByRole(): array
    {
        return [
            'kepala spi' => [RoleSlug::KepalaSpi, true, true],
            'auditor spi' => [RoleSlug::AuditorSpi, true, true],
            'dewan pengawas' => [RoleSlug::DewanPengawas, true, true],
            'pengurus yayasan' => [RoleSlug::PengurusYayasan, true, false],
            'super admin' => [RoleSlug::SuperAdmin, false, false],
            'peninjau tamu' => [RoleSlug::PeninjauTamu, false, false],
        ];
    }

    #[DataProvider('accessByRole')]
    public function test_access_follows_the_role(RoleSlug $roleSlug, bool $canView, bool $canExport): void
    {
        $batch = $this->requestBatch($this->headOfSpi, ['SMP' => ['Bendahara']], ['Laporan kas' => 'Bendahara']);
        $user = $this->userWithRole($roleSlug);

        $view = $this->actingAsVerified($user)->get(route('permintaan-dokumen.laporan', $batch))->assertStatus($canView ? 200 : 404);
        $this->get(route('permintaan-dokumen.laporan.pdf', $batch))->assertStatus($canExport ? 200 : 404);

        if ($canView) {
            $view->assertInertia(fn (AssertableInertia $page) => $page
                ->where('exportUrl', $canExport ? route('permintaan-dokumen.laporan.pdf', $batch) : null)
                ->where('watermark', $canExport ? null : "{$user->name} · {$user->email} · 01-03-2027 10:00 WITA"));
            $this->get(route('permintaan-dokumen.show', $batch))->assertInertia(fn (AssertableInertia $page) => $page->where('can.viewReport', true));
        }
    }

    public function test_the_unit_itself_never_opens_the_report(): void
    {
        $batch = $this->requestBatch($this->headOfSpi, ['SMP' => ['Bendahara']], ['Laporan kas' => 'Bendahara']);

        foreach ([$this->picOf('SMP', 'Bendahara'), $this->picOf('SMP')] as $pic) {
            $this->actingAsVerified($pic)->get(route('permintaan-dokumen.laporan', $batch))->assertNotFound();
            $this->get(route('permintaan-dokumen.laporan.pdf', $batch))->assertNotFound();
        }
    }

    public function test_settings_close_the_report_for_pengurus_and_for_auditors_outside_the_request(): void
    {
        config(['peran.pengurus_baca_permintaan' => false, 'peran.auditor_lihat_semua_permintaan' => false]);
        $member = $this->userWithRole(RoleSlug::AuditorSpi);
        $batch = $this->requestBatch($this->headOfSpi, ['SMP' => ['Bendahara']], assignment: Assignment::factory()->withAuditor($member)->create());

        $this->actingAsVerified($this->userWithRole(RoleSlug::PengurusYayasan))->get(route('permintaan-dokumen.laporan', $batch))->assertNotFound();
        $this->actingAsVerified($this->userWithRole(RoleSlug::AuditorSpi))->get(route('permintaan-dokumen.laporan', $batch))->assertNotFound();
        $this->get(route('permintaan-dokumen.laporan.pdf', $batch))->assertNotFound();
        $this->actingAsVerified($member)->get(route('permintaan-dokumen.laporan', $batch))->assertOk();
    }

    /**
     * Ruang Rahasia (folder 02 penugasannya Rahasia) dan satu dokumen berlabel Rahasia di ruang biasa: hanya jumlahnya.
     */
    public function test_confidential_documents_are_only_counted_for_readers_without_access(): void
    {
        $trusted = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($trusted, canAccessConfidential: true)->create();
        $batch = $this->requestBatch($this->headOfSpi, ['SMP' => ['Bendahara'], 'SD' => ['Bendahara']], ['Laporan kas' => 'Bendahara', 'Daftar gaji' => 'Bendahara'], $assignment, '2027-03-05');
        $smpPic = $this->picOf('SMP', 'Bendahara');
        $sdPic = $this->picOf('SD', 'Bendahara');
        $item = $this->upload($this->room($batch, 'SMP'), 'Daftar gaji', $smpPic, RequestItemStatus::Diunggah);
        $item->file->forceFill(['classification' => Classification::Rahasia])->save();
        $sd = $this->room($batch, 'SD');
        $this->upload($sd, 'Laporan kas', $sdPic, RequestItemStatus::PerluPerbaikan);
        $sd->folders()->update(['classification' => Classification::Rahasia]);
        Escalation::factory()->create(['subject_id' => $sd->requestedItems()->where('name', 'Laporan kas')->sole()->id]);
        $this->travelTo('2027-03-08 02:00:00');
        $url = route('permintaan-dokumen.laporan', $batch);

        foreach ([$this->headOfSpi, $trusted, $this->userWithRole(RoleSlug::DewanPengawas)] as $reader) {
            $report = $this->report($url, $reader);
            $this->assertTrue($report['has_confidential']);
            $this->assertNull($report['totals_note']);
            $this->assertCount(2, $this->rows($report, 'Dokumen per unit', 'SD YPVDP'));
            $this->assertStringContainsString('Daftar gaji | Rahasia', $this->text($report));
        }

        foreach ([$this->userWithRole(RoleSlug::AuditorSpi), $this->userWithRole(RoleSlug::PengurusYayasan)] as $reader) {
            $report = $this->report($url, $reader);
            $text = $this->text($report);

            $this->assertFalse($report['has_confidential']);
            $this->assertSame('4', $this->totals($report)['Diminta']);
            $this->assertStringContainsString('termasuk 3 dokumen Rahasia', $report['totals_note']);
            $this->assertStringContainsString('Isi unit ini Rahasia: 2 dokumen, tidak ditampilkan.', $text);
            $this->assertStringContainsString('1 dokumen Rahasia tidak ditampilkan.', $text);
            $this->assertStringContainsString('2 dokumen Rahasia yang terlambat tidak ditampilkan.', $text);
            $this->assertStringContainsString('1 eskalasi atas dokumen Rahasia tidak ditampilkan.', $text);
            $this->assertSame([['Laporan kas', 'Bendahara']], array_map(fn (array $row): array => array_slice($row, 0, 2), $this->rows($report, 'Dokumen per unit', 'SMP YPVDP')));
            $this->assertStringNotContainsString('Daftar gaji', $text);
            $this->assertStringNotContainsString($sdPic->name, $text);
        }
    }

    public function test_pengurus_does_not_see_who_reviewed(): void
    {
        $batch = $this->requestBatch($this->headOfSpi, ['SMP' => ['Bendahara']], ['Laporan kas' => 'Bendahara']);
        $reviewer = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->upload($this->room($batch), 'Laporan kas', $this->picOf('SMP', 'Bendahara'), RequestItemStatus::Diterima, attributes: ['reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'reviewer_note' => 'Catatan internal.']);
        $url = route('permintaan-dokumen.laporan', $batch);

        $this->assertStringNotContainsString($reviewer->name, $this->text($this->report($url, $this->userWithRole(RoleSlug::PengurusYayasan))));
        $text = $this->text($this->report($url, $this->headOfSpi));
        $this->assertStringContainsString($reviewer->name, $text);
        $this->assertStringNotContainsString('Catatan internal.', $text);
    }

    public function test_pdf_holds_the_same_report_with_the_exporter_and_is_logged(): void
    {
        $batch = $this->requestBatch($this->headOfSpi, ['SMP' => ['Bendahara'], 'SD' => ['Bendahara']], ['Laporan kas' => 'Bendahara']);
        $batch->forceFill(['name' => 'Kas & bank / "2027" <b>'])->save();
        $overseer = $this->userWithRole(RoleSlug::DewanPengawas);

        $this->actingAsVerified($overseer)->get(route('permintaan-dokumen.laporan', $batch))->assertOk();
        $response = $this->get(route('permintaan-dokumen.laporan.pdf', $batch));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->assertStringContainsString('attachment; filename="Laporan Kas bank 2027 b 20270301-1000.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertAuditLogged(AuditAction::RequestReportViewed, $batch, ['name' => $batch->name], $overseer);
        $this->assertAuditLogged(AuditAction::RequestReportExported, $batch, ['name' => $batch->name], $overseer);
        $this->assertTrue(app(AuditChainVerifier::class)->verify()['is_valid']);

        // Isi halamannya terkompresi, jadi teksnya diperiksa di HTML yang dicetak.
        $html = view('laporan.pdf', ['report' => app(RequestBatchReport::class)->build($batch->fresh(), $overseer), 'exporter' => $overseer, 'exportedAt' => '01-03-2027 10:00 WITA', 'logo' => ''])->render();
        $this->assertStringContainsString('Kas &amp; bank / &quot;2027&quot; &lt;b&gt;', $html);
        $this->assertStringContainsString('SD YPVDP', $html);
        $this->assertStringContainsString('SMP YPVDP', $html);
        $this->assertStringNotContainsString('RAHASIA', $html);
    }

    public function test_report_too_large_for_one_pdf_is_refused_with_an_explanation(): void
    {
        $batch = $this->requestBatch($this->headOfSpi, ['SMP' => ['Bendahara']], ['Laporan kas' => 'Bendahara']);
        RequestItem::factory()->count(ReportPdf::MaxRows)->sequence(fn (Sequence $sequence): array => ['name' => "Dokumen {$sequence->index}", 'sort_order' => $sequence->index])->create(['document_request_id' => $this->room($batch)->id, 'unit_division_id' => $this->division('SMP', 'Bendahara')->id]);

        $this->actingAsVerified($this->headOfSpi)->get(route('permintaan-dokumen.laporan.pdf', $batch))
            ->assertRedirect(route('permintaan-dokumen.laporan', $batch))
            ->assertInertiaFlash('warning', 'Laporan ini berisi 602 baris, terlalu banyak untuk satu PDF (batasnya 600). Laporannya tetap bisa dibaca di halaman ini.');
        $this->assertDatabaseMissing('audit_logs', ['action' => AuditAction::RequestReportExported->value]);
    }

    public function test_query_count_does_not_grow_with_the_number_of_documents(): void
    {
        $count = function (int $documents): int {
            $names = collect(range(1, $documents))->mapWithKeys(fn (int $number): array => ["Dokumen {$number}" => 'Bendahara'])->all();
            $batch = $this->requestBatch($this->headOfSpi, ['SMP' => ['Bendahara']], $names);
            $pic = $this->picOf('SMP', 'Bendahara');
            $this->room($batch)->requestedItems->each(fn (RequestItem $item) => $this->upload($this->room($batch), $item->name, $pic, RequestItemStatus::Diunggah));
            $reader = $this->userWithRole(RoleSlug::AuditorSpi)->load(['roles', 'divisions']);
            $fresh = RequestBatch::query()->findOrFail($batch->id);
            DB::enableQueryLog();
            DB::flushQueryLog();
            app(RequestBatchReport::class)->build($fresh, $reader);

            return tap(count(DB::getQueryLog()), fn () => DB::disableQueryLog());
        };

        $this->assertSame($count(2), $count(8));
    }
}
