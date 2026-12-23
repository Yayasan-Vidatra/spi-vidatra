<?php

namespace App\Http\Requests;

use App\Models\UnitDivision;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Mengganti nama bidang, atau menonaktifkan dan mengaktifkannya lagi (US-36). Bidang kepala unit selalu aktif.
 */
class UpdateUnitDivisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', UnitDivision::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge(['name' => Str::squish((string) $this->string('name'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $division = $this->division();

        return [
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('unit_divisions', 'name')->where('unit_id', $division->unit_id)->ignore($division)],
            'is_active' => ['sometimes', 'required', 'boolean', Rule::when($division->is_head, ['accepted'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Isi nama bidang.',
            'name.max' => 'Nama bidang paling panjang 100 karakter.',
            'name.unique' => 'Unit ini sudah punya bidang dengan nama itu.',
            'is_active.accepted' => 'Bidang kepala unit tidak bisa dinonaktifkan.',
        ];
    }

    public function division(): UnitDivision
    {
        return $this->route('division');
    }
}
