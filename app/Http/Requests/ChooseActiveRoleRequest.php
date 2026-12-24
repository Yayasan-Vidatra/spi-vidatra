<?php

namespace App\Http\Requests;

use App\Enums\RoleSlug;
use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Peran aktif yang dipilih di H-20 atau menu akun: hanya peran yang dipegang pengguna itu sendiri (US-55, US-56).
 */
class ChooseActiveRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->holdsMultipleRoles();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::in($this->user()->roles->map(fn (Role $role): string => $role->slug->value))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['role.*' => 'Pilih salah satu peran Anda.'];
    }

    public function role(): RoleSlug
    {
        return RoleSlug::from($this->validated('role'));
    }
}
