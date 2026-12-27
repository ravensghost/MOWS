<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreTableOfContentParameterRequest;
use App\Http\Requests\Admin\UpdateTableOfContentParameterRequest;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/**
 * Manages Table of Contents parameter lookup options (`display_location`,
 * `access_clearance`, `group`) with locked Blank Core guardrails and
 * optimistic concurrency protection.
 */
class TableOfContentParameterController extends Controller
{
    /**
     * Core navigation parameter modes whose values are required by the rendering shell.
     *
     * @var array<int, string>
     */
    private const LOCKED_PARAMETER_MODES = [
        'display_location',
        'access_clearance',
    ];

    /**
     * Display the Table of Contents parameter options manager.
     */
    public function index(): View
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/table-of-contents/options');

        $parameters = TableOfContentParameter::orderBy('parameter_mode')
            ->orderBy('parameter_sort_order')
            ->get();

        return view('admin.table_of_content_parameters', [
            'parameters' => $parameters,
            'systemBook' => $systemBook,
        ]);
    }

    /**
     * Store a newly created navigation parameter option.
     */
    public function store(StoreTableOfContentParameterRequest $request, AuditLogService $auditLogService): JsonResponse
    {
        $parameter = TableOfContentParameter::create($request->validated());

        $this->forgetCaches(TableOfContent::CACHE_KEY);

        $auditLogService->record(
            $request->user(),
            'toc_parameter.created',
            $parameter,
            "Created navigation parameter [{$parameter->parameter_mode}] '{$parameter->parameter_value}'."
        );

        return $this->jsonSuccess(
            lexicon('msg_TableOfContents_OptionAdded', 'Navigation parameter added successfully.'),
            $parameter
        );
    }

    /**
     * Update an existing navigation parameter option with optimistic concurrency protection.
     */
    public function update(
        UpdateTableOfContentParameterRequest $request,
        TableOfContentParameter $parameter,
        AuditLogService $auditLogService
    ): JsonResponse {
        if ($conflict = $this->checkOptimisticConcurrency($request, $parameter)) {
            return $conflict;
        }

        $validated = $request->validated();

        if ($this->isLockedCoreParameter($parameter)) {
            $modeChanged = strtolower(trim((string) $validated['parameter_mode'])) !== strtolower(trim((string) $parameter->parameter_mode));
            $valueChanged = strtolower(trim((string) $validated['parameter_value'])) !== strtolower(trim((string) $parameter->parameter_value));

            if ($modeChanged || $valueChanged) {
                return $this->jsonError(
                    lexicon(
                        'msg_TableOfContents_CoreParameterLocked',
                        'Core display_location and access_clearance parameter keys are locked and cannot be renamed or reassigned.'
                    ),
                    422
                );
            }
        }

        $parameter->update($validated);

        $this->forgetCaches(TableOfContent::CACHE_KEY);

        $auditLogService->record(
            $request->user(),
            'toc_parameter.updated',
            $parameter,
            "Updated navigation parameter [{$parameter->parameter_mode}] '{$parameter->parameter_value}'."
        );

        return $this->jsonSuccess(
            lexicon('msg_TableOfContents_OptionUpdated', 'Navigation parameter updated successfully.'),
            $parameter->fresh()
        );
    }

    /**
     * Remove a navigation parameter option from storage.
     */
    public function destroy(
        TableOfContentParameter $parameter,
        AuditLogService $auditLogService
    ): JsonResponse {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        if ($this->isLockedCoreParameter($parameter)) {
            return $this->jsonError(
                lexicon(
                    'msg_TableOfContents_CoreParameterLockedDelete',
                    'Core display_location and access_clearance navigation parameters are protected and cannot be deleted.'
                ),
                422
            );
        }

        $model = $parameter;
        $mode = $parameter->parameter_mode;
        $value = $parameter->parameter_value;

        $parameter->delete();

        $this->forgetCaches(TableOfContent::CACHE_KEY);

        $auditLogService->record(
            auth()->user(),
            'toc_parameter.deleted',
            $model,
            "Deleted navigation parameter [{$mode}] '{$value}'."
        );

        return $this->jsonSuccess(
            lexicon('msg_TableOfContents_OptionDeleted', 'Navigation parameter deleted successfully.'),
            $model
        );
    }

    /**
     * Determine whether a parameter row belongs to a locked Blank Core mode.
     */
    private function isLockedCoreParameter(TableOfContentParameter $parameter): bool
    {
        return in_array(strtolower(trim((string) $parameter->parameter_mode)), self::LOCKED_PARAMETER_MODES, true);
    }
}
