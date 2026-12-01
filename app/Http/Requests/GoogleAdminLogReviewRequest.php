<?php

namespace App\Http\Requests;

use App\Models\AuditLog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Catatan hasil tinjauan log admin Google oleh Dewan Pengawas (US-27).
 */
class GoogleAdminLogReviewRequest extends FormRequest
{
    public const int MaxNotesLength = 2000;

    public function authorize(): bool
    {
        return $this->user()->can('oversee', AuditLog::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reviewed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(config('app.business_timezone'))->toDateString()],
            'has_findings' => ['required', 'boolean'],
            'notes' => ['required', 'string', 'max:'.self::MaxNotesLength],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reviewed_on.required' => 'Tanggal tinjauan wajib diisi.',
            'reviewed_on.before_or_equal' => 'Tanggal tinjauan tidak boleh di masa depan.',
            'has_findings.required' => 'Pilih ada atau tidak ada temuan.',
            'notes.required' => 'Catatan hasil tinjauan wajib diisi.',
            'notes.max' => 'Catatan paling panjang '.self::MaxNotesLength.' karakter.',
        ];
    }
}
