<?php

namespace App\Http\Requests;

use App\Models\FileLink;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Saringan di halaman Tautkan dokumen (US-51).
 */
class FileLinkCandidatesRequest extends FormRequest
{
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
            'q' => ['nullable', 'string', 'max:100'],
            'unit' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array{q: string|null, unit: int|null}
     */
    public function filters(): array
    {
        return [
            'q' => $this->filled('q') ? $this->string('q')->trim()->toString() : null,
            'unit' => $this->filled('unit') ? $this->integer('unit') : null,
        ];
    }
}
