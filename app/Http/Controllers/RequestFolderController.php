<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Requests\RequestFolderRequest;
use App\Models\DocumentRequest;
use App\Models\Folder;
use App\Models\RequestBatch;
use App\Services\AuditLogger;
use App\Services\FolderFileList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Folder di dalam bidang ruang permintaan (US-41, US-42). Label folder baru mengikuti induknya, sehingga isi Rahasia tetap
 * terenkripsi.
 */
class RequestFolderController extends Controller
{
    public function __construct(private AuditLogger $auditLogger, private FolderFileList $folderFileList) {}

    public function store(RequestFolderRequest $request, RequestBatch $batch, DocumentRequest $documentRequest, Folder $folder): RedirectResponse
    {
        $newFolder = DB::transaction(function () use ($request, $folder): Folder {
            $newFolder = (new Folder)->forceFill([
                'document_request_id' => $folder->document_request_id,
                'unit_division_id' => $folder->unit_division_id,
                'parent_id' => $folder->id,
                'name' => $request->string('name')->trim()->toString(),
                'classification' => $folder->classification,
                'is_locked' => false,
                'created_by' => $request->user()->id,
            ]);
            $newFolder->save();

            $this->auditLogger->record(AuditAction::FolderCreated, $newFolder, [
                'name' => $newFolder->name,
                'parent_id' => $folder->id,
                'classification' => $newFolder->classification->value,
            ]);

            return $newFolder;
        });

        Inertia::flash('success', "Folder \"{$newFolder->name}\" dibuat.");

        return redirect()->to($this->folderFileList->folderUrl($folder));
    }

    public function update(RequestFolderRequest $request, RequestBatch $batch, DocumentRequest $documentRequest, Folder $folder): RedirectResponse
    {
        DB::transaction(function () use ($request, $folder): void {
            $locked = Folder::query()->lockForUpdate()->findOrFail($folder->id);

            if ($request->has('parent_id')) {
                $target = Folder::query()->lockForUpdate()->findOrFail($request->integer('parent_id'));
                Gate::authorize('moveTo', [$locked, $target]);
                $previousParentId = $locked->parent_id;
                $locked->forceFill(['parent_id' => $target->id])->save();
                $this->auditLogger->record(AuditAction::FolderMoved, $locked, ['from_parent_id' => $previousParentId, 'to_parent_id' => $target->id]);

                return;
            }

            Gate::authorize('rename', $locked);
            $previousName = $locked->name;
            $locked->forceFill(['name' => $request->string('name')->trim()->toString()])->save();
            $this->auditLogger->record(AuditAction::FolderRenamed, $locked, ['from' => $previousName, 'to' => $locked->name]);
        });

        Inertia::flash('success', $request->has('parent_id') ? 'Folder dipindahkan.' : 'Nama folder diubah.');

        return redirect()->back();
    }

    /**
     * Folder kosong diarsipkan, bukan dihapus permanen.
     */
    public function destroy(Request $request, RequestBatch $batch, DocumentRequest $documentRequest, Folder $folder): RedirectResponse
    {
        DB::transaction(function () use ($folder): void {
            // Dikunci agar unggahan yang berjalan bersamaan tidak berakhir di folder yang sudah hilang.
            $locked = Folder::query()->lockForUpdate()->findOrFail($folder->id);
            Gate::authorize('archive', $locked);
            $locked->forceFill(['archived_at' => now()])->save();
            $this->auditLogger->record(AuditAction::FolderArchived, $locked, ['name' => $locked->name, 'folder_count' => 1]);
        });

        Inertia::flash('success', "Folder \"{$folder->name}\" dihapus.");

        return redirect()->to($this->folderFileList->folderUrl($folder->parent));
    }
}
