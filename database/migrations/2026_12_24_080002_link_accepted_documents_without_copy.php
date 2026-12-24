<?php

use App\Enums\AuditAction;
use App\Services\AuditLogger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Dokumen Diterima yang versinya belum sempat disalin ke 04 Bukti Unit mendapat tautan ke folder itu, sehingga tidak ada
     * bukti yang hilang saat penyalinan diganti tautan (US-53). Berlaku juga untuk penugasan yang sudah ditutup, karena
     * penerimaannya terjadi sebelum ditutup. Yang versinya sudah punya salinan tidak ditautkan lagi, dan salinannya tetap ada.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $items = DB::table('request_items')
                ->join('document_requests', 'document_requests.id', '=', 'request_items.document_request_id')
                ->join('request_batches', 'request_batches.id', '=', 'document_requests.request_batch_id')
                ->where('request_items.status', 'diterima')
                ->whereNotNull('request_batches.assignment_id')
                ->whereNotNull('request_items.file_id')
                ->whereNotNull('request_items.accepted_version_id')
                ->whereNotNull('request_items.reviewed_by')
                ->where(fn ($query) => $query
                    ->whereNull('request_items.evidence_version_id')
                    ->orWhereColumn('request_items.evidence_version_id', '!=', 'request_items.accepted_version_id'))
                ->orderBy('request_items.id')
                ->lockForUpdate()
                ->get(['request_items.id', 'request_items.file_id', 'request_items.accepted_version_id', 'request_items.reviewed_by', 'request_batches.assignment_id']);

            $linked = [];
            $withoutFolder = [];

            foreach ($items as $item) {
                $folderId = $this->evidenceFolderId($item->assignment_id);

                if ($folderId === null) {
                    // Disusulkan permintaan:susulkan-tautan begitu foldernya ada.
                    DB::table('request_items')->where('id', $item->id)->update(['evidence_link_pending_since' => now()]);
                    $withoutFolder[] = $item->id;

                    continue;
                }

                DB::table('file_links')->insertOrIgnore([
                    'folder_id' => $folderId,
                    'file_id' => $item->file_id,
                    'file_version_id' => $item->accepted_version_id,
                    'created_by' => $item->reviewed_by,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('request_items')->where('id', $item->id)->update(['evidence_link_pending_since' => null]);
                $linked[] = $item->id;
            }

            $this->verify($linked);

            if ($items->isNotEmpty()) {
                app(AuditLogger::class)->record(AuditAction::EvidenceCopiesReplaced, null, [
                    'linked_request_items' => $linked,
                    'request_items_without_folder' => $withoutFolder,
                ]);
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * Tautan yang sudah dibuat dihapus bersama tabelnya.
     */
    public function down(): void
    {
        //
    }

    private function evidenceFolderId(int $assignmentId): ?int
    {
        return DB::table('folders')
            ->join('folder_templates', 'folder_templates.id', '=', 'folders.folder_template_id')
            ->where('folders.assignment_id', $assignmentId)
            ->whereNull('folders.parent_id')
            ->where('folder_templates.purpose', 'bukti-unit')
            ->value('folders.id');
    }

    /**
     * @param  list<int>  $itemIds
     */
    private function verify(array $itemIds): void
    {
        $linkedCount = DB::table('request_items')
            ->whereIn('id', $itemIds)
            ->whereExists(fn ($links) => $links->from('file_links')->whereColumn('file_links.file_version_id', 'request_items.accepted_version_id'))
            ->count();

        if ($linkedCount !== count($itemIds)) {
            throw new RuntimeException('Penautan bukti dibatalkan tanpa mengubah data: '.count($itemIds)." dokumen seharusnya tertaut, tetapi baru {$linkedCount}.");
        }
    }
};
