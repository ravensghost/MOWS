<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Models\DivisionCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Manages CRUD operations and division assignments for DivisionCatalogues,
 * invalidating global division and roster caches on mutation.
 */
class DivisionCatalogueController extends Controller
{
    /**
     * Clear cached division base colours, roster, and division synopsis data.
     */
    private function clearDivisionCaches(): void
    {
        $this->forgetCaches([
            'global_division_colours',
            'module_personae_table_divisions',
            'module_division_synopses_divisions',
        ]);
    }

    /**
     * Create a new division catalogue.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            'manage_sections',
            'msg_Divisions_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $validated = $request->validate([
            'catalogue_title' => 'required|string|max:255',
            'catalogue_synopsis' => 'nullable|string',
            'catalogue_description' => 'nullable|string',
            'is_visible' => 'nullable|boolean',
        ]);

        $synopsis = $validated['catalogue_synopsis'] ?? $validated['catalogue_description'] ?? null;

        $model = DivisionCatalogue::create([
            'catalogue_title' => $validated['catalogue_title'],
            'catalogue_synopsis' => $synopsis,
            'is_visible' => $request->boolean('is_visible', true),
        ]);

        $this->clearDivisionCaches();

        return $this->jsonSuccess(
            lexicon('msg_Divisions_CatalogueCreated', 'Division Catalogue created successfully.'),
            $model
        );
    }

    /**
     * Update an existing division catalogue.
     */
    public function update(Request $request, DivisionCatalogue $divisionCatalogue): JsonResponse
    {
        $this->authoriseAccess(
            'manage_sections',
            'msg_Divisions_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $validated = $request->validate([
            'catalogue_title' => 'required|string|max:255',
            'catalogue_synopsis' => 'nullable|string',
            'catalogue_description' => 'nullable|string',
            'is_visible' => 'nullable|boolean',
        ]);

        $synopsis = $validated['catalogue_synopsis'] ?? $validated['catalogue_description'] ?? null;

        $divisionCatalogue->update([
            'catalogue_title' => $validated['catalogue_title'],
            'catalogue_synopsis' => $synopsis,
            'is_visible' => $request->has('is_visible')
                ? $request->boolean('is_visible')
                : $divisionCatalogue->is_visible,
        ]);

        $this->clearDivisionCaches();

        return $this->jsonSuccess(
            lexicon('msg_Divisions_CatalogueUpdated', 'Division Catalogue updated successfully.'),
            $divisionCatalogue
        );
    }

    /**
     * Delete a division catalogue.
     */
    public function destroy(DivisionCatalogue $divisionCatalogue): JsonResponse
    {
        $this->authoriseAccess(
            'manage_sections',
            'msg_Divisions_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $model = $divisionCatalogue;
        $divisionCatalogue->delete();

        $this->clearDivisionCaches();

        return $this->jsonSuccess(
            lexicon('msg_Divisions_CatalogueDeleted', 'Division Catalogue deleted successfully.'),
            $model
        );
    }

    /**
     * Synchronise the set of divisions assigned to a division catalogue.
     */
    public function assignDivisions(Request $request, DivisionCatalogue $divisionCatalogue): JsonResponse
    {
        $this->authoriseAccess(
            'manage_sections',
            'msg_Divisions_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $validated = $request->validate([
            'division_ids' => 'nullable|array',
            'division_ids.*' => 'exists:divisions,id',
        ]);

        $divisionIds = $validated['division_ids'] ?? [];

        Division::where('division_catalogue_id', $divisionCatalogue->id)
            ->whereNotIn('id', $divisionIds)
            ->update(['division_catalogue_id' => null]);

        if (! empty($divisionIds)) {
            Division::whereIn('id', $divisionIds)
                ->update(['division_catalogue_id' => $divisionCatalogue->id]);
        }

        $model = $divisionCatalogue->load('divisions');

        $this->clearDivisionCaches();

        return $this->jsonSuccess(
            lexicon('msg_Divisions_CatalogueAssigned', 'Divisions assigned to catalogue successfully.'),
            $model
        );
    }
}
