<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates and authorises updating a member's assigned Spatie role.
 */
class UpdateUserRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage_users');
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('role') && $this->input('role') !== null) {
            $this->merge([
                'role' => trim((string) $this->input('role')),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'role' => [
                'required',
                'string',
                'max:255',
                Rule::exists('roles', 'name')->where('guard_name', 'web'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.required' => lexicon('val_Users_RoleRequired', 'Please select a role to assign.'),
            'role.exists' => lexicon('val_Users_RoleExists', 'The selected role does not exist.'),
        ];
    }
}
