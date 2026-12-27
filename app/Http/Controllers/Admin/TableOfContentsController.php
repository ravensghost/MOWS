<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreTableOfContentRequest;
use App\Http\Requests\Admin\UpdateTableOfContentRequest;
use App\Models\Book;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;

/**
 * Manages Table of Contents navigation entries with codeless-first structural
 * guardrails, optimistic concurrency checks, and audit logging.
 */
class TableOfContentsController extends Controller
{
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
            'systemBook' => $systemBook,
            'entries' => $entries,
            'parentOptions' => $parentOptions,
            'allParameters' => $allParameters,
            'groupOptions' => $grouped->get('group', collect()),
            'locationOptions' => $grouped->get('display_location', collect()),
            'visibilityOptions' => $grouped->get('access_clearance', collect()),
            'permissions' => $permissions,
        ]);
    }

    /**
     * Store a newly created navigation entry.
     */
    public function store(StoreTableOfContentRequest $request, AuditLogService $auditLogService): JsonResponse
    {
        $validated = $request->validated();

        if (! $this->isSafeDestinationUrl((string) $validated['destination_url'])) {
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
            $this->forgetCaches(TableOfContent::CACHE_KEY);
        }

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
    public function update(UpdateTableOfContentRequest $request, TableOfContent $entry, AuditLogService $auditLogService): JsonResponse
    {
        if ($conflict = $this->checkOptimisticConcurrency($request, $entry)) {
            return $conflict;
        }

        $validated = $request->validated();

        if (! $this->isSafeDestinationUrl((string) $validated['destination_url'])) {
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
            $this->forgetCaches(TableOfContent::CACHE_KEY);
        }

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
     * Reject dangerous URI schemes (javascript:, data:, vbscript:) including
     * control-character or whitespace obfuscation.
     */
    private function isSafeDestinationUrl(string $rawUrl): bool
    {
        $trimmed = trim($rawUrl);
        if ($trimmed === '') {
            return false;
        }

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
}
