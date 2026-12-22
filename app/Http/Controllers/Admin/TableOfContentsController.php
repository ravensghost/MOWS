<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;

/**
 * Manages Table of Contents navigation entries and parameter lookup options
 * with codeless-first structural guardrails, optimistic concurrency checks,
 * and audit logging.
 *
 * [FUTURE: Track 1 | Service Extraction] Delegate navigation tree/cache orchestration to TableOfContentsService and split parameter methods into TableOfContentParameterController.
 */
class TableOfContentsController extends Controller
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
     * Display the Table of Contents navigation manager.
     */
    public function index(): View
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/table-of-contents');

        $entries = TableOfContent::whereNull('parent_entry_id')
            ->with('children')
            ->orderBy('display_location')
            ->orderBy('group_sort_order')
            ->orderBy('group_title')
            ->orderBy('entry_sort_order')
            ->get();

        $parentOptions = TableOfContent::whereNull('parent_entry_id')
            ->where('display_location', 'primary')
            ->orderBy('translation_code_key')
            ->get();

        $allParameters = TableOfContentParameter::orderBy('parameter_mode')
            ->orderBy('parameter_sort_order')
            ->get();

        $grouped = $allParameters->groupBy('parameter_mode');
        $permissions = Permission::orderBy('name')->get();

        return view('admin.table_of_contents', [
            'systemBook'        => $systemBook,
            'entries'           => $entries,
            'parentOptions'     => $parentOptions,
            'allParameters'     => $allParameters,
            'groupOptions'      => $grouped->get('group', collect()),
            'locationOptions'   => $grouped->get('display_location', collect()),
            'visibilityOptions' => $grouped->get('access_clearance', collect()),
            'permissions'       => $permissions,
        ]);
    }

    /**
     * Store a newly created navigation entry.
     */
    public function store(Request $request, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        $validated = $this->validateEntry($request);

        if (! $this->isSafeDestinationUrl($validated['destination_url'])) {
            return $this->jsonError(
                lexicon(
                    'msg_TableOfContents_UnsafeUrl',
                    'Unsafe navigation URL rejected. Use a relative path (e.g. /roster) or an http/https URL.'
                ),
                422
            );
        }

        $entry = TableOfContent::create($validated);

        if (! empty($validated['group_title'])) {
            TableOfContent::where('group_title', $validated['group_title'])
                ->update(['group_sort_order' => $validated['group_sort_order']]);
        }

        $this->forgetCaches('table_of_contents_all_array');

        $auditLogService->record(
            $request->user(),
            'toc.created',
            $entry,
            "Created navigation entry '{$entry->translation_code_key}' ({$entry->destination_url})."
        );

        return $this->jsonSuccess(
            lexicon('msg_TableOfContents_Created', 'Navigation item created successfully.'),
            $entry
        );
    }

    /**
     * Update an existing navigation entry with optimistic concurrency protection.
     */
    public function update(Request $request, TableOfContent $entry, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        if ($conflict = $this->checkOptimisticConcurrency($request, $entry)) {
            return $conflict;
        }

        $validated = $this->validateEntry($request);

        if (! $this->isSafeDestinationUrl($validated['destination_url'])) {
            return $this->jsonError(
                lexicon(
                    'msg_TableOfContents_UnsafeUrl',
                    'Unsafe navigation URL rejected. Use a relative path (e.g. /roster) or an http/https URL.'
                ),
                422
            );
        }

        $parentId = isset($validated['parent_entry_id']) ? (int) $validated['parent_entry_id'] : null;
        if ($parentId !== null && $this->wouldCreateCircularParentLoop((int) $entry->id, $parentId)) {
            return $this->jsonError(
                lexicon(
                    'msg_TableOfContents_CircularParent',
                    'Invalid parent selection: a navigation item cannot be nested under itself or one of its own descendants.'
                ),
                422
            );
        }

        if ($this->isCoreRecoveryBookUrl((string) $entry->destination_url)) {
            if (! $validated['is_visible']) {
                return $this->jsonError(
                    lexicon(
                        'msg_TableOfContents_CoreLinkLockedVisible',
                        'Core recovery navigation links cannot be hidden.'
                    ),
                    422
                );
            }

            $existingNormalised = strtolower(Book::normaliseUrl((string) $entry->destination_url));
            $incomingNormalised = strtolower(Book::normaliseUrl((string) $validated['destination_url']));

            if ($existingNormalised !== $incomingNormalised) {
                return $this->jsonError(
                    lexicon(
                        'msg_TableOfContents_CoreLinkLockedUrl',
                        'Core recovery navigation links cannot have their destination URL changed.'
                    ),
                    422
                );
            }
        }

        $entry->update($validated);

        if (! empty($validated['group_title'])) {
            TableOfContent::where('group_title', $validated['group_title'])
                ->update(['group_sort_order' => $validated['group_sort_order']]);
        }

        $this->forgetCaches('table_of_contents_all_array');

        $auditLogService->record(
            $request->user(),
            'toc.updated',
            $entry,
            "Updated navigation entry '{$entry->translation_code_key}' ({$entry->destination_url})."
        );

        return $this->jsonSuccess(
            lexicon('msg_TableOfContents_Updated', 'Navigation item updated successfully.'),
            $entry->fresh()
        );
    }

    /**
     * Remove a navigation entry from storage.
     */
    public function destroy(TableOfContent $entry, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        if ($this->isCoreRecoveryBookUrl((string) $entry->destination_url)) {
            return $this->jsonError(
                lexicon(
                    'msg_TableOfContents_CoreLinkLockedDelete',
                    'Core recovery navigation links are protected and cannot be deleted.'
                ),
                422
            );
        }

        $model = $entry;
        $label = $entry->translation_code_key;
        $url = $entry->destination_url;

        $entry->delete();

        $this->forgetCaches('table_of_contents_all_array');

        $auditLogService->record(
            auth()->user(),
            'toc.deleted',
            $model,
            "Deleted navigation entry '{$label}' ({$url})."
        );

        return $this->jsonSuccess(
            lexicon('msg_TableOfContents_Removed', 'Navigation item removed successfully.'),
            $model
        );
    }

    /**
     * Display the Table of Contents parameter options manager.
     */
    public function parametersIndex(): View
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
    public function storeParameter(Request $request, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        $validated = $this->validateParameter($request);
        $parameter = TableOfContentParameter::create($validated);

        $this->forgetCaches(['table_of_contents_all_array', 'toc_group_parameter_labels']);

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
    public function updateParameter(
        Request $request,
        TableOfContentParameter $parameter,
        AuditLogService $auditLogService
    ): JsonResponse {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        if ($conflict = $this->checkOptimisticConcurrency($request, $parameter)) {
            return $conflict;
        }

        $validated = $this->validateParameter($request);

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

        $this->forgetCaches(['table_of_contents_all_array', 'toc_group_parameter_labels']);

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
    public function destroyParameter(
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

        $this->forgetCaches(['table_of_contents_all_array', 'toc_group_parameter_labels']);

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
     * Validate and normalise a Table of Contents entry payload.
     *
     * @return array<string, mixed>
     */
    private function validateEntry(Request $request): array
    {
        $validated = $request->validate([
            'parent_entry_id'      => 'nullable|exists:table_of_contents,id',
            'translation_code_key' => 'required|string|max:255',
            'destination_url'      => 'required|string|max:255',
            'display_location'     => 'required|string|exists:table_of_content_parameters,parameter_value',
            'access_clearance'     => 'required|string|exists:table_of_content_parameters,parameter_value',
            'required_permission'  => 'nullable|string|exists:permissions,name',
            'window_target'        => 'required|in:_self,_blank',
            'entry_sort_order'     => 'required|integer',
            'group_title'          => 'nullable|string|max:255',
            'group_sort_order'     => 'nullable|integer',
            'is_visible'           => 'nullable|boolean',
        ]);

        $validated['destination_url'] = trim((string) $validated['destination_url']);
        $validated['group_sort_order'] = $validated['group_sort_order'] ?? 0;
        $validated['is_visible'] = $request->boolean('is_visible', false);

        return $validated;
    }

    /**
     * Validate and normalise a Table of Contents parameter payload.
     *
     * @return array<string, mixed>
     */
    private function validateParameter(Request $request): array
    {
        $validated = $request->validate([
            'parameter_mode'       => 'required|string|max:50',
            'parameter_value'      => 'required|string|max:255',
            'parameter_label'      => 'nullable|string|max:255',
            'parameter_sort_order' => 'nullable|integer',
        ]);

        $validated['parameter_sort_order'] = $validated['parameter_sort_order'] ?? 0;
        $validated['parameter_label'] = filled($validated['parameter_label'] ?? null)
            ? $validated['parameter_label']
            : $validated['parameter_value'];

        return $validated;
    }

    /**
     * Reject dangerous URI schemes (javascript:, data:, vbscript:) including
     * control-character or whitespace obfuscation, permitting only safe relative
     * paths, anchor links, or http/https URLs.
     */
    private function isSafeDestinationUrl(string $rawUrl): bool
    {
        $trimmed = trim($rawUrl);
        if ($trimmed === '') {
            return false;
        }

        // Strip ASCII control characters and spaces before inspecting any scheme prefix
        $compact = preg_replace('/[\x00-\x20\x7F]+/', '', strtolower($trimmed)) ?? '';

        if (preg_match('/^(?:javascript|data|vbscript|file):/i', $compact)) {
            return false;
        }

        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return true;
        }

        if (str_starts_with($trimmed, '#')) {
            return true;
        }

        return (bool) preg_match('/^https?:\/\/.+/i', $trimmed);
    }

    /**
     * Determine whether assigning `$proposedParentId` to `$entryId` would form a cycle.
     */
    private function wouldCreateCircularParentLoop(int $entryId, int $proposedParentId): bool
    {
        if ($entryId === $proposedParentId) {
            return true;
        }

        $visited = [$entryId => true];
        $currentId = $proposedParentId;
        $depth = 0;

        while ($currentId > 0 && $depth < 50) {
            if (isset($visited[$currentId])) {
                return true;
            }

            $visited[$currentId] = true;
            $parentId = TableOfContent::where('id', $currentId)->value('parent_entry_id');
            $currentId = $parentId ? (int) $parentId : 0;
            $depth++;
        }

        return false;
    }

    /**
     * Determine whether a parameter row belongs to a locked Blank Core mode.
     */
    private function isLockedCoreParameter(TableOfContentParameter $parameter): bool
    {
        return in_array(strtolower(trim((string) $parameter->parameter_mode)), self::LOCKED_PARAMETER_MODES, true);
    }
}