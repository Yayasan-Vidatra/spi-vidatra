<?php

namespace App\Http\Controllers;

use App\Actions\ReviewRequestItem;
use App\Enums\RequestItemStatus;
use App\Http\Requests\ReviewRequestItemRequest;
use App\Models\DocumentRequest;
use App\Models\RequestBatch;
use App\Models\RequestItem;
use App\Services\EvidenceLinks;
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
        EvidenceLinks $evidenceLinks,
    ): RedirectResponse {
        $result = $request->result();

        $reviewed = $reviewRequestItem->handle($request->user(), $item, $result, $request->validated('note'), (int) $request->validated('version_id'));

        Inertia::flash('success', $result === RequestItemStatus::Diterima
            ? "\"{$item->name}\" diterima".$this->evidenceNote($reviewed, $evidenceLinks)
            : "\"{$item->name}\" dikembalikan ke unit untuk diperbaiki.");

        return redirect()->back();
    }

    /**
     * Apa yang terjadi dengan tautan buktinya (US-52, US-53).
     */
    private function evidenceNote(RequestItem $item, EvidenceLinks $evidenceLinks): string
    {
        return match (true) {
            $evidenceLinks->outdatedLinks($item)->isNotEmpty() => '. Tautan buktinya masih memakai versi lama; perbarui dari folder penugasannya bila perlu.',
            $item->documentRequest->batch->assignment_id === null => '.',
            $item->isEvidenceLinkPending() => '. Tautannya ke 04 Bukti Unit tertunda dan disusulkan otomatis.',
            default => ' dan ditautkan ke 04 Bukti Unit.',
        };
    }
}
