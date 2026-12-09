<?php

namespace App\Http\Requests;

use App\Models\FollowUp;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Menandai tindak lanjut selesai (F-21) dengan tanggal selesai antara tanggal penyampaian dan hari ini.
 */
class CompleteFollowUpRequest extends FormRequest
{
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
            'completed_on' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.$this->followUp()->delivered_on->toDateString(),
                'before_or_equal:'.now(config('app.business_timezone'))->toDateString(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'completed_on.required' => 'Tanggal selesai wajib diisi.',
            'completed_on.date_format' => 'Tanggal tidak valid.',
            'completed_on.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal penyampaian.',
            'completed_on.before_or_equal' => 'Tanggal selesai tidak boleh setelah hari ini.',
        ];
    }

    public function followUp(): FollowUp
    {
        return $this->route('followUp');
    }
}
