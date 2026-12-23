<?php

namespace App\Http\Controllers;

use App\Actions\ExtendRequestBatch;
use App\Http\Requests\ExtendRequestBatchRequest;
use App\Models\DocumentRequest;
use App\Models\RequestBatch;
use App\Models\UnitDivision;
use App\Services\RequestFormOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menambah unit, bidang, atau dokumen ke permintaan yang berjalan (US-46).
 */
class RequestAdditionController extends Controller
{
    public function create(RequestBatch $batch, RequestFormOptions $options): Response|RedirectResponse
    {
        Gate::authorize('view', $batch);
        Gate::authorize('conduct', $batch);

        if ($batch->isPastDue()) {
            Inertia::flash('warning', ExtendRequestBatch::PastDueMessage);

            return redirect()->route('permintaan-dokumen.show', $batch);
        }

        return Inertia::render('PermintaanDokumen/Tambah', [
            ...$options->all(),
            'batch' => ['id' => $batch->id, 'name' => $batch->name, 'due_date' => $batch->due_date->toDateString()],
            'rooms' => $batch->documentRequests()->with('divisions')->get()->map(fn (DocumentRequest $documentRequest): array => [
                'unit_id' => $documentRequest->unit_id,
                'divisions' => $documentRequest->divisions->map(fn (UnitDivision $division): array => $division->only(['id', 'name'])),
            ]),
        ]);
    }

    public function store(ExtendRequestBatchRequest $request, RequestBatch $batch, ExtendRequestBatch $extendRequestBatch): RedirectResponse
    {
        $extendRequestBatch->handle($request->user(), $batch, $request->units());

        Inertia::flash('success', 'Tambahan disimpan. Unit yang mendapat tambahan diberi tahu.');

        return redirect()->route('permintaan-dokumen.show', $batch);
    }
}
