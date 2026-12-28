<?php

namespace App\Http\Requests;

use App\Models\FileLink;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Dokumen yang dipilih untuk ditautkan (US-51). Hak atas setiap dokumen dicek ulang di LinkDocuments setelah barisnya dikunci.
 */
class StoreFileLinksRequest extends FormRequest
{
    public const int MaxItems = 100;

    public function authorize(): bool
    {
        return $this->user()->can('create', [FileLink::class, $this->route('folder')]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'max:'.self::MaxItems],
            'items.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Pilih minimal satu dokumen.',
            'items.max' => 'Maksimal '.self::MaxItems.' dokumen sekaligus.',
            'items.*' => 'Pilihan dokumen tidak valid. Muat ulang halaman.',
        ];
    }

    /**
     * @return list<int>
     */
    public function itemIds(): array
    {
        return array_values(array_map(intval(...), $this->validated('items')));
    }
}
