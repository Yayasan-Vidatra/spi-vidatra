<?php

namespace App\Http\Controllers;

use App\Actions\ReviewRequestItem;
use App\Enums\RequestItemStatus;
use App\Http\Requests\ReviewRequestItemRequest;
use App\Models\DocumentRequest;
use App\Models\RequestBatch;
use App\Models\RequestItem;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Auditor memeriksa slot dari H-17: Diterima atau Perlu Perbaikan (US-44).
 */
class RequestItemReviewController extends Controller
{
    public function store(
        ReviewRequestItemRequest $request,
        RequestBatch $batch,
        DocumentRequest $documentRequest,
        RequestItem $item,
        ReviewRequestItem $reviewRequestItem,
    ): RedirectResponse {
        $result = $request->result();

        $reviewRequestItem->handle($request->user(), $item, $result, $request->validated('note'), (int) $request->validated('version_id'));

        Inertia::flash('success', $result === RequestItemStatus::Diterima
            ? "\"{$item->name}\" diterima".($batch->assignment_id === null ? '.' : ' dan sedang disalin ke 04 Bukti Unit.')
            : "\"{$item->name}\" dikembalikan ke unit untuk diperbaiki.");

        return redirect()->back();
    }
}
