<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Models\InsigniaCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InsigniaCatalogueController extends Controller
{
    /**
     * Clear cached roster insignia data.
     */
    private function clearInsigniaCaches(): void
    {
        $this->forgetCaches([
            'widget_roster_sections',
            'widget_personae_table_sections',
            'widget_roster_divisions',
            'widget_personae_table_divisions',
            'modules_roster_divisions',
            'modules_personae_table_divisions',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Ranks_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $validated =$request->validate([
            'catalogue_title' => 'required|string|max:255',
            'is_visible' => 'nullable|boolean',
        ]);

        $catalogue = InsigniaCatalogue::create([
            'catalogue_title' => $validated['catalogue_title'],
            'is_visible' => $request->boolean('is_visible', true),
        ]);

        $this->clearInsigniaCaches();

        return $this->jsonSuccess(
            lexicon('msg_insigniaCatalogues_Created', 'Insignia catalogue created successfully.'),
            $catalogue
        );
    }

    public function update(Request $request, InsigniaCatalogue$catalogue): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Ranks_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $validated =$request->validate([
            'catalogue_title' => 'sometimes|required|string|max:255',
            'is_visible' => 'nullable|boolean',
        ]);

        $catalogue->update([
            'catalogue_title' => $validated['catalogue_title'] ?? $catalogue->catalogue_title,
            'is_visible' => $request->has('is_visible')
                ? $request->boolean('is_visible')
                : (bool) $catalogue->is_visible,
        ]);

        $this->clearInsigniaCaches();

        return $this->jsonSuccess(
            lexicon('msg_insigniaCatalogues_Updated', 'Insignia catalogue updated successfully.'),
            $catalogue
        );
    }

    public function destroy(InsigniaCatalogue $catalogue): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Ranks_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $catalogue->delete();$this->clearInsigniaCaches();

        return $this->jsonSuccess(
            lexicon('msg_insigniaCatalogues_Deleted', 'Insignia catalogue deleted successfully.')
        );
    }

    public function assignDivisions(Request $request, InsigniaCatalogue$catalogue): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Ranks_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $validated =$request->validate([
            'divisions' => 'nullable|array',
            'divisions.*' => 'exists:divisions,id',
        ]);

        $divisionIds =$validated['divisions'] ?? [];

        DB::transaction(function () use ($catalogue,$divisionIds): void {
            Division::where('insignia_catalogue_id', $catalogue->id)
                ->update(['insignia_catalogue_id' => null]);

            if (! empty($divisionIds)) {
                Division::whereIn('id', $divisionIds)
                    ->update(['insignia_catalogue_id' => $catalogue->id]);
            }
        });

        $this->clearInsigniaCaches();

        return $this->jsonSuccess(
            lexicon('msg_insigniaCatalogues_divisionsAssigned', 'Organisational divisions assigned successfully.'),
            $catalogue->load('divisions')
        );
    }
}