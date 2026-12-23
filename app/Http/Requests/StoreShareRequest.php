<?php

namespace App\Http\Requests;

use App\Enums\RoleSlug;
use App\Enums\SharePermission;
use App\Models\File;
use App\Models\Folder;
use App\Models\Share;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Membagikan folder atau berkas (US-19, UC-09). Auditor hanya berbagi ke sesama Auditor SPI; penerima di luar tim SPI
 * hanya mendapat hak baca dan hanya untuk PDF atau gambar (dibaca ber-watermark, US-21); izin unduh hanya untuk
 * Peninjau Tamu; Peninjau Tamu tidak bisa diberi akses ke penugasan yang sudah ditutup karena penutupan mencabut
 * aksesnya.
 */
class StoreShareRequest extends FormRequest
{
    public const string RecipientUser = 'pengguna';

    public const string RecipientRole = 'peran';

    public const string RecipientUnit = 'unit';

    public function authorize(): Response
    {
        return Gate::inspect('share', $this->shareable());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'recipient_type' => ['required', Rule::in([self::RecipientUser, self::RecipientRole, self::RecipientUnit])],
            'recipient_user_id' => ['exclude_unless:recipient_type,'.self::RecipientUser, 'required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'recipient_role' => ['exclude_unless:recipient_type,'.self::RecipientRole, 'required', Rule::in(array_map(fn (RoleSlug $roleSlug): string => $roleSlug->value, Share::RecipientRoles))],
            'recipient_unit_id' => ['exclude_unless:recipient_type,'.self::RecipientUnit, 'required', 'integer', Rule::exists('units', 'id')],
            'permission' => ['required', Rule::enum(SharePermission::class)],
            'allow_download' => ['boolean'],
            'expires_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Share::today()],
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

                $recipientUser = $this->recipientUser();

                if ($recipientUser !== null && ($recipientUser->is($this->user()) || $recipientUser->seesAllAssignments()
                    || ! collect(Share::RecipientUserRoles)->contains(fn (RoleSlug $roleSlug): bool => $recipientUser->hasRole($roleSlug)))) {
                    $validator->errors()->add('recipient_user_id', 'Pengguna ini tidak bisa menerima berbagi. Dewan Pengawas dan Kepala SPI sudah melihat semua folder.');

                    return;
                }

                $isOutsideSpi = $this->newShare()->isForOutsideSpi();

                if ($isOutsideSpi && ! $this->user()->seesAllAssignments()) {
                    $validator->errors()->add('recipient_type', 'Auditor hanya bisa berbagi ke sesama Auditor SPI.');
                } elseif ($isOutsideSpi && $this->enum('permission', SharePermission::class) !== SharePermission::Baca) {
                    $validator->errors()->add('permission', 'Penerima di luar tim SPI hanya bisa diberi hak baca.');
                } elseif ($isOutsideSpi && $this->shareable() instanceof File && ! $this->shareable()->currentVersion->isPreviewable()) {
                    $validator->errors()->add('recipient_type', 'Penerima di luar tim SPI hanya membaca PDF atau gambar di browser. Bagikan versi PDF berkas ini.');
                } elseif ($recipientUser?->hasRole(RoleSlug::PeninjauTamu) && (bool) $this->newShare()->assignment()?->isClosed()) {
                    $validator->errors()->add('recipient_user_id', 'Penugasan sudah ditutup, jadi Peninjau Tamu tidak bisa diberi akses.');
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
            'recipient_type.required' => 'Pilih jenis penerima.',
            'recipient_user_id.required' => 'Pilih pengguna penerima.',
            'recipient_user_id.exists' => 'Pengguna penerima tidak ditemukan atau tidak aktif.',
            'recipient_role.required' => 'Pilih peran penerima.',
            'recipient_role.in' => 'Peran ini tidak bisa dipilih sebagai penerima.',
            'recipient_unit_id.required' => 'Pilih unit penerima.',
            'recipient_unit_id.exists' => 'Unit tidak ditemukan.',
            'permission.required' => 'Pilih hak penerima.',
            'expires_on.required' => 'Tanggal kedaluwarsa wajib diisi.',
            'expires_on.date_format' => 'Tanggal kedaluwarsa tidak valid.',
            'expires_on.after_or_equal' => 'Tanggal kedaluwarsa paling cepat hari ini.',
        ];
    }

    public function shareable(): Folder|File
    {
        return $this->route('folder') ?? $this->route('file');
    }

    /**
     * The share as requested, not yet saved; its status is decided by CreateShare.
     */
    public function newShare(): Share
    {
        $recipientUser = $this->recipientUser();

        return (new Share)
            ->forceFill([
                'recipient_user_id' => $recipientUser?->id,
                'recipient_role' => $this->validated('recipient_role'),
                'recipient_unit_id' => $this->validated('recipient_unit_id'),
                'permission' => $this->validated('permission'),
                'allow_download' => $this->boolean('allow_download') && (bool) $recipientUser?->hasRole(RoleSlug::PeninjauTamu),
                'expires_on' => $this->validated('expires_on'),
                'shared_by' => $this->user()->id,
            ])
            ->setRelation('recipientUser', $recipientUser)
            ->shareable()->associate($this->shareable());
    }

    private function recipientUser(): ?User
    {
        $userId = $this->validated('recipient_user_id');

        return $userId === null ? null : User::query()->with('roles')->find($userId);
    }
}
