<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompendiumPreset;
use App\Services\CompendiumPackagingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompendiumExporterController extends Controller
{
    /**
     * Verify that the current user holds Webmaster or Global Configurations clearance.
     */
    private function authoriseExporterAccess(): void
    {
        $user = auth()->user();

        abort_unless(
            $user && (
                $user->role === 'webmaster'
                || (method_exists($user, 'hasRole') && $user->hasRole('webmaster'))
                || $user->can('manage_configurations')
                || $user->can('manage_settings')
            ),
            403,
            lexicon('msg_Compendium_Unauthorised', 'Unauthorised access to Compendium Exporter.')
        );
    }

    /**
     * Compile and download a Starter-Pack Compendium .zip archive for the selected preset.
     */
    public function export(Request $request, CompendiumPackagingService $packager): BinaryFileResponse|JsonResponse|RedirectResponse
    {
        $this->authoriseExporterAccess();

        $validated = $request->validate([
            'preset' => 'nullable|string|max:100',
            'skin_directory' => 'nullable|string|max:100',
        ]);

        $presetSlug = trim((string) ($validated['preset'] ?? 'blank')) ?: 'blank';
        $skinDirectory = isset($validated['skin_directory']) && trim((string) $validated['skin_directory']) !== ''
            ? basename(trim((string) $validated['skin_directory']))
            : null;

        try {
            $zipPath = $packager->buildStarterPackZip($presetSlug, $skinDirectory);

            return response()->download($zipPath)->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            $errorMessage = lexicon(
                'msg_Compendium_BuildFailed',
                'Failed to compile starter-pack compendium: ' . $e->getMessage()
            );

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $errorMessage,
                    'data' => null,
                    'redirect' => null,
                ], 500);
            }

            return back()->with('error', $errorMessage);
        }
    }

    /**
     * Export a standalone granular JSON manifest for a specific domain, optionally scoped by ?preset={slug}.
     */
    public function manifest(Request $request, string $domain, CompendiumPackagingService $packager): StreamedResponse|JsonResponse
    {
        $this->authoriseExporterAccess();

        $presetSlug = $request->query('preset');
        $presetSlug = is_string($presetSlug) && trim($presetSlug) !== '' ? trim($presetSlug) : null;

        try {
            $payload = $packager->exportDomainManifest($domain, $presetSlug);
            $safeDomain = preg_replace('/[^a-zA-Z0-9_\-]/', '', $domain);
            $presetSuffix = $presetSlug ? '_' . preg_replace('/[^a-zA-Z0-9_\-]/', '', $presetSlug) : '';
            $filename = 'mows_' . $safeDomain . $presetSuffix . '_manifest_' . now()->format('Y-m-d') . '.json';

            return response()->streamDownload(function () use ($payload) {
                echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }, $filename, [
                'Content-Type' => 'application/json',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => lexicon('msg_Compendium_ManifestFailed', $e->getMessage()),
                'data' => null,
                'redirect' => null,
            ], 422);
        }
    }

    /**
     * Store a new universe preset in the Master Site compendium_presets registry.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authoriseExporterAccess();

        $payload = $this->validatePresetPayload($request);
        $preset = CompendiumPreset::create($payload);

        return response()->json([
            'status' => 'success',
            'message' => lexicon('msg_Compendium_PresetCreated', 'Compendium preset created successfully.'),
            'data' => $preset,
            'redirect' => null,
        ], 200);
    }

    /**
     * Update an existing universe preset in the compendium_presets registry.
     */
    public function update(Request $request, CompendiumPreset $preset): JsonResponse
    {
        $this->authoriseExporterAccess();

        $payload = $this->validatePresetPayload($request, $preset);
        $preset->update($payload);

        return response()->json([
            'status' => 'success',
            'message' => lexicon('msg_Compendium_PresetUpdated', 'Compendium preset updated successfully.'),
            'data' => $preset->fresh(),
            'redirect' => null,
        ], 200);
    }

    /**
     * Delete a universe preset from the compendium_presets registry.
     */
    public function destroy(CompendiumPreset $preset): JsonResponse
    {
        $this->authoriseExporterAccess();

        $deleted = $preset->toArray();
        $preset->delete();

        return response()->json([
            'status' => 'success',
            'message' => lexicon('msg_Compendium_PresetDeleted', 'Compendium preset deleted successfully.'),
            'data' => $deleted,
            'redirect' => null,
        ], 200);
    }

    /**
     * Validate and normalise incoming CompendiumPreset form fields (supporting both array and JSON textarea inputs).
     *
     * @return array<string, mixed>
     */
    protected function validatePresetPayload(Request $request, ?CompendiumPreset $existing = null): array
    {
        $rawSlug = strtolower(trim((string) $request->input('preset_slug', '')));
        $normalisedSlug = (string) preg_replace('/[^a-z0-9_\-]/', '_', $rawSlug);
        $request->merge(['preset_slug' => $normalisedSlug]);

        $validated = $request->validate([
            'preset_slug' => [
                'required',
                'string',
                'max:100',
                Rule::unique('compendium_presets', 'preset_slug')->ignore($existing?->id),
            ],
            'display_name' => 'required|string|max:255',
            'genre_family' => 'nullable|string|max:100',
            'faction_era_tag' => 'nullable|string|max:150',
            'target_skin' => 'nullable|string|max:100',
            'bundled_fonts_json' => 'nullable',
            'asset_folders_json' => 'nullable',
            'scope_rules_json' => 'nullable',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $bundledFonts = $this->parseFontListInput($request->input('bundled_fonts_json'));
        $assetFolders = $this->parseJsonObjectInput($request->input('asset_folders_json'), 'asset_folders_json');
        $scopeRules = $this->parseJsonObjectInput($request->input('scope_rules_json'), 'scope_rules_json');

        $targetSkin = trim((string) ($validated['target_skin'] ?? ''));

        return [
            'preset_slug' => $validated['preset_slug'],
            'display_name' => trim((string) $validated['display_name']),
            'genre_family' => isset($validated['genre_family']) && trim((string) $validated['genre_family']) !== ''
                ? trim((string) $validated['genre_family'])
                : null,
            'faction_era_tag' => isset($validated['faction_era_tag']) && trim((string) $validated['faction_era_tag']) !== ''
                ? trim((string) $validated['faction_era_tag'])
                : null,
            'target_skin' => $targetSkin !== '' ? basename($targetSkin) : 'default',
            'bundled_fonts_json' => $bundledFonts,
            'asset_folders_json' => $assetFolders,
            'scope_rules_json' => $scopeRules,
            'is_active' => $request->boolean('is_active', false),
            'sort_order' => isset($validated['sort_order'])
                ? (int) $validated['sort_order']
                : ($existing?->sort_order ?? ((int) (CompendiumPreset::max('sort_order') ?? 0) + 1)),
        ];
    }

    /**
     * Normalise bundled_fonts_json from a multi-select array, JSON array string, or comma/newline-separated list.
     *
     * @return array<int, string>
     */
    protected function parseFontListInput(mixed $input): array
    {
        if ($input === null || $input === '') {
            return [];
        }

        $items = [];

        if (is_array($input)) {
            $items = $input;
        } elseif (is_string($input)) {
            $trimmed = trim($input);
            if ($trimmed === '') {
                return [];
            }

            if (str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
                    throw ValidationException::withMessages([
                        'bundled_fonts_json' => [lexicon('msg_Compendium_InvalidFontsJson', 'Bundled fonts must be a valid JSON array or comma-separated list of .woff2 filenames.')],
                    ]);
                }
                $items = $decoded;
            } else {
                $items = preg_split('/[\r\n,]+/', $trimmed) ?: [];
            }
        }

        return array_values(array_unique(array_filter(
            array_map(static fn ($f): string => basename(trim((string) $f)), $items),
            static fn (string $f): bool => $f !== '' && str_ends_with(strtolower($f), '.woff2')
        )));
    }

    /**
     * Decode an associative JSON payload from a textarea string or array, throwing a clean 422 validation error if malformed.
     *
     * @return array<string, mixed>
     */
    protected function parseJsonObjectInput(mixed $input, string $fieldName): array
    {
        if ($input === null || $input === '' || $input === []) {
            return [];
        }

        if (is_array($input)) {
            return $input;
        }

        if (is_string($input)) {
            $trimmed = trim($input);
            if ($trimmed === '') {
                return [];
            }

            $decoded = json_decode($trimmed, true);
            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
                throw ValidationException::withMessages([
                    $fieldName => [lexicon('msg_Compendium_InvalidJsonField', "Invalid JSON syntax in {$fieldName}: " . json_last_error_msg())],
                ]);
            }

            return $decoded;
        }

        return [];
    }
}