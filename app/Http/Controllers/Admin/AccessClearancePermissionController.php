<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;

class AccessClearancePermissionController extends Controller
{
    /**
     * Verify that the current user is authorised to manage access clearance permissions.
     */
    private function authorisePermissionAccess(): void
    {
        abort_unless(
            auth()->user()?->can('manage_access_clearance_roles'),
            403,
            lexicon('msg_Roles_Unauthorised', 'Unauthorised access to Permission Management.')
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorisePermissionAccess();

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

        return response()->json([
            'status' => 'success',
            'message' => lexicon('msg_Roles_PermissionCreated', 'Permission created successfully!'),
            'data' => $model,
            'redirect' => null,
        ], 200);
    }

    public function destroy(int|string $id): JsonResponse
    {
        $this->authorisePermissionAccess();

        $model = Permission::findOrFail($id);
        $model->delete();

        return response()->json([
            'status' => 'success',
            'message' => lexicon('msg_Roles_PermissionDeleted', 'Permission deleted successfully!'),
            'data' => $model,
            'redirect' => null,
        ], 200);
    }
}