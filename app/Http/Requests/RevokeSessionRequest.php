<?php

namespace App\Http\Requests;

use App\Models\ActiveSession;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Pencabutan satu sesi (session_key dari daftar) atau semua sesi seorang pengguna, dengan alasan wajib (US-04).
 */
class RevokeSessionRequest extends FormRequest
{
    public const int MaxReasonLength = 500;

    public function authorize(): bool
    {
        return $this->user()->can('revoke', ActiveSession::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'session_key' => ['nullable', 'string', 'size:64'],
            'reason' => ['required', 'string', 'max:'.self::MaxReasonLength],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan pencabutan wajib diisi.',
            'reason.max' => 'Alasan paling panjang '.self::MaxReasonLength.' karakter.',
        ];
    }
}
