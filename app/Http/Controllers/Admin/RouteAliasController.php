<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRouteAliasRequest;
use App\Http\Requests\Admin\UpdateRouteAliasRequest;
use App\Models\RouteAlias;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;

/**
 * Manages Blank Core dynamic URL aliases and thematic route masks
 * via the canonical 4-key AJAX JSON contract with optimistic concurrency
 * and immutable AuditLog recording.
 */
class RouteAliasController extends Controller
{
    /**
     * List all configured route aliases.
     */
    public function index(): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_configurations'],
            'msg_RouteAliases_Unauthorised',
            'Unauthorised access to Route Alias Management.'
        );

        $aliases = RouteAlias::query()
            ->orderBy('canonical_path')
            ->orderBy('alias_path')
            ->get();

        return $this->jsonSuccess(
            lexicon('msg_RouteAliases_Loaded', 'Route aliases retrieved successfully.'),
            $aliases
        );
    }

    /**
     * Store a newly created route alias.
     */
    public function store(StoreRouteAliasRequest $request, AuditLogService $auditLogService): JsonResponse
    {
        $alias = RouteAlias::create($request->validated());

        $auditLogService->record(
            $request->user(),
            'route_alias.created',
            $alias,
            "Created route alias '{$alias->alias_path}' -> '{$alias->canonical_path}'."
        );

        return $this->jsonSuccess(
            lexicon('msg_RouteAliases_Created', 'Route alias created successfully.'),
            $alias
        );
    }

    /**
     * Update an existing route alias with optimistic concurrency protection.
     */
    public function update(
        UpdateRouteAliasRequest $request,
        RouteAlias $routeAlias,
        AuditLogService $auditLogService
    ): JsonResponse {
        if ($conflict = $this->checkOptimisticConcurrency($request, $routeAlias)) {
            return $conflict;
        }

        $routeAlias->update($request->validated());

        $auditLogService->record(
            $request->user(),
            'route_alias.updated',
            $routeAlias,
            "Updated route alias '{$routeAlias->alias_path}' -> '{$routeAlias->canonical_path}'."
        );

        return $this->jsonSuccess(
            lexicon('msg_RouteAliases_Updated', 'Route alias updated successfully.'),
            $routeAlias->fresh()
        );
    }

    /**
     * Delete an existing route alias.
     */
    public function destroy(RouteAlias $routeAlias, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_configurations'],
            'msg_RouteAliases_Unauthorised',
            'Unauthorised access to Route Alias Management.'
        );

        $aliasPath = $routeAlias->alias_path;
        $canonicalPath = $routeAlias->canonical_path;
        $model = $routeAlias;

        $routeAlias->delete();

        $auditLogService->record(
            auth()->user(),
            'route_alias.deleted',
            $model,
            "Deleted route alias '{$aliasPath}' -> '{$canonicalPath}'."
        );

        return $this->jsonSuccess(
            lexicon('msg_RouteAliases_Deleted', 'Route alias deleted successfully.')
        );
    }
}
