<?php

namespace App\Http\Requests;

use App\Enums\FollowUpType;
use App\Models\Assignment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Mencatat tindak lanjut bertenggat Piagam (F-21): jenis, tanggal penyampaian paling lambat hari ini, dan judul singkat
 * yang wajib untuk temuan berisiko tinggi karena satu penugasan bisa punya beberapa temuan.
 */
class StoreFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageFollowUps', $this->assignment());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(FollowUpType::class)],
            'title' => ['nullable', 'required_if:type,'.FollowUpType::TemuanRisikoTinggi->value, 'string', 'max:255'],
            'delivered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(config('app.business_timezone'))->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Pilih jenis tindak lanjut.',
            'type.enum' => 'Jenis tindak lanjut tidak dikenal.',
            'title.required_if' => 'Judul singkat temuan wajib diisi.',
            'title.max' => 'Judul paling panjang 255 karakter.',
            'delivered_on.required' => 'Tanggal penyampaian wajib diisi.',
            'delivered_on.date_format' => 'Tanggal tidak valid.',
            'delivered_on.before_or_equal' => 'Tanggal penyampaian tidak boleh setelah hari ini.',
        ];
    }

    public function assignment(): Assignment
    {
        return $this->route('assignment');
    }
}
