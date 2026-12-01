<?php

namespace App\Http\Requests;

use App\Models\Assignment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Membuka kembali penugasan yang ditutup (US-08): untuk sementara langsung oleh Dewan Pengawas dengan alasan wajib
 * yang dicatat di log dan dikirim ke Kepala SPI (log deviasi, sampai alur pengajuan di Langkah 4).
 */
class ReopenAssignmentRequest extends FormRequest
{
    public const int MaxReasonLength = 500;

    public function authorize(): bool
    {
        return $this->user()->can('reopen', $this->assignment());
    }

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
            'reason.required' => 'Alasan mengajukan buka kembali penugasan wajib diisi.',
            'reason.string' => 'Alasan harus berupa teks.',
            'reason.max' => 'Alasan paling panjang '.self::MaxReasonLength.' karakter.',
        ];
    }

    public function assignment(): Assignment
    {
        return $this->route('assignment');
    }
}
