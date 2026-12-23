<?php

namespace App\Http\Requests;

use App\Models\UnitDivision;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Menambah pemegang bidang (US-35): hanya PIC aktif dari unit bidang itu, dan hanya di bidang yang aktif.
 */
class StoreUnitDivisionHolderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', UnitDivision::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $division = $this->division();

        return [
            'user_id' => [
                'bail',
                'required',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($division): void {
                    if (! $division->is_active) {
                        $fail('Bidang ini nonaktif. Aktifkan dulu untuk menambah pemegang.');
                    }
                },
                Rule::in($division->unit->picUsers()->pluck('id')),
                Rule::unique('unit_division_user', 'user_id')->where('unit_division_id', $division->id),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Pilih PIC.',
            'user_id.in' => 'Hanya PIC aktif dari unit ini yang bisa dipilih.',
            'user_id.unique' => 'PIC ini sudah memegang bidang ini.',
        ];
    }

    public function division(): UnitDivision
    {
        return $this->route('division');
    }
}
