<?php

use App\Enums\AuditAction;
use App\Enums\Classification;
use App\Enums\ShareStatus;
use App\Models\Folder;
use App\Models\Share;
use App\Services\AuditLogger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Permintaan lama mendapat satu induk masing-masing, dan folder permintaannya menjadi ruang unit: akarnya tanpa induk
     * dan tanpa penugasan, berisi satu folder bidang kepala unit yang menampung berkas lama (PRD r3 Bagian 6). Label efektif
     * disalin ke akar ruang, sehingga isi di bawah folder 02 Rahasia tetap Rahasia dan tetap terenkripsi. Hanya berisi
     * perubahan data tanpa DDL, sehingga transaksinya utuh di MySQL; bila jumlah datanya berubah, semuanya dibatalkan.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $documentRequests = DB::table('document_requests')->whereNull('request_batch_id')->orderBy('id')->lockForUpdate()->get();

            if ($documentRequests->isEmpty()) {
                return;
            }

            $before = $this->counts();
            $affectedShareIds = $this->affectedShareIds($documentRequests->pluck('folder_id'));

            $documentRequests->each($this->move(...));

            $this->verify($before, $this->counts());

            app(AuditLogger::class)->record(AuditAction::DocumentRequestsMigrated, null, [
                ...$before,
                'shares_no_longer_covering_requests' => $affectedShareIds,
            ]);
        });
    }

    /**
     * Reverse the migrations.
     *
     * Folder asal setiap ruang tidak disimpan, sehingga data yang sudah dipindah tidak dikembalikan.
     */
    public function down(): void
    {
        //
    }

    private function move(stdClass $documentRequest): void
    {
        $assignmentCode = DB::table('assignments')->where('id', $documentRequest->assignment_id)->value('code');
        $headDivision = DB::table('unit_divisions')->where('unit_id', $documentRequest->unit_id)->where('is_head', true)->first()
            ?? throw new RuntimeException("Unit dari permintaan {$documentRequest->id} belum punya bidang kepala unit. Migrasi dibatalkan tanpa mengubah data.");

        $batchId = DB::table('request_batches')->insertGetId([
            'name' => sprintf('Permintaan %02d · %s', $documentRequest->sequence_number, $assignmentCode),
            'due_date' => $documentRequest->due_date,
            'assignment_id' => $documentRequest->assignment_id,
            'status' => $documentRequest->status,
            'created_by' => $documentRequest->created_by,
            'created_at' => $documentRequest->created_at,
            'updated_at' => $documentRequest->updated_at,
        ]);

        DB::table('document_requests')->where('id', $documentRequest->id)->update(['request_batch_id' => $batchId]);
        DB::table('document_request_division')->insert([
            'document_request_id' => $documentRequest->id,
            'unit_division_id' => $headDivision->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('request_items')->where('document_request_id', $documentRequest->id)->update(['unit_division_id' => $headDivision->id]);
        DB::table('request_items')
            ->where('document_request_id', $documentRequest->id)
            ->whereNotNull('evidence_file_id')
            ->update(['evidence_version_id' => DB::raw('accepted_version_id')]);

        $this->moveFolder($documentRequest, $headDivision);
    }

    private function moveFolder(stdClass $documentRequest, stdClass $headDivision): void
    {
        $root = Folder::query()->findOrFail($documentRequest->folder_id);
        $classification = $root->isWithinConfidential() ? Classification::Rahasia : $root->classification;
        $descendantIds = $root->selfAndDescendants()->pluck('id')->reject(fn (int $id): bool => $id === $root->id);

        DB::table('folders')->where('id', $root->id)->update([
            'assignment_id' => null,
            'parent_id' => null,
            'document_request_id' => $documentRequest->id,
            'classification' => $classification->value,
        ]);
        DB::table('folders')->whereIn('id', $descendantIds)->update([
            'assignment_id' => null,
            'document_request_id' => $documentRequest->id,
            'unit_division_id' => $headDivision->id,
        ]);

        $divisionFolderId = DB::table('folders')->insertGetId([
            'document_request_id' => $documentRequest->id,
            'unit_division_id' => $headDivision->id,
            'parent_id' => $root->id,
            'name' => $headDivision->name,
            'classification' => $classification->value,
            'is_locked' => false,
            'created_by' => $documentRequest->created_by,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('folders')->where('parent_id', $root->id)->where('id', '!=', $divisionFolderId)->update(['parent_id' => $divisionFolderId]);
        // Termasuk berkas di Tempat Sampah.
        DB::table('files')->where('folder_id', $root->id)->update(['folder_id' => $divisionFolderId]);
    }

    /**
     * Share berjalan atau menunggu atas folder di atas folder permintaan, biasanya folder 02, yang tidak lagi mencakup
     * isi permintaan setelah ruangnya dipindah.
     *
     * @param  Collection<int, int>  $requestFolderIds
     * @return list<int>
     */
    private function affectedShareIds(Collection $requestFolderIds): array
    {
        $ancestorIds = Folder::query()->findMany($requestFolderIds)
            ->flatMap(function (Folder $folder): array {
                $ids = [];

                for ($parent = $folder->parent; $parent !== null; $parent = $parent->parent) {
                    $ids[] = $parent->id;
                }

                return $ids;
            })
            ->unique();

        return DB::table('shares')
            ->where('shareable_type', (new Folder)->getMorphClass())
            ->whereIn('shareable_id', $ancestorIds)
            ->whereIn('status', [ShareStatus::Menunggu->value, ShareStatus::Aktif->value])
            ->whereDate('expires_on', '>=', Share::today())
            ->orderBy('id')
            ->pluck('id')
            ->all();
    }

    /**
     * @return array{document_requests: int, request_items: int, files: int, file_versions: int, confidential_files: int}
     */
    private function counts(): array
    {
        return [
            'document_requests' => DB::table('document_requests')->count(),
            'request_items' => DB::table('request_items')->count(),
            'files' => DB::table('files')->count(),
            'file_versions' => DB::table('file_versions')->count(),
            'confidential_files' => DB::table('files')
                ->where('classification', Classification::Rahasia->value)
                ->orWhereRaw('folder_id in '.Folder::confidentialFolderIdsSql())
                ->count(),
        ];
    }

    /**
     * @param  array<string, int>  $before
     * @param  array<string, int>  $after
     */
    private function verify(array $before, array $after): void
    {
        $problems = [];

        foreach ($before as $table => $count) {
            if ($after[$table] !== $count) {
                $problems[] = "{$table}: {$count} sebelum, {$after[$table]} sesudah";
            }
        }

        $unmoved = DB::table('document_requests')->whereNull('request_batch_id')->count()
            + DB::table('request_items')->whereNull('unit_division_id')->count()
            + DB::table('folders')->whereNotNull('document_request_id')->whereNotNull('assignment_id')->count();

        if ($unmoved > 0) {
            $problems[] = "{$unmoved} baris belum masuk ke ruang unit";
        }

        if ($problems !== []) {
            throw new RuntimeException('Migrasi permintaan dokumen dibatalkan tanpa mengubah data, karena jumlahnya tidak cocok. '.implode('; ', $problems).'.');
        }
    }
};
