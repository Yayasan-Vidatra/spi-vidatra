<?php

namespace App\Http\Controllers;

use App\Actions\ChangeRequestBatchDueDate;
use App\Http\Requests\UpdateRequestBatchDueDateRequest;
use App\Models\RequestBatch;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Ubah tenggat permintaan untuk semua unitnya dari H-17 (US-18).
 */
class RequestBatchDueDateController extends Controller
{
    public function update(UpdateRequestBatchDueDateRequest $request, RequestBatch $batch, ChangeRequestBatchDueDate $changeDueDate): RedirectResponse
    {
        $batch = $changeDueDate->handle($request->user(), $batch, $request->validated('due_date'), $request->validated('reason'));

        Inertia::flash('success', 'Tenggat diubah menjadi '.$batch->due_date->locale('id')->translatedFormat('j F Y').'. PIC unit diberi tahu.');

        return redirect()->route('permintaan-dokumen.show', $batch);
    }
}
