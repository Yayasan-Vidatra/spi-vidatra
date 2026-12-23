<?php

namespace App\Http\Controllers;

use App\Actions\ReopenRequestItem;
use App\Http\Requests\ReopenRequestItemRequest;
use App\Models\DocumentRequest;
use App\Models\RequestBatch;
use App\Models\RequestItem;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Auditor membuka lagi dokumen yang sudah Diterima dari H-17 (US-45).
 */
class RequestItemReopenController extends Controller
{
    public function store(
        ReopenRequestItemRequest $request,
        RequestBatch $batch,
        DocumentRequest $documentRequest,
        RequestItem $item,
        ReopenRequestItem $reopenRequestItem,
    ): RedirectResponse {
        $reopenRequestItem->handle($request->user(), $item, $request->validated('reason'), $request->validated('correction_due_date'));

        Inertia::flash('success', "\"{$item->name}\" dibuka lagi. Unit diberi tahu untuk memperbaikinya.");

        return redirect()->back();
    }
}
