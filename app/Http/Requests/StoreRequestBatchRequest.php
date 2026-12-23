<?php

namespace App\Http\Requests;

use App\Models\RequestBatch;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Permintaan dokumen baru (US-38): nama, tenggat, unit dan bidangnya, serta daftar dokumen dan penugasan terkait yang
 * boleh kosong.
 */
class StoreRequestBatchRequest extends RequestBatchContentRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', RequestBatch::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(config('app.business_timezone'))->toDateString()],
            'assignment_id' => ['nullable', 'integer', Rule::in(RequestBatch::linkableAssignments($this->user())->modelKeys())],
            ...$this->contentRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama permintaan wajib diisi.',
            'name.max' => 'Nama permintaan maksimal 150 karakter.',
            'description.max' => 'Keterangan maksimal 1000 karakter.',
            'due_date.required' => 'Tenggat wajib diisi.',
            'due_date.date_format' => 'Tenggat tidak valid.',
            'due_date.after_or_equal' => 'Tenggat tidak boleh sebelum hari ini.',
            'assignment_id.in' => 'Penugasan ini tidak bisa dikaitkan. Pilih penugasan aktif tempat Anda ditunjuk.',
            ...parent::messages(),
        ];
    }

    /**
     * @return array{name: string, description: string|null, due_date: string, assignment_id: int|null}
     */
    public function details(): array
    {
        return [
            'name' => $this->validated('name'),
            'description' => $this->validated('description'),
            'due_date' => $this->validated('due_date'),
            'assignment_id' => $this->filled('assignment_id') ? $this->integer('assignment_id') : null,
        ];
    }

    protected function existingRooms(): Collection
    {
        return collect();
    }
}
