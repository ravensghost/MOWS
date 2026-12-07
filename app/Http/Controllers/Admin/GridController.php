<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GridController extends Controller
{
    /**
     * Store a newly created grid and synchronise its grid modules.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'manage_thematic_bindings', 'manage_themes', 'access_admin'],
            'msg_Grid_Unauthorised',
            'Unauthorised access to Grid Builder.'
        );

        $validated =$request->validate([
            'grid_title' => 'required|string|max:255',
            'grid_synopsis' => 'nullable|string|max:255',
            'grid_modules' => 'nullable|array',
            'grid_modules.*.id' => 'nullable|integer',
            'grid_modules.*.grid_module_title' => 'nullable|string|max:255',
            'grid_modules.*.column_span' => 'nullable|integer|min:1|max:12',
            'grid_modules.*.row_span' => 'nullable|integer|min:1|max:12',
        ]);

        $grid = DB::transaction(function () use ($validated): Grid {$grid = Grid::create([
                'grid_title' => $validated['grid_title'],
                'grid_synopsis' => $validated['grid_synopsis'] ?? null,
            ]);

            $this->syncGridModules($grid,$validated['grid_modules'] ?? []);

            return $grid;
        });

        return $this->jsonSuccess(
            lexicon('grid_created_successfully', 'Grid created successfully.'),
            $grid->load('gridModules')
        );
    }

    /**
     * Update the specified grid and synchronise its grid modules.
     */
    public function update(Request $request, Grid$grid): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'manage_thematic_bindings', 'manage_themes', 'access_admin'],
            'msg_Grid_Unauthorised',
            'Unauthorised access to Grid Builder.'
        );

        $validated =$request->validate([
            'grid_title' => 'required|string|max:255',
            'grid_synopsis' => 'nullable|string|max:255',
            'grid_modules' => 'nullable|array',
            'grid_modules.*.id' => 'nullable|integer',
            'grid_modules.*.grid_module_title' => 'nullable|string|max:255',
            'grid_modules.*.column_span' => 'nullable|integer|min:1|max:12',
            'grid_modules.*.row_span' => 'nullable|integer|min:1|max:12',
        ]);

        DB::transaction(function () use ($grid, $validated): void {$grid->update([
                'grid_title' => $validated['grid_title'],
                'grid_synopsis' => $validated['grid_synopsis'] ?? null,
            ]);

            $this->syncGridModules($grid,$validated['grid_modules'] ?? []);
        });

        return $this->jsonSuccess(
            lexicon('grid_updated_successfully', 'Grid updated successfully.'),
            $grid->load('gridModules')
        );
    }

    /**
     * Remove the specified grid from storage.
     */
    public function destroy(Grid $grid): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'manage_thematic_bindings', 'manage_themes', 'access_admin'],
            'msg_Grid_Unauthorised',
            'Unauthorised access to Grid Builder.'
        );

        $grid->delete();

        return $this->jsonSuccess(
            lexicon('grid_deleted_successfully', 'Grid deleted successfully.')
        );
    }

    /**
     * Synchronise the grid modules belonging to the grid.
     */
    private function syncGridModules(Grid $grid, array$gridModules): void
    {
        $keptIds = [];

        foreach ($gridModules as $index =>$moduleData) {
            if (! empty($moduleData['grid_module_title'])) {
                $gridModule =$grid->gridModules()->updateOrCreate(
                    ['id' => $moduleData['id'] ?? null],
                    [
                        'grid_module_title' => $moduleData['grid_module_title'],
                        'column_span' => (int) ($moduleData['column_span'] ?? 12),
                        'row_span' => (int) ($moduleData['row_span'] ?? 1), 'grid_module_sort_order' =>$index,
                    ]
                );
                $keptIds[] =$gridModule->id;
            }
        }

        $grid->gridModules()->whereNotIn('id',$keptIds)->delete();
    }
}