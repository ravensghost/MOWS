<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Distinction;
use App\Models\DistinctionCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

/**
 * Manages CRUD operations for Distinctions (awards/commendations), CSS layer shape discovery,
 * and active skin distinction image listing.
 */
class DistinctionController extends Controller
{
    /**
     * Display the Distinctions management hub.
     */
    public function index(): View
    {
        $this->authoriseAccess(
            ['manage_distinctions', 'issue_distinctions', 'manage_awards', 'issue_awards', 'access_admin'],
            'msg_Awards_Unauthorised',
            'Unauthorised access to Distinction Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/distinctions');

        $distinctions = Distinction::with('catalogue')->orderBy('distinction_title')->get();
        $catalogues = DistinctionCatalogue::orderBy('catalogue_title')->get();

        $activeSkinArray = Cache::get('active_skin_default_array');
        $activeSkin = $activeSkinArray['directory_name'] ?? $activeSkinArray['folder_name'] ?? 'default';

        $cssPaths = array_filter([
            public_path('css/distinctions.css'),
            public_path("skins/{$activeSkin}/css/distinctions.css"),
        ], static fn (string $path): bool => File::exists($path));

        $midShapes = [];
        $topShapes = [];

        foreach ($cssPaths as $cssPath) {
            $cssContent = File::get($cssPath);

            preg_match_all('/\.distinction-ml-([a-zA-Z0-9_-]+)/', $cssContent, $mlMatches);
            if (! empty($mlMatches[1])) {
                foreach (array_unique($mlMatches[1]) as $shape) {
                    $midShapes[$shape] = str_replace('-', ' ', ucwords($shape));
                }
            }

            preg_match_all('/\.distinction-tl-([a-zA-Z0-9_-]+)/', $cssContent, $tlMatches);
            if (! empty($tlMatches[1])) {
                foreach (array_unique($tlMatches[1]) as $shape) {
                    $topShapes[$shape] = str_replace('-', ' ', ucwords($shape));
                }
            }
        }

        return view('admin.distinctions', [
            'distinctions' => $distinctions,
            'systemBook' => $systemBook,
            'midShapes' => $midShapes,
            'topShapes' => $topShapes,
            'catalogues' => $catalogues,
        ]);
    }

    /**
     * Create a new distinction.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_distinctions', 'issue_distinctions', 'manage_awards', 'issue_awards', 'access_admin'],
            'msg_Awards_Unauthorised',
            'Unauthorised access to Distinction Management.'
        );

        $validated = $this->validateDistinction($request);
        $distinction = Distinction::create($validated);

        return $this->jsonSuccess(
            lexicon('msg_distinction_created', 'Distinction created successfully!'),
            $distinction
        );
    }

    /**
     * Update an existing distinction.
     */
    public function update(Request $request, Distinction $distinction): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_distinctions', 'issue_distinctions', 'manage_awards', 'issue_awards', 'access_admin'],
            'msg_Awards_Unauthorised',
            'Unauthorised access to Distinction Management.'
        );

        $validated = $this->validateDistinction($request, $distinction);
        $distinction->update($validated);

        return $this->jsonSuccess(
            lexicon('msg_distinction_updated', 'Distinction updated successfully!'),
            $distinction
        );
    }

    /**
     * Delete a distinction.
     */
    public function destroy(Distinction $distinction): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_distinctions', 'issue_distinctions', 'manage_awards', 'issue_awards', 'access_admin'],
            'msg_Awards_Unauthorised',
            'Unauthorised access to Distinction Management.'
        );

        $distinction->delete();

        return $this->jsonSuccess(
            lexicon('msg_distinction_deleted', 'Distinction deleted successfully!')
        );
    }

    /**
     * List available distinction asset images for the active thematic skin.
     */
    public function images(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_distinctions', 'issue_distinctions', 'manage_awards', 'issue_awards', 'access_admin'],
            'msg_Awards_Unauthorised',
            'Unauthorised access to Distinction Management.'
        );

        $activeSkinArray = Cache::get('active_skin_default_array');
        $activeSkin = $activeSkinArray['directory_name'] ?? $activeSkinArray['folder_name'] ?? 'default';

        $path = File::exists(public_path("skins/{$activeSkin}/images/distinctions"))
            ? public_path("skins/{$activeSkin}/images/distinctions")
            : public_path('images/distinctions');

        $images = [];

        if (File::exists($path)) {
            foreach (File::files($path) as $file) {
                $images[] = $file->getFilename();
            }
            sort($images);
        }

        return $this->jsonSuccess(
            lexicon('msg_distinction_images_loaded', 'Distinction images retrieved.'),
            [
                'images' => $images,
                'active_skin' => $activeSkin,
            ]
        );
    }

    /**
     * Validate and normalise a Distinction creation or update payload.
     *
     * @return array<string, mixed>
     */
    private function validateDistinction(Request $request, ?Distinction $existing = null): array
    {
        $request->merge([
            'distinction_catalogue_id' => $request->input('distinction_catalogue_id') ?: null,
            'mid_layer_mode' => $request->input('mid_layer_mode') ?: null,
            'mid_layer_asset' => $request->input('mid_layer_asset') ?: null,
            'mid_layer_modifier' => $request->input('mid_layer_modifier') ?: null,
            'top_layer_mode' => $request->input('top_layer_mode') ?: null,
            'top_layer_asset' => $request->input('top_layer_asset') ?: null,
            'top_layer_modifier' => $request->input('top_layer_modifier') ?: null,
        ]);

        $validated = $request->validate([
            'distinction_title' => 'required|string|max:255',
            'distinction_synopsis' => 'nullable|string',
            'distinction_description' => 'nullable|string',
            'scope_target' => 'required|in:BOTH,IC,OOC',
            'distinction_catalogue_id' => 'nullable|exists:distinction_catalogues,id',
            'distinction_base_colour' => 'required|string|max:50',
            'mid_layer_mode' => 'nullable|string|max:50',
            'mid_layer_asset' => 'nullable|string|max:255',
            'mid_layer_modifier' => 'nullable|string|max:255',
            'top_layer_mode' => 'nullable|string|max:50',
            'top_layer_asset' => 'nullable|string|max:255',
            'top_layer_modifier' => 'nullable|string|max:255',
            'mid_layer_hue' => 'nullable|string|max:50',
            'top_layer_hue' => 'nullable|string|max:50',
        ]);

        $synopsis = array_key_exists('distinction_synopsis', $validated)
            ? $validated['distinction_synopsis']
            : ($validated['distinction_description'] ?? $existing?->distinction_synopsis);

        unset($validated['distinction_description']);
        $validated['distinction_synopsis'] = $synopsis;

        return $validated;
    }
}
