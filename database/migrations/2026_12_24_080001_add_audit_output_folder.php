<?php

use App\Enums\AuditAction;
use App\Services\AuditLogger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const string OutputPurpose = 'keluaran-audit';

    private const string ReportPurpose = 'laporan';

    /**
     * Nama baku lama => nama baku baru. Hanya nama yang masih persis sama yang diganti.
     *
     * @var array<string, string>
     */
    private const array NewNames = [
        '06 Laporan' => '07 Laporan',
        '07 Tindak Lanjut' => '08 Tindak Lanjut',
    ];

    /**
     * Keterangan bawaan yang tampil di daftar folder dan di folder kosong (US-54): nama templat, keterangan lama, dan yang baru.
     * Keterangan yang sudah diubah sendiri dibiarkan.
     *
     * @var list<array{string, string|null, string}>
     */
    private const array NewDescriptions = [
        ['02 Permintaan Dokumen', 'Slot unggah dari unit', 'Permintaan ke unit yang terkait penugasan ini'],
        ['04 Bukti Unit', 'Dokumen yang sudah diterima', 'Tautan ke dokumen unit yang sudah Diterima'],
        ['05 Temuan dan Tanggapan', null, 'Temuan audit dan tanggapan unit'],
    ];

    /**
     * Run the migrations.
     *
     * Menambah 06 Daftar Keluaran Audit (US-49, PRD r3 Bagian 6) ke templat dan ke setiap penugasan aktif, lalu menggeser nomor
     * Laporan dan Tindak Lanjut. Folder yang namanya sudah diubah sendiri dan penugasan yang ditutup tidak disentuh. Hanya
     * perubahan data tanpa DDL, sehingga transaksinya utuh; aman dijalankan ulang karena templatnya ditandai. Di basis data
     * baru templatnya diisi seeder.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $templates = DB::table('folder_templates')->orderBy('sort_order')->lockForUpdate()->get();

            if ($templates->isEmpty() || $templates->contains('purpose', self::OutputPurpose)) {
                return;
            }

            $before = $this->counts();
            $renamedFolderIds = $this->renameFolders();
            $templateId = $this->addTemplate();
            $assignmentIds = DB::table('assignments')->where('status', 'aktif')->orderBy('id')->pluck('id');

            foreach ($assignmentIds as $assignmentId) {
                $this->addFolder($assignmentId, $templateId);
            }

            $this->verify($before, $this->counts(), $assignmentIds->count());

            app(AuditLogger::class)->record(AuditAction::StandardFoldersRearranged, null, [
                'added_folders' => $assignmentIds->count(),
                'renamed_folders' => $renamedFolderIds,
            ]);
        });
    }

    /**
     * Reverse the migrations.
     *
     * Folder 06 bisa sudah berisi berkas, jadi tidak dihapus.
     */
    public function down(): void
    {
        //
    }

    /**
     * @return int jumlah folder penugasan aktif yang berganti nama
     */
    private function renameFolders(): int
    {
        $renamed = 0;

        // Dari belakang, supaya "07 Laporan" tidak sempat berdampingan dengan "07 Tindak Lanjut".
        foreach (array_reverse(self::NewNames) as $oldName => $newName) {
            $renamed += DB::table('folders')
                ->whereNull('parent_id')
                ->whereNotNull('folder_template_id')
                ->where('name', $oldName)
                ->whereIn('assignment_id', DB::table('assignments')->where('status', 'aktif')->select('id'))
                ->update(['name' => $newName, 'updated_at' => now()]);
        }

        return $renamed;
    }

    private function addTemplate(): int
    {
        // Tempatnya tepat sebelum Laporan; bila templat itu sudah diganti namanya, di urutan keenam.
        $sortOrder = DB::table('folder_templates')->where('name', '06 Laporan')->value('sort_order') ?? 6;

        DB::table('folder_templates')->where('name', '06 Laporan')->update(['purpose' => self::ReportPurpose]);
        DB::table('folder_templates')->where('sort_order', '>=', $sortOrder)->increment('sort_order');

        foreach (self::NewNames as $oldName => $newName) {
            DB::table('folder_templates')->where('name', $oldName)->update(['name' => $newName]);
        }

        foreach (self::NewDescriptions as [$name, $oldDescription, $newDescription]) {
            DB::table('folder_templates')->where('name', $name)->where('description', $oldDescription)->update(['description' => $newDescription]);
        }

        return DB::table('folder_templates')->insertGetId([
            'sort_order' => $sortOrder,
            'name' => '06 Daftar Keluaran Audit',
            'description' => 'Daftar keluaran dari audit ini',
            'default_classification' => 'internal',
            'purpose' => self::OutputPurpose,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function addFolder(int $assignmentId, int $templateId): void
    {
        DB::table('folders')->insert([
            'assignment_id' => $assignmentId,
            'folder_template_id' => $templateId,
            'name' => '06 Daftar Keluaran Audit',
            'classification' => 'internal',
            'is_locked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        return array_map(fn (string $table): int => DB::table($table)->count(), array_combine(
            $tables = ['folders', 'files', 'file_versions', 'shares', 'folder_templates'],
            $tables,
        ));
    }

    /**
     * @param  array<string, int>  $before
     * @param  array<string, int>  $after
     */
    private function verify(array $before, array $after, int $assignmentCount): void
    {
        $expected = [...$before, 'folders' => $before['folders'] + $assignmentCount, 'folder_templates' => $before['folder_templates'] + 1];
        $problems = [];

        foreach ($expected as $table => $count) {
            if ($after[$table] !== $count) {
                $problems[] = "{$table}: seharusnya {$count}, menjadi {$after[$table]}";
            }
        }

        if ($problems !== []) {
            throw new RuntimeException('Penambahan folder Daftar Keluaran Audit dibatalkan tanpa mengubah data, karena jumlahnya tidak cocok. '.implode('; ', $problems).'.');
        }
    }
};
