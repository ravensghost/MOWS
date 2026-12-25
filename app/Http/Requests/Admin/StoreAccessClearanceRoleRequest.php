<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates and authorises creation or update of a Spatie access-clearance role.
 */
class StoreAccessClearanceRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage_access_clearance_roles');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => strtolower(trim((string) $this->input('name', ''))),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $roleId = $this->input('role_id');

        return [
            'role_id' => ['nullable', 'exists:roles,id'],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'name')
                    ->where('guard_name', 'web')
                    ->ignore($roleId),
            ],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['exists:permissions,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => lexicon('val_AccessClearanceRoles_RoleNameRequired', 'Please enter a role name.'),
            'name.unique' => lexicon('val_AccessClearanceRoles_RoleNameUnique', 'That role name already exists.'),
            'permissions.*.exists' => lexicon('val_AccessClearanceRoles_PermissionExists', 'One or more selected permissions could not be found.'),
        ];
    }
}
