<?php

namespace App\Http\Requests;

use App\Models\ApprovalRequest;
use App\Models\Share;
use App\Services\TwoFactorAuthenticator;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Menyetujui atau menolak pengajuan di H-09, yaitu berbagi Rahasia (US-20) atau pengajuan lain (US-22, Langkah 4a),
 * dengan kode 2FA aplikasi; kode cadangan tidak diterima. Alasan wajib saat menolak dan saat anggota memutuskan sebagai
 * pengganti Ketua.
 */
class DecisionRequest extends FormRequest
{
    public const string Approve = 'setujui';

    public const string Reject = 'tolak';

    public const int MaxReasonLength = 500;

    public function authorize(): bool
    {
        return $this->user()->can('decide', $this->decisionSubject());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $reasonIsRequired = $this->input('decision') === self::Reject || $this->decisionSubject()->needsSubstituteReason($this->user());

        return [
            'decision' => ['required', Rule::in([self::Approve, self::Reject])],
            'code' => ['required', 'digits:6'],
            'reason' => [$reasonIsRequired ? 'required' : 'nullable', 'string', 'max:'.self::MaxReasonLength],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(TwoFactorAuthenticator $twoFactor): array
    {
        return [
            function (Validator $validator) use ($twoFactor): void {
                if ($validator->errors()->isEmpty() && ! $twoFactor->verifyCode($this->user(), $this->input('code'))) {
                    $validator->errors()->add('code', 'Kode tidak valid.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'decision.required' => 'Pilih setujui atau tolak.',
            'code.required' => 'Masukkan kode 6 digit dari aplikasi autentikator.',
            'code.digits' => 'Kode harus 6 digit angka.',
            'reason.required' => $this->input('decision') === self::Reject
                ? 'Alasan penolakan wajib diisi.'
                : 'Ketua Dewan Pengawas tidak terkait dengan pengajuan ini. Isi alasan Anda memutuskan sebagai pengganti Ketua.',
            'reason.max' => 'Alasan paling panjang '.self::MaxReasonLength.' karakter.',
        ];
    }

    public function decisionSubject(): Share|ApprovalRequest
    {
        return $this->route('share') ?? $this->route('approvalRequest');
    }

    public function approves(): bool
    {
        return $this->validated('decision') === self::Approve;
    }
}
