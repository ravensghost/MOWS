<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Models\Insignia;
use App\Models\InsigniaCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Manages CRUD operations, reordering, CSS shape discovery, image listing,
 * and JSON manifest export/import for Insignia badges.
 */
class InsigniaController extends Controller
{
    /**
     * Clear cached roster insignia data.
     */
    private function clearInsigniaCaches(): void
    {
        $this->forgetCaches('module_personae_table_divisions');
    }

    /**
     * Display the Insignia Management hub.
     */
    public function index(): View
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Insignia_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/insignia');

        $insigniaCatalogues = InsigniaCatalogue::with([
            'insignia' => static function ($q): void {
                $q->orderBy('insignia_sort_order');
            },
            'divisions',
        ])->get();

        $divisions = Division::orderBy('division_sort_order')->get();

        $baseLayer = '#1a1a1aFF';
        $divisionColour = $divisions->first()?->division_base_colour ?? '#ffffffFF';

        $activeSkinArray = Cache::get('active_skin_default_array');
        $activeSkin = $activeSkinArray['directory_name'] ?? $activeSkinArray['folder_name'] ?? 'default';

        $cssPaths = array_filter([
            public_path('css/insignia.css'),
            public_path("skins/{$activeSkin}/css/insignia.css"),
        ], static fn (string $path): bool => File::exists($path));

        $midShapes = [];
        $topShapes = [];

        foreach ($cssPaths as $cssPath) {
            $cssContent = File::get($cssPath);

            preg_match_all('/\.insignia-mid-([a-zA-Z0-9\-]+)/', $cssContent, $midMatches);
            preg_match_all('/\.insignia-top-([a-zA-Z0-9\-]+)/', $cssContent, $topMatches);

            if (! empty($midMatches[0])) {
                foreach (array_unique($midMatches[0]) as $class) {
                    $className = ltrim($class, '.');
                    $parts = explode('-', $className);
                    $label = ucfirst((string) end($parts));
                    $midShapes[$className] = $label;
                }
            }

            if (! empty($topMatches[0])) {
                foreach (array_unique($topMatches[0]) as $class) {
                    $className = ltrim($class, '.');
                    $parts = explode('-', $className);
                    $label = ucfirst((string) end($parts));
                    $topShapes[$className] = $label;
                }
            }
        }

        return view('admin.insignia', compact(
            'insigniaCatalogues',
            'divisions',
            'baseLayer',
            'divisionColour',
            'midShapes',
            'topShapes',
            'systemBook'
        ));
    }

    /**
     * List available insignia asset images for a given catalogue folder.
     */
    public function images(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Insignia_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $insigniaCatalogue = basename((string) $request->query('catalogue_title', ''));

        $directory = public_path("images/insignia/{$insigniaCatalogue}");
        $images = [];

        if ($insigniaCatalogue !== '' && File::exists($directory)) {
            foreach (File::files($directory) as $file) {
                if (in_array(strtolower($file->getExtension()), ['png', 'svg', 'webp', 'jpg', 'jpeg'], true)) {
                    $images[] = $file->getFilename();
                }
            }
            sort($images);
        }

        return $this->jsonSuccess(
            lexicon('msg_Insignia_ImagesRetrieved', 'Insignia images retrieved successfully.'),
            $images
        );
    }

    /**
     * Create a new insignia badge.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Insignia_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $payload = $this->validateInsignia($request);
        $insignia = Insignia::create($payload);

        $this->clearInsigniaCaches();

        return $this->jsonSuccess(
            lexicon('msg_Insignia_Created', 'Insignia created successfully.'),
            $insignia
        );
    }

    /**
     * Update an existing insignia badge.
     */
    public function update(Request $request, Insignia $insignia): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Insignia_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $payload = $this->validateInsignia($request, $insignia);
        $insignia->update($payload);

        $this->clearInsigniaCaches();

        return $this->jsonSuccess(
            lexicon('msg_Insignia_Updated', 'Insignia updated successfully.'),
            $insignia
        );
    }

    /**
     * Delete an insignia badge.
     */
    public function destroy(Insignia $insignia): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Insignia_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $insignia->delete();
        $this->clearInsigniaCaches();

        return $this->jsonSuccess(
            lexicon('msg_Insignia_Deleted', 'Insignia deleted successfully.')
        );
    }

    /**
     * Batch-update insignia sort order positions within a transaction.
     */
    public function reorder(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Insignia_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $validated = $request->validate([
            'items' => 'required|array',
            'items.*.id' => 'required|exists:insignia,id',
            'items.*.insignia_sort_order' => 'required|integer',
        ]);

        DB::transaction(static function () use ($validated): void {
            foreach ($validated['items'] as $item) {
                Insignia::where('id', $item['id'])->update([
                    'insignia_sort_order' => (int) $item['insignia_sort_order'],
                ]);
            }
        });

        $this->clearInsigniaCaches();

        return $this->jsonSuccess(
            lexicon('msg_Insignia_Reordered', 'Insignia reordered successfully.')
        );
    }

    /**
     * Export all insignia catalogues and badges as a downloadable JSON manifest.
     */
    public function export(): StreamedResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Insignia_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $insigniaCatalogues = InsigniaCatalogue::with([
            'insignia' => static function ($q): void {
                $q->orderBy('insignia_sort_order');
            },
        ])->get()->map(static function (InsigniaCatalogue $set): array {
            return [
                'catalogue_title' => $set->catalogue_title,
                'is_visible' => (bool) $set->is_visible,
                'insignia' => $set->insignia->map(static function (Insignia $insignia): array {
                    return [
                        'insignia_title' => $insignia->insignia_title,
                        'abbreviated_title' => $insignia->abbreviated_title,
                        'insignia_synopsis' => $insignia->insignia_synopsis,
                        'insignia_sort_order' => $insignia->insignia_sort_order,
                        'is_visible' => (bool) $insignia->is_visible,
                        'mid_layer_mode' => $insignia->mid_layer_mode,
                        'mid_layer_asset' => $insignia->mid_layer_asset,
                        'mid_layer_modifier' => $insignia->mid_layer_modifier,
                        'mid_layer_hue' => $insignia->mid_layer_hue,
                        'top_layer_mode' => $insignia->top_layer_mode,
                        'top_layer_asset' => $insignia->top_layer_asset,
                        'top_layer_modifier' => $insignia->top_layer_modifier,
                        'top_layer_hue' => $insignia->top_layer_hue,
                    ];
                })->all(),
            ];
        });

        $manifest = [
            'meta' => [
                'engine' => 'MOWS Engine',
                'type' => 'insignia_manifest',
                'version' => '1.0',
                'exported_at' => now()->toIso8601String(),
            ],
            'insignia_catalogues' => $insigniaCatalogues->all(),
        ];

        return response()->streamDownload(static function () use ($manifest): void {
            echo json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, 'mows_insignia_export.json', [
            'Content-Type' => 'application/json',
        ]);
    }

    /**
     * Download a starter JSON template for importing insignia catalogues.
     */
    public function template(): StreamedResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Insignia_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $template = [
            'meta' => [
                'engine' => 'MOWS Engine',
                'type' => 'insignia_manifest',
                'version' => '1.0',
                'exported_at' => now()->toIso8601String(),
            ],
            'insignia_catalogues' => [
                [
                    'catalogue_title' => 'Default_Catalogue',
                    'is_visible' => true,
                    'insignia' => [
                        [
                            'insignia_title' => 'Captain',
                            'abbreviated_title' => 'CAPT',
                            'insignia_synopsis' => 'Commanding officer insignia.',
                            'insignia_sort_order' => 1,
                            'is_visible' => true,
                            'mid_layer_mode' => 'css',
                            'mid_layer_asset' => null,
                            'mid_layer_modifier' => 'insignia-mid-original',
                            'mid_layer_hue' => '#1a1a1aFF',
                            'top_layer_mode' => 'image',
                            'top_layer_asset' => 'sgp.png',
                            'top_layer_modifier' => null,
                            'top_layer_hue' => '#ffffffFF',
                        ],
                    ],
                ],
            ],
        ];

        return response()->streamDownload(static function () use ($template): void {
            echo json_encode($template, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, 'mows_insignia_template.json', [
            'Content-Type' => 'application/json',
        ]);
    }

    /**
     * Import insignia catalogues and badges from a JSON manifest in merge or replace mode.
     */
    public function import(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_insignia', 'manage_ranks', 'access_admin'],
            'msg_Insignia_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $request->validate([
            'file' => 'required|file|mimes:json,txt|max:2048',
            'mode' => 'required|in:merge,replace',
        ]);

        $path = $request->file('file')->getRealPath();
        $content = file_get_contents((string) $path);
        $data = json_decode((string) $content, true);

        if (! isset($data['insignia_catalogues']) || ! is_array($data['insignia_catalogues'])) {
            return $this->jsonError(
                lexicon('msg_Insignia_InvalidManifest', 'Invalid insignia manifest format.'),
                422
            );
        }

        DB::transaction(static function () use ($data, $request): void {
            if ($request->input('mode') === 'replace') {
                InsigniaCatalogue::query()->delete();
            }

            foreach ($data['insignia_catalogues'] as $setData) {
                $insigniaCatalogue = InsigniaCatalogue::updateOrCreate(
                    ['catalogue_title' => $setData['catalogue_title']],
                    ['is_visible' => $setData['is_visible'] ?? true]
                );

                if (! empty($setData['insignia']) && is_array($setData['insignia'])) {
                    foreach ($setData['insignia'] as $insigniaData) {
                        Insignia::updateOrCreate(
                            [
                                'insignia_catalogue_id' => $insigniaCatalogue->id,
                                'insignia_title' => $insigniaData['insignia_title'],
                            ],
                            [
                                'abbreviated_title' => $insigniaData['abbreviated_title'] ?? '',
                                'insignia_synopsis' => $insigniaData['insignia_synopsis'] ?? ($insigniaData['insignia_description'] ?? null),
                                'insignia_sort_order' => $insigniaData['insignia_sort_order'] ?? 0, 'is_visible' => $insigniaData['is_visible'] ?? true,
                                'mid_layer_mode' => $insigniaData['mid_layer_mode'] ?? 'css',
                                'mid_layer_asset' => $insigniaData['mid_layer_asset'] ?? null,
                                'mid_layer_modifier' => $insigniaData['mid_layer_modifier'] ?? null,
                                'mid_layer_hue' => $insigniaData['mid_layer_hue'] ?? null,
                                'top_layer_mode' => $insigniaData['top_layer_mode'] ?? 'image',
                                'top_layer_asset' => $insigniaData['top_layer_asset'] ?? null,
                                'top_layer_modifier' => $insigniaData['top_layer_modifier'] ?? null,
                                'top_layer_hue' => $insigniaData['top_layer_hue'] ?? null,
                            ]
                        );
                    }
                }
            }
        });

        $this->clearInsigniaCaches();

        return $this->jsonSuccess(
            lexicon('msg_Insignia_ImportSuccess', 'Insignia imported successfully.')
        );
    }

    /**
     * Validate and normalise an Insignia creation or update payload.
     *
     * @return array<string, mixed>
     */
    private function validateInsignia(Request $request, ?Insignia $existing = null): array
    {
        $validated = $request->validate([
            'insignia_catalogue_id' => 'required|exists:insignia_catalogues,id',
            'insignia_title' => 'required|string|max:255',
            'abbreviated_title' => 'required|string|max:50',
            'mid_layer_mode' => 'required|in:css,image',
            'mid_layer_asset' => 'nullable|string',
            'mid_layer_modifier' => 'nullable|string',
            'mid_layer_hue' => 'nullable|string|max:50',
            'top_layer_mode' => 'required|in:css,image',
            'top_layer_asset' => 'nullable|string',
            'top_layer_modifier' => 'nullable|string',
            'top_layer_hue' => 'nullable|string|max:50',
            'insignia_synopsis' => 'nullable|string',
            'insignia_description' => 'nullable|string',
            'insignia_sort_order' => 'nullable|integer',
            'is_visible' => 'nullable|boolean',
        ]);

        $synopsis = array_key_exists('insignia_synopsis', $validated)
            ? $validated['insignia_synopsis']
            : ($validated['insignia_description'] ?? $existing?->insignia_synopsis);

        unset($validated['insignia_description']);
        $validated['insignia_synopsis'] = $synopsis;
        $validated['is_visible'] = $request->boolean('is_visible', false);

        return $validated;
    }
}
