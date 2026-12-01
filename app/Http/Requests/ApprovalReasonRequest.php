<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Alasan wajib untuk pengajuan yang menunggu Dewan Pengawas di H-09 (Langkah 4a), misalnya hapus permanen atau hapus
 * berkas milik orang lain. Turunannya memeriksa hak mengajukan sebelum alasan divalidasi.
 */
abstract class ApprovalReasonRequest extends FormRequest
{
    public const int MaxReasonLength = 500;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:'.self::MaxReasonLength],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan pengajuan wajib diisi.',
            'reason.string' => 'Alasan harus berupa teks.',
            'reason.max' => 'Alasan paling panjang '.self::MaxReasonLength.' karakter.',
        ];
    }
}
