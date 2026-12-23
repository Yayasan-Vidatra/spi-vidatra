<?php

namespace App\Http\Requests;

use App\Actions\ExtendRequestBatch;
use App\Models\RequestBatch;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Tambahan unit, bidang, atau dokumen untuk permintaan yang berjalan (US-46). Ditolak selama tenggatnya sudah lewat.
 */
class ExtendRequestBatchRequest extends RequestBatchContentRequest
{
    public function authorize(): Response
    {
        return Gate::allows('view', $this->batch())
            ? Gate::inspect('conduct', $this->batch())
            : Response::denyAsNotFound();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->contentRules();
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->batch()->isPastDue()) {
                    $validator->errors()->add('units', ExtendRequestBatch::PastDueMessage);
                }
            },
            ...parent::after(),
        ];
    }

    protected function existingRooms(): Collection
    {
        return $this->batch()->documentRequests()->with(['divisions', 'requestedItems'])->get()->keyBy('unit_id');
    }

    private function batch(): RequestBatch
    {
        return $this->route('batch');
    }
}
