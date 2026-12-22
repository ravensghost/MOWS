<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Grid;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Manages 12-column Hybrid Grids and their module slots with
 * codeless-first structural guardrails, optimistic concurrency checks,
 * and audit logging.
 */
class GridController extends Controller
{
    /**
     * Canonical system slot titles protected against removal on Grids
     * assigned to Blank Core recovery Books.
     *
     * [FUTURE: Track 1 | Full-Page 7-Slot Grid] Expand required shell-slot enforcement once 7-slot reserved cells are seeded.
     *
     * @var array<int, string>
     */
    private const PROTECTED_SYSTEM_SLOT_TITLES = [
        'content',
        'top',
        'middle',
        'bottom',
        'header',
        'nav',
        'page_header',
        'page_action',
        'footer',
    ];

    /**
     * Store a newly created grid and synchronise its grid modules.
     */
    public function store(Request $request, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'manage_thematic_bindings', 'manage_themes', 'access_admin'],
            'msg_Grid_Unauthorised',
            'Unauthorised access to Grid Builder.'
        );

        $validated = $request->validate([
            'grid_title'                        => 'required|string|max:255',
            'grid_synopsis'                     => 'nullable|string|max:255',
            'grid_modules'                      => 'nullable|array',
            'grid_modules.*.id'                 => 'nullable|integer',
            'grid_modules.*.grid_module_title'  => 'nullable|string|max:255',
            'grid_modules.*.column_span'        => 'nullable|integer|min:1|max:12',
            'grid_modules.*.row_span'           => 'nullable|integer|min:1|max:12',
        ]);

        $grid = DB::transaction(function () use ($validated): Grid {
            $grid = Grid::create([
                'grid_title'    => $validated['grid_title'],
                'grid_synopsis' => $validated['grid_synopsis'] ?? null,
            ]);

            $this->syncGridModules($grid, $validated['grid_modules'] ?? []);

            return $grid;
        });

        $auditLogService->record(
            $request->user(),
            'grid.created',
            $grid,
            "Created grid '{$grid->grid_title}'."
        );

        return $this->jsonSuccess(
            lexicon('grid_created_successfully', 'Grid created successfully.'),
            $grid->load('gridModules')
        );
    }

    /**
     * Update the specified grid and synchronise its grid modules.
     */
    public function update(Request $request, Grid $grid, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'manage_thematic_bindings', 'manage_themes', 'access_admin'],
            'msg_Grid_Unauthorised',
            'Unauthorised access to Grid Builder.'
        );

        if ($conflict = $this->checkOptimisticConcurrency($request, $grid)) {
            return $conflict;
        }

        $validated = $request->validate([
            'grid_title'                        => 'required|string|max:255',
            'grid_synopsis'                     => 'nullable|string|max:255',
            'grid_modules'                      => 'nullable|array',
            'grid_modules.*.id'                 => 'nullable|integer',
            'grid_modules.*.grid_module_title'  => 'nullable|string|max:255',
            'grid_modules.*.column_span'        => 'nullable|integer|min:1|max:12',
            'grid_modules.*.row_span'           => 'nullable|integer|min:1|max:12',
        ]);

        $incomingModules = $validated['grid_modules'] ?? [];
        $incomingTitles = collect($incomingModules)
            ->map(static fn (array $mod): string => strtolower(trim((string) ($mod['grid_module_title'] ?? ''))))
            ->filter(static fn (string $title): bool => $title !== '')
            ->values()
            ->all();

        $attachedBooks = Book::where('grid_id', $grid->id)->get(['id', 'book_url']);

        if ($attachedBooks->isNotEmpty() && $request->has('grid_modules') && $incomingTitles === []) {
            return $this->jsonError(
                lexicon(
                    'msg_Grid_CannotWipeInUseSlots',
                    'Cannot remove all slots from a Grid that is currently assigned to one or more Books.'
                ),
                422
            );
        }

        $isCoreGrid = $attachedBooks->contains(
            fn (Book $book): bool => $this->isCoreRecoveryBookUrl((string) $book->book_url)
        );

        if ($isCoreGrid && $request->has('grid_modules')) {
            $existingProtectedTitles = $grid->gridModules()
                ->pluck('grid_module_title')
                ->map(static fn ($title): string => strtolower(trim((string) $title)))
                ->filter(static fn (string $title): bool => in_array($title, self::PROTECTED_SYSTEM_SLOT_TITLES, true))
                ->unique()
                ->values()
                ->all();

            $missingRequiredSlots = array_values(array_diff($existingProtectedTitles, $incomingTitles));

            if ($missingRequiredSlots !== []) {
                $slotList = implode(', ', $missingRequiredSlots);

                return $this->jsonError(
                    lexicon(
                        'msg_Grid_RequiredSystemSlotsLocked',
                        "Cannot remove required system Grid slots ({$slotList}) while this Grid is assigned to a core recovery Book."
                    ),
                    422
                );
            }
        }

        DB::transaction(function () use ($grid, $validated, $incomingModules): void {
            $grid->update([
                'grid_title'    => $validated['grid_title'],
                'grid_synopsis' => $validated['grid_synopsis'] ?? null,
            ]);

            $this->syncGridModules($grid, $incomingModules);
            $grid->touch();
        });

        $auditLogService->record(
            $request->user(),
            'grid.updated',
            $grid,
            "Updated grid '{$grid->grid_title}'."
        );

        return $this->jsonSuccess(
            lexicon('grid_updated_successfully', 'Grid updated successfully.'),
            $grid->fresh()->load('gridModules')
        );
    }

    /**
     * Remove the specified grid from storage (blocked if any Book still references it).
     */
    public function destroy(Grid $grid, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'manage_thematic_bindings', 'manage_themes', 'access_admin'],
            'msg_Grid_Unauthorised',
            'Unauthorised access to Grid Builder.'
        );

        $attachedBookCount = Book::where('grid_id', $grid->id)->count();

        if ($attachedBookCount > 0) {
            return $this->jsonError(
                lexicon(
                    'msg_Grid_InUseCannotDelete',
                    "This Grid is currently assigned to {$attachedBookCount} Book(s) and cannot be deleted. Reassign those Books to another Grid first."
                ),
                422
            );
        }

        $model = $grid;
        $title = $grid->grid_title;

        $grid->delete();

        $auditLogService->record(
            auth()->user(),
            'grid.deleted',
            $model,
            "Deleted grid '{$title}'."
        );

        return $this->jsonSuccess(
            lexicon('grid_deleted_successfully', 'Grid deleted successfully.')
        );
    }

    /**
     * Synchronise the grid modules belonging to the grid.
     *
     * @param  array<int, array<string, mixed>>  $gridModules
     */
    private function syncGridModules(Grid $grid, array $gridModules): void
    {
        $keptIds = [];

        foreach ($gridModules as $index => $moduleData) {
            if (! empty($moduleData['grid_module_title'])) {
                $gridModule = $grid->gridModules()->updateOrCreate(
                    ['id' => $moduleData['id'] ?? null],
                    [
                        'grid_module_title'      => $moduleData['grid_module_title'],
                        'column_span'            => (int) ($moduleData['column_span'] ?? 12),
                        'row_span'               => (int) ($moduleData['row_span'] ?? 1),
                        'grid_module_sort_order' => $index,
                    ]
                );
                $keptIds[] = $gridModule->id;
            }
        }

        $grid->gridModules()->whereNotIn('id', $keptIds)->delete();
    }
}