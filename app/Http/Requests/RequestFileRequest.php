<?php

namespace App\Http\Requests;

use App\Models\File;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Ubah nama atau pindahkan unggahan sendiri di dalam bidang yang sama (US-42). Ekstensi berkas tidak bisa diubah.
 */
class RequestFileRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('tidy', $this->route('file'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $folder = $this->route('file')->folder;

        return [
            'name' => ['required_without:folder_id', 'string', 'max:240', 'not_regex:/[\\/\\\\:*?"<>|\x00-\x1F\x7F]/u'],
            'folder_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('folders', 'id')->where(fn (Builder $query) => $query
                    ->where('document_request_id', $folder->document_request_id)
                    ->where('unit_division_id', $folder->unit_division_id)
                    ->whereNull('archived_at')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required_without' => 'Nama berkas wajib diisi.',
            'name.max' => 'Nama berkas maksimal 240 karakter.',
            'name.not_regex' => 'Nama berkas tidak boleh memuat karakter / \\ : * ? " < > |.',
            'folder_id.required' => 'Pilih folder tujuan.',
            'folder_id.exists' => 'Folder tujuan tidak ditemukan di bidang ini.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $nameIsTaken = File::query()
                    ->where('folder_id', $this->folderId())
                    ->where('original_name', $this->fileName())
                    ->whereKeyNot($this->route('file')->id)
                    ->exists();

                if ($nameIsTaken) {
                    $validator->errors()->add($this->has('folder_id') ? 'folder_id' : 'name', 'Sudah ada berkas dengan nama ini di folder tujuan.');
                }
            },
        ];
    }

    public function folderId(): int
    {
        return $this->has('folder_id') ? $this->integer('folder_id') : $this->route('file')->folder_id;
    }

    public function fileName(): string
    {
        $currentName = $this->route('file')->original_name;

        return $this->has('folder_id')
            ? $currentName
            : $this->string('name')->trim().'.'.pathinfo($currentName, PATHINFO_EXTENSION);
    }
}
