<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Models\InsigniaCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Manages CRUD operations and division assignments for InsigniaCatalogues,
 * invalidating cached roster insignia data on mutation.
 */
class InsigniaCatalogueController extends Controller
{
    /**
     * Clear cached roster insignia data.
     */
    private function clearInsigniaCaches(): void
    {
        $this->forgetCaches('module_personae_table_divisions');
    }

    /**
     * Create a new insignia catalogue.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Insignia_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $validated = $request->validate([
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

    /**
     * Update an existing insignia catalogue.
     */
    public function update(Request $request, InsigniaCatalogue $catalogue): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Insignia_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $validated = $request->validate([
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

    /**
     * Delete an insignia catalogue.
     */
    public function destroy(InsigniaCatalogue $catalogue): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Insignia_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $catalogue->delete();
        $this->clearInsigniaCaches();

        return $this->jsonSuccess(
            lexicon('msg_insigniaCatalogues_Deleted', 'Insignia catalogue deleted successfully.')
        );
    }

    /**
     * Synchronise the organisational divisions linked to an insignia catalogue.
     */
    public function assignDivisions(Request $request, InsigniaCatalogue $catalogue): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Insignia_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $validated = $request->validate([
            'divisions' => 'nullable|array',
            'divisions.*' => 'exists:divisions,id',
        ]);

        $divisionIds = $validated['divisions'] ?? [];

        DB::transaction(static function () use ($catalogue, $divisionIds): void {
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
