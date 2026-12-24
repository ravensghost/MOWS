<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TableOfContent;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Manages Spatie access-clearance roles, permission synchronisation,
 * core webmaster protection, and immutable AuditLog recording.
 */
class AccessClearanceRoleController extends Controller
{
    /**
     * Display the Access Clearance Roles management hub.
     */
    public function index(): View
    {
        $this->authoriseAccess(
            'manage_access_clearance_roles',
            'msg_AccessClearanceRoles_Unauthorised',
            'Unauthorised access to Role Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/access-clearance-roles');

        $roles = Role::with('permissions')->orderBy('name')->get();
        $allPermissions = Permission::orderBy('name')->get();

        $entries = TableOfContent::orderBy('display_location')
            ->orderBy('group_sort_order')
            ->orderBy('entry_sort_order')
            ->get();

        return view('admin.access_clearance_roles', [
            'systemBook' => $systemBook,
            'roles' => $roles,
            'allPermissions' => $allPermissions,
            'entries' => $entries,
            'navigationLinks' => $entries,
        ]);
    }

    /**
     * Create or update a Spatie role and synchronise its assigned permissions.
     */
    public function store(Request $request, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            'manage_access_clearance_roles',
            'msg_AccessClearanceRoles_Unauthorised',
            'Unauthorised access to Role Management.'
        );

        $roleId = $request->input('role_id');

        $request->merge([
            'name' => strtolower(trim((string) $request->input('name', ''))),
        ]);

        $validated = $request->validate([
            'role_id' => 'nullable|exists:roles,id',
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'name')
                    ->where('guard_name', 'web')
                    ->ignore($roleId),
            ],
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        $permissionIds = $validated['permissions'] ?? [];
        $permissionModels = Permission::whereIn('id', $permissionIds)->get();
        $permissionNames = $permissionModels->pluck('name')->implode(', ') ?: 'none';

        if ($roleId) {
            $role = Role::findOrFail($roleId);
            $previousName = $role->name;

            // Prevent renaming the core webmaster role while still allowing permission sync
            $newName = $role->name === 'webmaster'
                ? 'webmaster'
                : $validated['name'];

            $role->update(['name' => $newName]);
            $role->syncPermissions($permissionModels);

            $auditLogService->record(
                $request->user(),
                'role.updated',
                $role,
                "Updated role '{$previousName}' -> '{$newName}' (permissions: {$permissionNames})."
            );

            return $this->jsonSuccess(
                lexicon('msg_AccessClearanceRoles_RoleUpdated', 'Role updated successfully!'),
                $role->load('permissions')
            );
        }

        $role = Role::create([
            'name' => $validated['name'],
            'guard_name' => 'web',
        ]);
        $role->syncPermissions($permissionModels);

        $auditLogService->record(
            $request->user(),
            'role.created',
            $role,
            "Created role '{$role->name}' (permissions: {$permissionNames})."
        );

        return $this->jsonSuccess(
            lexicon('msg_AccessClearanceRoles_RoleCreated', 'Role created successfully!'),
            $role->load('permissions')
        );
    }

    /**
     * Delete a custom Spatie role (core webmaster role is protected).
     */
    public function destroy(AuditLogService $auditLogService, int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            'manage_access_clearance_roles',
            'msg_AccessClearanceRoles_Unauthorised',
            'Unauthorised access to Role Management.'
        );

        $model = Role::findOrFail($id);

        if ($model->name === 'webmaster') {
            return $this->jsonError(
                lexicon('msg_AccessClearanceRoles_CannotDeleteWebmaster', 'Cannot delete the Webmaster role.'),
                403
            );
        }

        $roleName = $model->name;
        $model->delete();

        $auditLogService->record(
            auth()->user(),
            'role.deleted',
            $model,
            "Deleted role '{$roleName}'."
        );

        return $this->jsonSuccess(
            lexicon('msg_AccessClearanceRoles_RoleDeleted', 'Role deleted successfully!'),
            $model
        );
    }
}
