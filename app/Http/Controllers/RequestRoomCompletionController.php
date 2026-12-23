<?php

namespace App\Http\Controllers;

use App\Models\DocumentRequest;
use App\Models\RequestBatch;
use App\Services\RequestRooms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * "Tandai unit selesai" di H-17, untuk ruang yang tidak selesai dengan sendirinya karena tidak punya dokumen tertunggak di
 * daftarnya (PRD r3 Bagian 4, kapan unit dianggap selesai).
 */
class RequestRoomCompletionController extends Controller
{
    public function store(Request $request, RequestBatch $batch, DocumentRequest $documentRequest, RequestRooms $rooms): RedirectResponse
    {
        Gate::authorize('view', $documentRequest);

        DB::transaction(function () use ($request, $documentRequest, $rooms): void {
            $locked = $rooms->lock($documentRequest);
            Gate::authorize('complete', $locked);

            $rooms->complete($locked, $request->user());
        });

        Inertia::flash('success', "{$documentRequest->unit->name} ditandai selesai.");

        return redirect()->back();
    }
}
