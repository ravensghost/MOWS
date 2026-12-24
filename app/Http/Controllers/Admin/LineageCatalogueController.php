<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LineageCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Manages CRUD operations for species/lineage catalogue entries, visual trait prompts,
 * and portrait overlay configurations.
 */
class LineageCatalogueController extends Controller
{
    /**
     * Verify that the current user holds Lineage Catalogue management clearance.
     */
    private function authoriseLineageAccess(): void
    {
        $this->authoriseAccess(
            ['manage_divisions', 'manage_configurations', 'access_admin'],
            'msg_Lineage_Unauthorised',
            'Unauthorised access to Lineage Catalogues.'
        );
    }

    /**
     * Display the Lineage Catalogues management hub.
     */
    public function index(): View
    {
        $this->authoriseLineageAccess();

        $systemBook = $this->loadSystemBook('/admin/lineage-catalogues');
        $lineages = LineageCatalogue::orderBy('lineage_title')->get();

        return view('admin.lineage_catalogues', compact('systemBook', 'lineages'));
    }

    /**
     * Create a new lineage catalogue entry.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authoriseLineageAccess();

        $validated = $request->validate([
            'lineage_title' => 'required|string|max:255',
            'lineage_synopsis' => 'nullable|string',
            'visual_trait_prompt' => 'nullable|string',
            'negative_visual_trait_prompt' => 'nullable|string',
            'default_skin_tint_hex' => 'nullable|string|max:9',
            'overlay_assets_json' => 'nullable',
            'is_playable' => 'nullable|boolean',
            'is_visible' => 'nullable|boolean',
        ]);

        $overlayAssets = is_array($validated['overlay_assets_json'] ?? null)
            ? $validated['overlay_assets_json']
            : (is_string($validated['overlay_assets_json'] ?? null) && $validated['overlay_assets_json'] !== ''
                ? json_decode($validated['overlay_assets_json'], true)
                : null);

        $lineage = LineageCatalogue::create([
            'lineage_title' => $validated['lineage_title'],
            'lineage_synopsis' => $validated['lineage_synopsis'] ?? null,
            'visual_trait_prompt' => $validated['visual_trait_prompt'] ?? null,
            'negative_visual_trait_prompt' => $validated['negative_visual_trait_prompt'] ?? null,
            'default_skin_tint_hex' => $validated['default_skin_tint_hex'] ?? null,
            'overlay_assets_json' => $overlayAssets,
            'is_playable' => $request->boolean('is_playable', true),
            'is_visible' => $request->boolean('is_visible', true),
        ]);

        $this->forgetCaches('module_personae_table_divisions');

        return $this->jsonSuccess(
            lexicon('msg_Lineage_Created', 'Lineage catalogue entry created successfully.'),
            $lineage
        );
    }

    /**
     * Update an existing lineage catalogue entry.
     */
    public function update(Request $request, LineageCatalogue $lineageCatalogue): JsonResponse
    {
        $this->authoriseLineageAccess();

        $validated = $request->validate([
            'lineage_title' => 'required|string|max:255',
            'lineage_synopsis' => 'nullable|string',
            'visual_trait_prompt' => 'nullable|string',
            'negative_visual_trait_prompt' => 'nullable|string',
            'default_skin_tint_hex' => 'nullable|string|max:9',
            'overlay_assets_json' => 'nullable',
            'is_playable' => 'nullable|boolean',
            'is_visible' => 'nullable|boolean',
        ]);

        $overlayAssets = array_key_exists('overlay_assets_json', $validated)
            ? (is_array($validated['overlay_assets_json'])
                ? $validated['overlay_assets_json']
                : (is_string($validated['overlay_assets_json']) && $validated['overlay_assets_json'] !== ''
                    ? json_decode($validated['overlay_assets_json'], true)
                    : null))
            : $lineageCatalogue->overlay_assets_json;

        $lineageCatalogue->update([
            'lineage_title' => $validated['lineage_title'],
            'lineage_synopsis' => $validated['lineage_synopsis'] ?? null,
            'visual_trait_prompt' => $validated['visual_trait_prompt'] ?? null,
            'negative_visual_trait_prompt' => $validated['negative_visual_trait_prompt'] ?? null,
            'default_skin_tint_hex' => $validated['default_skin_tint_hex'] ?? null,
            'overlay_assets_json' => $overlayAssets,
            'is_playable' => $request->has('is_playable') ? $request->boolean('is_playable') : (bool) $lineageCatalogue->is_playable,
            'is_visible' => $request->has('is_visible') ? $request->boolean('is_visible') : (bool) $lineageCatalogue->is_visible,
        ]);

        $this->forgetCaches('module_personae_table_divisions');

        return $this->jsonSuccess(
            lexicon('msg_Lineage_Updated', 'Lineage catalogue entry updated successfully.'),
            $lineageCatalogue
        );
    }

    /**
     * Delete a lineage catalogue entry.
     */
    public function destroy(LineageCatalogue $lineageCatalogue): JsonResponse
    {
        $this->authoriseLineageAccess();

        $lineageCatalogue->delete();
        $this->forgetCaches('module_personae_table_divisions');

        return $this->jsonSuccess(
            lexicon('msg_Lineage_Deleted', 'Lineage catalogue entry deleted successfully.')
        );
    }
}
