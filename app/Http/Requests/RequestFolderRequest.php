<?php

namespace App\Http\Requests;

use App\Models\Folder;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Folder baru di dalam folder rute (POST), atau ubah nama dan pindah folder rute (PATCH), di dalam satu bidang ruang
 * permintaan (US-41, US-42).
 */
class RequestFolderRequest extends FormRequest
{
    public function authorize(): Response
    {
        $folder = $this->route('folder');

        return match (true) {
            $this->isMethod('post') => Gate::inspect('createSubfolder', $folder),
            $this->has('parent_id') => Gate::inspect('move', $folder),
            default => Gate::inspect('rename', $folder),
        };
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $folder = $this->route('folder');

        return [
            'name' => [$this->isMethod('post') ? 'required' : 'required_without:parent_id', 'string', 'max:100'],
            'parent_id' => [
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
            'name.required' => 'Nama folder wajib diisi.',
            'name.required_without' => 'Nama folder wajib diisi.',
            'name.max' => 'Nama folder maksimal 100 karakter.',
            'parent_id.required' => 'Pilih folder tujuan.',
            'parent_id.exists' => 'Folder tujuan tidak ditemukan di bidang ini.',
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

                $folder = $this->route('folder');
                $isNew = $this->isMethod('post');
                $target = match (true) {
                    $isNew => $folder,
                    $this->has('parent_id') => Folder::query()->findOrFail($this->integer('parent_id')),
                    default => $folder->parent,
                };

                if (! $isNew && $target->isSameOrDescendantOf($folder)) {
                    $validator->errors()->add('parent_id', 'Folder tidak bisa dipindah ke dalam dirinya sendiri atau subfoldernya.');

                    return;
                }

                $nameIsTaken = $target->children()
                    ->whereNull('archived_at')
                    ->where('name', $this->has('name') ? $this->string('name')->trim()->toString() : $folder->name)
                    ->when(! $isNew, fn ($siblings) => $siblings->whereKeyNot($folder->id))
                    ->exists();

                if ($nameIsTaken) {
                    $validator->errors()->add($this->has('parent_id') ? 'parent_id' : 'name', 'Sudah ada folder dengan nama ini di folder tujuan.');
                }
            },
        ];
    }
}
