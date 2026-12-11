<?php

namespace Tests\Feature\Console\Commands;

use App\Actions\CreateAssignment;
use App\Enums\AuditAction;
use App\Enums\Classification;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\File;
use App\Models\Folder;
use App\Models\Unit;
use App\Models\User;
use App\Services\FileVersionContent;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File as Filesystem;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\PendingCommand;
use Tests\Concerns\InteractsWithFiles;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Impor isi Shared Drive sementara dari folder ekspor Kepala SPI (Rancangan r2 9.3, Langkah 6b).
 */
class ImportSharedDriveTest extends TestCase
{
    use InteractsWithFiles;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private string $export;

    private string $report;

    private User $head;

    private Assignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->fakeFileDisk();
        $this->export = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ekspor-'.uniqid();
        $this->report = $this->export.'-laporan.csv';
        $this->head = $this->userWithRole(RoleSlug::KepalaSpi);
        $this->assignment = app(CreateAssignment::class)->handle($this->head, [
            'title' => 'Audit Keuangan Semester 1',
            'unit_id' => Unit::query()->where('code', 'SMP')->value('id'),
            'start_date' => '2026-01-05',
        ]);
    }

    protected function tearDown(): void
    {
        Filesystem::deleteDirectory($this->export);
        Filesystem::delete([$this->report, $this->export.'-manifest.csv']);

        parent::tearDown();
    }

    private function putExport(string $relativePath, string $content = self::PdfContent): string
    {
        Filesystem::ensureDirectoryExists(dirname("{$this->export}/{$relativePath}"));
        Filesystem::put("{$this->export}/{$relativePath}", $content);

        return $relativePath;
    }

    private function inAssignment(string $path): string
    {
        return "2026/{$this->assignment->code}/{$path}";
    }

    /**
     * @param  list<string>  $lines
     */
    private function manifest(array $lines): string
    {
        $path = $this->export.'-manifest.csv';
        Filesystem::put($path, "\xEF\xBB\xBFjalur;sha256;md5\n".implode("\n", $lines)."\n");

        return $path;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(array $options = []): PendingCommand
    {
        return $this->artisan('impor:shared-drive', ['folder' => $this->export, '--pengunggah' => $this->head->email, '--laporan' => $this->report, ...$options]);
    }

    /**
     * @return array<string, array<string, string>> report rows by source path
     */
    private function reportRows(): array
    {
        $lines = array_map(fn (string $line): array => str_getcsv($line, ';', '"', ''), file($this->report, FILE_IGNORE_NEW_LINES));
        $header = array_map(fn (string $column): string => ltrim($column, "\xEF\xBB\xBF"), array_shift($lines));

        return collect($lines)->map(fn (array $line): array => array_combine($header, $line))->keyBy('jalur_asal')->all();
    }

    private function standardFolder(string $name): Folder
    {
        return $this->assignment->folders()->whereNull('parent_id')->where('name', $name)->sole();
    }

    public function test_imports_files_into_the_matching_assignment_folders_with_hashes_before_and_after(): void
    {
        $workingPaper = $this->putExport($this->inAssignment('03 Kertas Kerja/KKA Kas/KKA-01.pdf'));
        $requested = $this->putExport($this->inAssignment('02 Permintaan Dokumen/Permintaan 01 Kas/Laporan kas.pdf'), self::PdfContent.'% kas');
        $regulation = $this->putExport('Regulasi dan Pedoman/Piagam SPI.pdf', self::PdfContent.'% piagam');

        $this->import()->assertSuccessful();

        $kka = File::query()->where('original_name', 'KKA-01.pdf')->sole();
        $this->assertSame('KKA Kas', $kka->folder->name);
        $this->assertSame($this->standardFolder('03 Kertas Kerja')->id, $kka->folder->parent_id);
        $this->assertSame($this->head->id, $kka->currentVersion->uploaded_by);

        $evidence = File::query()->where('original_name', 'Laporan kas.pdf')->sole();
        $this->assertSame('Permintaan 01 Kas', $evidence->folder->name);
        $this->assertSame($this->standardFolder('04 Bukti Unit')->id, $evidence->folder->parent_id);

        $this->assertNull(File::query()->where('original_name', 'Piagam SPI.pdf')->sole()->folder->assignment_id);

        $rows = $this->reportRows();
        $this->assertSame('diimpor', $rows[$workingPaper]['status']);
        $this->assertSame("{$this->assignment->code}/03 Kertas Kerja/KKA Kas", $rows[$workingPaper]['tujuan']);
        $this->assertSame("{$this->assignment->code}/04 Bukti Unit/Permintaan 01 Kas", $rows[$requested]['tujuan']);
        $this->assertSame('Regulasi dan Pedoman', $rows[$regulation]['tujuan']);
        $this->assertSame('dihitung-dari-ekspor', $rows[$workingPaper]['sumber_hash_sebelum']);
        $this->assertSame(hash('sha256', self::PdfContent), $rows[$workingPaper]['sha256_ekspor']);
        $this->assertSame(hash('sha256', self::PdfContent), $rows[$workingPaper]['sha256_sesudah']);
        $this->assertSame('bersih', $rows[$workingPaper]['status_pindai']);
        $this->assertStringContainsString('tanpa hash asal', $rows[$workingPaper]['catatan']);

        $log = AuditLog::query()->where('action', AuditAction::FileImported)->where('subject_id', $kka->id)->sole();
        $this->assertSame($this->head->id, $log->user_id);
        $this->assertSame($workingPaper, $log->properties['source_path']);
        $this->assertSame('dihitung-dari-ekspor', $log->properties['hash_before_source']);
        $this->assertSame(3, AuditLog::query()->where('action', AuditAction::FileImported)->count());
        $this->assertFalse(AuditLog::query()->where('action', AuditAction::FileUploaded)->exists());
    }

    public function test_drive_md5_is_preferred_and_a_mismatching_export_is_not_imported(): void
    {
        $matching = $this->putExport($this->inAssignment('01 Perencanaan/Surat tugas.pdf'));
        $altered = $this->putExport($this->inAssignment('01 Perencanaan/Program kerja.pdf'), self::PdfContent.'% diubah');
        $withSha = $this->putExport($this->inAssignment('01 Perencanaan/Jadwal.pdf'), self::PdfContent.'% jadwal');
        $manifest = $this->manifest([
            "{$matching};;".md5(self::PdfContent),
            "{$altered};;".md5(self::PdfContent.'% asli'),
            "{$withSha};".hash('sha256', self::PdfContent.'% jadwal').';',
            '2026/Hilang.pdf;;'.md5('hilang'),
        ]);

        $this->import(['--manifest' => $manifest])->assertFailed();

        $rows = $this->reportRows();
        $this->assertSame(['diimpor', 'drive-md5', md5(self::PdfContent), ''], [$rows[$matching]['status'], $rows[$matching]['sumber_hash_sebelum'], $rows[$matching]['hash_sebelum'], $rows[$matching]['catatan']]);
        $this->assertSame('hash-asal-tidak-cocok', $rows[$altered]['status']);
        $this->assertSame(['diimpor', 'manifest-sha256'], [$rows[$withSha]['status'], $rows[$withSha]['sumber_hash_sebelum']]);
        $this->assertStringContainsString('tanpa hash asal', $rows[$withSha]['catatan']);
        $this->assertSame('tidak-ada-di-ekspor', $rows['2026/Hilang.pdf']['status']);
        $this->assertFalse(File::query()->where('original_name', 'Program kerja.pdf')->exists());
    }

    public function test_unknown_paths_archive_and_closed_assignments_go_to_the_report(): void
    {
        $closed = Assignment::factory()->closed()->create();
        $paths = [
            'jalur-tidak-dikenal' => $this->putExport('Lain-lain/Catatan.pdf'),
            'arsip' => $this->putExport('Arsip/2025-01-SD-Audit Lama/06 Laporan/LHA.pdf'),
            'penugasan-tidak-dikenal' => $this->putExport('2026/2026-99-SMP-Tidak Ada/03 Kertas Kerja/KKA.pdf'),
            'subfolder-tidak-dikenal' => $this->putExport($this->inAssignment('08 Lainnya/KKA.pdf')),
            'penugasan-ditutup' => $this->putExport("2026/{$closed->code}/03 Kertas Kerja/KKA.pdf"),
        ];
        Folder::factory()->for($closed)->create(['name' => '03 Kertas Kerja', 'parent_id' => null]);

        $this->import()->expectsOutputToContain('5 berkas perlu ditinjau')->assertFailed();

        $rows = $this->reportRows();

        foreach ($paths as $status => $path) {
            $this->assertSame($status, $rows[$path]['status'], $path);
        }

        $this->assertFalse(File::query()->exists());
    }

    public function test_files_go_through_upload_validation_and_rahasia_encryption(): void
    {
        $this->standardFolder('05 Temuan dan Tanggapan')->forceFill(['classification' => Classification::Rahasia])->save();
        $fake = $this->putExport($this->inAssignment('03 Kertas Kerja/Palsu.pdf'), $this->executableContent());
        $unsupported = $this->putExport($this->inAssignment('03 Kertas Kerja/Catatan.gdoc'), '{"doc_id":"1"}');
        $confidential = $this->putExport($this->inAssignment('05 Temuan dan Tanggapan/Temuan kas.pdf'));

        $this->import()->assertFailed();

        $rows = $this->reportRows();
        $this->assertSame('ditolak', $rows[$fake]['status']);
        $this->assertStringContainsString('tidak sesuai dengan jenis .pdf', $rows[$fake]['catatan']);
        $this->assertSame('ditolak', $rows[$unsupported]['status']);
        $this->assertSame('diimpor', $rows[$confidential]['status']);

        $version = File::query()->where('original_name', 'Temuan kas.pdf')->sole()->currentVersion;
        $this->assertTrue($version->is_encrypted);
        $this->assertNotSame(self::PdfContent, $this->storedBytes($version));
        $this->assertSame(hash('sha256', self::PdfContent), $rows[$confidential]['sha256_sesudah']);
        $this->assertSame(self::PdfContent, implode('', iterator_to_array(app(FileVersionContent::class)->read($version))));
    }

    public function test_running_again_skips_imported_files_and_reports_name_conflicts(): void
    {
        $same = $this->putExport($this->inAssignment('03 Kertas Kerja/KKA-01.pdf'));
        $this->import()->assertSuccessful();
        $changed = $this->putExport($this->inAssignment('03 Kertas Kerja/KKA-01.pdf'), self::PdfContent.'% revisi');
        $this->putExport($this->inAssignment('03 Kertas Kerja/KKA-02.pdf'));

        $this->import()->assertFailed();

        $rows = $this->reportRows();
        $this->assertSame('bentrok', $rows[$changed]['status']);
        $this->assertSame('diimpor', $rows[$this->inAssignment('03 Kertas Kerja/KKA-02.pdf')]['status']);
        $this->assertSame(1, File::query()->where('original_name', 'KKA-01.pdf')->sole()->versions()->count());

        Filesystem::put("{$this->export}/{$same}", self::PdfContent);
        $this->import()->assertSuccessful();

        $this->assertSame('sudah-ada', $this->reportRows()[$same]['status']);
        $this->assertSame(2, AuditLog::query()->where('action', AuditAction::FileImported)->count());
    }

    public function test_dry_run_changes_nothing_and_reports_what_would_be_imported(): void
    {
        $path = $this->putExport($this->inAssignment('03 Kertas Kerja/Subfolder Baru/KKA-01.pdf'));
        $logCount = AuditLog::query()->count();

        $this->import(['--dry-run' => true])->expectsOutputToContain('Uji coba, tidak ada yang diubah.')->assertSuccessful();

        $this->assertSame('akan-diimpor', $this->reportRows()[$path]['status']);
        $this->assertFalse(File::query()->exists());
        $this->assertFalse(Folder::query()->where('name', 'Subfolder Baru')->exists());
        $this->assertSame($logCount, AuditLog::query()->count());
    }

    public function test_uploader_must_be_an_active_kepala_spi(): void
    {
        $this->putExport($this->inAssignment('03 Kertas Kerja/KKA-01.pdf'));
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);

        $this->import(['--pengunggah' => $auditor->email])->expectsOutputToContain('Kepala SPI yang aktif')->assertFailed();
        $this->artisan('impor:shared-drive', ['folder' => $this->export])->assertFailed();

        $this->assertFalse(File::query()->exists());
    }

    public function test_invalid_manifest_is_refused_before_importing(): void
    {
        $path = $this->putExport($this->inAssignment('03 Kertas Kerja/KKA-01.pdf'));

        $this->import(['--manifest' => $this->manifest(["{$path};;"])])->expectsOutputToContain('baris 2: sha256 dan md5 kosong')->assertFailed();
        $this->import(['--manifest' => $this->manifest(["{$path};abc;"])])->expectsOutputToContain('sha256 bukan 64 karakter')->assertFailed();

        $this->assertFalse(File::query()->exists());
    }

    public function test_report_neutralises_spreadsheet_formulas_in_names(): void
    {
        $this->putExport('=SUM(1+1).pdf');

        $this->import()->assertFailed();

        $this->assertStringContainsString("'=SUM(1+1).pdf", file_get_contents($this->report));
    }
}
