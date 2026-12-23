<?php

namespace App\Http\Requests;

use App\Models\UnitDivision;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Menambah bidang di satu unit (US-36). Nama kembar dicek dengan kolasi basis data, yang tidak membedakan huruf besar
 * dan kecil.
 */
class StoreUnitDivisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', UnitDivision::class);
    }

    /**
     * Spasi ganda di tengah nama tidak terlihat di halaman, jadi dirapikan sebelum nama kembar dicek.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['name' => Str::squish((string) $this->string('name'))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'name' => ['required', 'string', 'max:100', Rule::unique('unit_divisions', 'name')->where('unit_id', $this->integer('unit_id'))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'unit_id.required' => 'Pilih unit.',
            'unit_id.exists' => 'Unit tidak ditemukan.',
            'name.required' => 'Isi nama bidang.',
            'name.max' => 'Nama bidang paling panjang 100 karakter.',
            'name.unique' => 'Unit ini sudah punya bidang dengan nama itu.',
        ];
    }
}
