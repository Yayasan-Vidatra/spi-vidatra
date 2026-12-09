<?php

namespace App\Http\Requests;

use App\Models\FollowUp;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Mengubah tanggal penyampaian atau judul tindak lanjut yang belum selesai (F-21), dengan alasan wajib yang dicatat di
 * log. Tenggat dihitung ulang dari tanggal baru.
 */
class UpdateFollowUpRequest extends FormRequest
{
    public const int MaxReasonLength = 500;

    public function authorize(): bool
    {
        return $this->user()->can('manageFollowUps', $this->followUp()->assignment) && ! $this->followUp()->isCompleted();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => [$this->followUp()->title === null ? 'nullable' : 'required', 'string', 'max:255'],
            'delivered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(config('app.business_timezone'))->toDateString()],
            'reason' => ['required', 'string', 'max:'.self::MaxReasonLength],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul singkat temuan wajib diisi.',
            'delivered_on.required' => 'Tanggal penyampaian wajib diisi.',
            'delivered_on.date_format' => 'Tanggal tidak valid.',
            'delivered_on.before_or_equal' => 'Tanggal penyampaian tidak boleh setelah hari ini.',
            'reason.required' => 'Alasan perubahan wajib diisi.',
            'reason.max' => 'Alasan paling panjang '.self::MaxReasonLength.' karakter.',
        ];
    }

    public function followUp(): FollowUp
    {
        return $this->route('followUp');
    }
}
