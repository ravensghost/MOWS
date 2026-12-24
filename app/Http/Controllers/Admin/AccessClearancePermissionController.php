<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;

/**
 * Manages creation and deletion of Spatie access-clearance permissions
 * with immutable AuditLog recording.
 */
class AccessClearancePermissionController extends Controller
{
    /**
     * Create a new web-guard Spatie permission.
     */
    public function store(Request $request, AuditLogService $auditLogService): JsonResponse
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

        $auditLogService->record(
            $request->user(),
            'permission.created',
            $model,
            "Created Spatie permission '{$model->name}'."
        );

        return $this->jsonSuccess(
            lexicon('msg_AccessClearanceRoles_PermissionCreated', 'Permission created successfully!'),
            $model
        );
    }

    /**
     * Delete an existing Spatie permission.
     */
    public function destroy(AuditLogService $auditLogService, int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            'manage_access_clearance_roles',
            'msg_AccessClearanceRoles_Unauthorised',
            'Unauthorised access to Permission Management.'
        );

        $model = Permission::findOrFail($id);
        $permissionName = $model->name;
        $model->delete();

        $auditLogService->record(
            auth()->user(),
            'permission.deleted',
            $model,
            "Deleted Spatie permission '{$permissionName}'."
        );

        return $this->jsonSuccess(
            lexicon('msg_AccessClearanceRoles_PermissionDeleted', 'Permission deleted successfully!'),
            $model
        );
    }
}
