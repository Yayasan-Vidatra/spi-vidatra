<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\RequestBatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Alamat lama H-07 dan H-08, misalnya dari surel, dialihkan ke Permintaan Dokumen setelah pemeriksaan akses yang sama
 * dengan halaman tujuannya.
 */
class LegacyRequestUrlController extends Controller
{
    public function unitIndex(): RedirectResponse
    {
        Gate::authorize('viewAny', RequestBatch::class);

        return redirect()->route('permintaan-dokumen.index');
    }

    public function unitShow(DocumentRequest $documentRequest): RedirectResponse
    {
        return $this->toRoom($documentRequest);
    }

    public function assignmentIndex(Assignment $assignment): RedirectResponse
    {
        Gate::authorize('view', $assignment);

        return redirect()->route('permintaan-dokumen.index', ['penugasan' => $assignment->id]);
    }

    public function assignmentCreate(Assignment $assignment): RedirectResponse
    {
        Gate::authorize('view', $assignment);
        Gate::authorize('create', RequestBatch::class);

        return redirect()->route('permintaan-dokumen.create', ['penugasan' => $assignment->id]);
    }

    public function assignmentShow(Assignment $assignment, DocumentRequest $documentRequest): RedirectResponse
    {
        return $this->toRoom($documentRequest);
    }

    private function toRoom(DocumentRequest $documentRequest): RedirectResponse
    {
        Gate::authorize('view', $documentRequest);

        return redirect()->route('permintaan-dokumen.ruang.show', [$documentRequest->request_batch_id, $documentRequest]);
    }
}
