<?php

namespace App\Http\Requests;

use App\Actions\ReopenRequestItem;
use App\Models\RequestItem;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Membuka lagi dokumen yang sudah Diterima (US-45): alasan wajib, dan tenggat perbaikan wajib bila tenggat permintaannya
 * sudah lewat.
 */
class ReopenRequestItemRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('reopen', $this->item());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:'.ReviewRequestItemRequest::MaxNoteLength],
            'correction_due_date' => [
                Rule::requiredIf($this->item()->documentRequest->isPastDue()),
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:'.now(config('app.business_timezone'))->toDateString(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan wajib diisi.',
            'reason.string' => 'Alasan harus berupa teks.',
            'reason.max' => 'Alasan paling panjang '.ReviewRequestItemRequest::MaxNoteLength.' karakter.',
            'correction_due_date.required' => ReopenRequestItem::CorrectionDueDateMessage,
            'correction_due_date.date_format' => 'Tenggat perbaikan tidak valid.',
            'correction_due_date.after_or_equal' => 'Tenggat perbaikan tidak boleh sebelum hari ini.',
        ];
    }

    private function item(): RequestItem
    {
        return $this->route('item');
    }
}
