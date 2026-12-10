<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;

class AccessClearancePermissionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            'manage_access_clearance_roles',
            'msg_AccessClearanceRoles_Unauthorised',
            'Unauthorised access to Permission Management.'
        );

        $request->merge([
            'name' => strtolower(trim((string) $request->input('name', ''))),
        ]);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('permissions', 'name')->where('guard_name', 'web'),
            ],
        ]);

        $model = Permission::create([
            'name' => $validated['name'],
            'guard_name' => 'web',
        ]);

        return $this->jsonSuccess(
            lexicon('msg_AccessClearanceRoles_PermissionCreated', 'Permission created successfully!'),
            $model
        );
    }

    public function destroy(int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            'manage_access_clearance_roles',
            'msg_AccessClearanceRoles_Unauthorised',
            'Unauthorised access to Permission Management.'
        );

        $model = Permission::findOrFail($id);
        $model->delete();

        return $this->jsonSuccess(
            lexicon('msg_AccessClearanceRoles_PermissionDeleted', 'Permission deleted successfully!'),
            $model
        );
    }
}