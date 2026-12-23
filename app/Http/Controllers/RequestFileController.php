<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Requests\RequestFileRequest;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\Folder;
use App\Models\RequestBatch;
use App\Services\AuditLogger;
use App\Services\RequestItemFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Mengubah nama dan memindahkan unggahan sendiri di ruang permintaan (US-42).
 */
class RequestFileController extends Controller
{
    public function update(
        RequestFileRequest $request,
        RequestBatch $batch,
        DocumentRequest $documentRequest,
        File $file,
        AuditLogger $auditLogger,
        RequestItemFiles $requestItemFiles,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $file, $auditLogger, $requestItemFiles): void {
            // Dikunci agar tidak berlomba dengan hasil periksa Diterima.
            $locked = File::query()->lockForUpdate()->findOrFail($file->id);
            $requestItemFiles->ensureNotAccepted($locked);
            Gate::authorize('tidy', $locked);
            $previousName = $locked->original_name;
            $previousFolderId = $locked->folder_id;

            if ($request->has('folder_id')) {
                Gate::authorize('uploadFile', Folder::query()->lockForUpdate()->findOrFail($request->folderId()));
            }

            $locked->forceFill(['original_name' => $request->fileName(), 'folder_id' => $request->folderId()])->save();

            if ($locked->folder_id !== $previousFolderId) {
                $auditLogger->record(AuditAction::FileMoved, $locked, [
                    'name' => $locked->original_name,
                    'from_folder_id' => $previousFolderId,
                    'to_folder_id' => $locked->folder_id,
                ]);
            }

            if ($locked->original_name !== $previousName) {
                $requestItemFiles->recordRenamed($locked);
                $auditLogger->record(AuditAction::FileRenamed, $locked, ['from' => $previousName, 'to' => $locked->original_name]);
            }
        });

        Inertia::flash('success', $request->has('folder_id') ? 'Berkas dipindahkan.' : 'Nama berkas diubah.');

        return redirect()->back();
    }
}
