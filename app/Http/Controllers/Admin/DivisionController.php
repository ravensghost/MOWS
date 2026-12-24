<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\Division;
use App\Models\DivisionCatalogue;
use App\Models\InsigniaCatalogue;
use App\Services\AiLoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Manages CRUD operations, AI synopsis generation, and JSON manifest export/import
 * for organisational Divisions and their Assignments.
 */
class DivisionController extends Controller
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
     * Display the Divisions & Assignments management hub.
     */
    public function index(): View
    {
        $this->authoriseAccess(
            ['manage_divisions', 'manage_sections', 'access_admin'],
            'msg_Divisions_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $systemBook = $this->loadSystemBook([
            '/admin/divisions',
            'admin/divisions',
            '/admin/sections',
            'admin/sections',
        ]);

        $sections = Division::with([
            'insigniaCatalogue',
            'divisionCatalogue',
            'assignments' => static function ($query): void {
                $query->orderBy('assignment_sort_order')->orderBy('assignment_title');
            },
            'assignments.personae' => static function ($query): void {
                $query->where('persona_status', 'active');
            },
        ])->orderBy('division_sort_order')->get();

        $catalogues = DivisionCatalogue::with('divisions')->orderBy('catalogue_title')->get();
        $insigniaCatalogues = InsigniaCatalogue::orderBy('catalogue_title')->get();

        return view('admin.divisions', compact('sections', 'catalogues', 'insigniaCatalogues', 'systemBook'));
    }

    /**
     * Create a new organisational division.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_divisions', 'manage_sections', 'access_admin'],
            'msg_Divisions_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $validated = $request->validate([
            'division_title' => 'required|string|max:255',
            'division_base_colour' => 'nullable|string|max:9',
            'division_synopsis' => 'nullable|string',
            'division_description' => 'nullable|string',
            'division_sort_order' => 'nullable|integer',
            'is_visible' => 'nullable|boolean',
            'division_catalogue_id' => 'nullable|exists:division_catalogues,id',
            'insignia_catalogue_id' => 'nullable|exists:insignia_catalogues,id',
        ]);

        $synopsis = $validated['division_synopsis'] ?? $validated['division_description'] ?? null;

        $model = Division::create([
            'division_title' => $validated['division_title'],
            'division_synopsis' => $synopsis,
            'division_base_colour' => $validated['division_base_colour'] ?? '#374151FF',
            'division_sort_order' => $validated['division_sort_order'] ?? 0,
            'is_visible' => $request->boolean('is_visible', false),
            'division_catalogue_id' => $validated['division_catalogue_id'] ?? null,
            'insignia_catalogue_id' => $validated['insignia_catalogue_id'] ?? null,
        ]);

        $this->clearDivisionCaches();

        return $this->jsonSuccess(
            lexicon('msg_Divisions_SectionCreated', 'Division created successfully.'),
            $model
        );
    }

    /**
     * Update an existing organisational division.
     */
    public function update(Request $request, Division $division): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_divisions', 'manage_sections', 'access_admin'],
            'msg_Divisions_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $validated = $request->validate([
            'division_title' => 'required|string|max:255',
            'division_base_colour' => 'required|string|max:9',
            'division_synopsis' => 'nullable|string',
            'division_description' => 'nullable|string',
            'division_sort_order' => 'required|integer',
            'is_visible' => 'nullable|boolean',
            'division_catalogue_id' => 'nullable|exists:division_catalogues,id',
            'insignia_catalogue_id' => 'nullable|exists:insignia_catalogues,id',
        ]);

        $synopsis = array_key_exists('division_synopsis', $validated)
            ? $validated['division_synopsis']
            : ($validated['division_description'] ?? $division->division_synopsis);

        $division->update([
            'division_title' => $validated['division_title'],
            'division_synopsis' => $synopsis,
            'division_base_colour' => $validated['division_base_colour'],
            'division_sort_order' => $validated['division_sort_order'],
            'is_visible' => $request->boolean('is_visible', false),
            'division_catalogue_id' => $validated['division_catalogue_id'] ?? null,
            'insignia_catalogue_id' => $validated['insignia_catalogue_id'] ?? null,
        ]);

        $this->clearDivisionCaches();

        return $this->jsonSuccess(
            lexicon('msg_Divisions_SectionUpdated', 'Division updated successfully.'),
            $division
        );
    }

    /**
     * Delete an organisational division.
     */
    public function destroy(Division $division): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_divisions', 'manage_sections', 'access_admin'],
            'msg_Divisions_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $model = $division;
        $division->delete();

        $this->clearDivisionCaches();

        return $this->jsonSuccess(
            lexicon('msg_Divisions_SectionDeleted', 'Division deleted successfully.'),
            $model
        );
    }

    /**
     * Generate a lore-appropriate division synopsis via AiLoreService.
     */
    public function generateSynopsis(Request $request, AiLoreService $aiLoreService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_divisions', 'manage_sections', 'access_admin'],
            'msg_Divisions_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $divisionTitle = trim((string) $request->input('division_title', $request->input('name', '')));
        $hint = trim((string) $request->input('prompt_hint', ''));

        if ($divisionTitle === '') {
            throw ValidationException::withMessages([
                'division_title' => [lexicon('msg_Divisions_EnterNameFirst', 'Please enter a Division Title first.')],
            ]);
        }

        try {
            $generatedText = $aiLoreService->generateSectionDescription($divisionTitle, $hint);
        } catch (\Throwable) {
            $generatedText = "The {$divisionTitle} division is responsible for maintaining operational integrity and strategic objectives.";
        }

        $model = (object) [
            'division_synopsis' => $generatedText,
            'synopsis' => $generatedText,
        ];

        return $this->jsonSuccess(
            lexicon('msg_Divisions_DescGenerated', 'Division synopsis generated successfully.'),
            $model
        );
    }

    /**
     * Export all divisions and their assignments as a downloadable JSON manifest.
     */
    public function export(): StreamedResponse
    {
        $this->authoriseAccess(
            ['manage_divisions', 'manage_sections', 'access_admin'],
            'msg_Divisions_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $divisions = Division::with([
            'insigniaCatalogue',
            'divisionCatalogue',
            'assignments' => static function ($query): void {
                $query->orderBy('assignment_sort_order')->orderBy('assignment_title');
            },
        ])
            ->orderBy('division_sort_order')
            ->get()
            ->map(static function (Division $division): array {
                return [
                    'division_title' => $division->division_title,
                    'division_synopsis' => $division->division_synopsis,
                    'division_base_colour' => $division->division_base_colour,
                    'division_sort_order' => $division->division_sort_order,
                    'is_visible' => (bool) $division->is_visible,
                    'division_catalogue_id' => $division->division_catalogue_id,
                    'insignia_catalogue_id' => $division->insignia_catalogue_id,
                    'insignia_catalogue_code' => $division->insigniaCatalogue?->catalogue_code,
                    'assignments' => $division->assignments->map(static function (Assignment $assignment): array {
                        return [
                            'assignment_title' => $assignment->assignment_title,
                            'assignment_synopsis' => $assignment->assignment_synopsis,
                            'assignment_sort_order' => $assignment->assignment_sort_order,
                            'maximum_occupants' => $assignment->maximum_occupants,
                            'is_recruitment_open' => (bool) $assignment->is_recruitment_open,
                            'is_visible' => (bool) $assignment->is_visible,
                        ];
                    })->all(),
                ];
            });

        $manifest = [
            'meta' => [
                'engine' => 'MOWS Engine',
                'type' => 'divisions_assignments_manifest',
                'version' => '2.0',
                'exported_at' => now()->toIso8601String(),
            ],
            'divisions' => $divisions->all(),
        ];

        return response()->streamDownload(static function () use ($manifest): void {
            echo json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, 'mows_divisions_assignments_export.json', [
            'Content-Type' => 'application/json',
        ]);
    }

    /**
     * Download a starter JSON template for importing divisions and assignments.
     */
    public function template(): StreamedResponse
    {
        $this->authoriseAccess(
            ['manage_divisions', 'manage_sections', 'access_admin'],
            'msg_Divisions_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $template = [
            'meta' => [
                'engine' => 'MOWS Engine',
                'type' => 'divisions_assignments_manifest',
                'version' => '2.0',
                'exported_at' => now()->toIso8601String(),
            ],
            'divisions' => [
                [
                    'division_title' => 'Command',
                    'division_synopsis' => 'Station command and executive management.',
                    'division_base_colour' => '#dc2626FF',
                    'division_sort_order' => 1,
                    'is_visible' => true,
                    'division_catalogue_id' => null,
                    'insignia_catalogue_id' => null,
                    'insignia_catalogue_code' => 'writers',
                    'assignments' => [
                        [
                            'assignment_title' => 'Commanding Officer',
                            'assignment_synopsis' => 'Overall station command.',
                            'assignment_sort_order' => 1,
                            'maximum_occupants' => 1,
                            'is_recruitment_open' => true,
                            'is_visible' => true,
                        ],
                    ],
                ],
            ],
        ];

        return response()->streamDownload(static function () use ($template): void {
            echo json_encode($template, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, 'mows_divisions_assignments_template.json', [
            'Content-Type' => 'application/json',
        ]);
    }

    /**
     * Import divisions and assignments from a JSON manifest in merge or replace mode.
     */
    public function import(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_divisions', 'manage_sections', 'access_admin'],
            'msg_Divisions_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $request->validate([
            'file' => 'required|file|mimes:json,txt|max:2048',
            'mode' => 'required|in:merge,replace',
        ]);

        $path = $request->file('file')->getRealPath();
        $content = file_get_contents((string) $path);
        $data = json_decode((string) $content, true);

        if (! isset($data['divisions']) || ! is_array($data['divisions'])) {
            throw ValidationException::withMessages([
                'file' => [lexicon('msg_Divisions_InvalidManifest', 'Invalid divisions manifest format.')],
            ]);
        }

        $importedDivisions = [];

        DB::transaction(static function () use ($data, $request, &$importedDivisions): void {
            if ($request->input('mode') === 'replace') {
                Division::query()->delete();
            }

            foreach ($data['divisions'] as $divData) {
                $insigniaCatalogueId = $divData['insignia_catalogue_id'] ?? null;
                if (! $insigniaCatalogueId && ! empty($divData['insignia_catalogue_code'])) {
                    $catalogue = InsigniaCatalogue::where('catalogue_code', $divData['insignia_catalogue_code'])->first();
                    $insigniaCatalogueId = $catalogue?->id;
                }

                $division = Division::updateOrCreate(
                    ['division_title' => $divData['division_title']],
                    [
                        'division_synopsis' => $divData['division_synopsis'] ?? ($divData['division_description'] ?? null),
                        'division_base_colour' => $divData['division_base_colour'] ?? '#374151FF',
                        'division_sort_order' => $divData['division_sort_order'] ?? 0,
                        'is_visible' => $divData['is_visible'] ?? true,
                        'division_catalogue_id' => $divData['division_catalogue_id'] ?? null,
                        'insignia_catalogue_id' => $insigniaCatalogueId,
                    ]
                );

                if (! empty($divData['assignments']) && is_array($divData['assignments'])) {
                    foreach ($divData['assignments'] as $index => $assignData) {
                        Assignment::updateOrCreate(
                            [
                                'division_id' => $division->id,
                                'assignment_title' => $assignData['assignment_title'],
                            ],
                            [
                                'assignment_synopsis' => $assignData['assignment_synopsis'] ?? ($assignData['assignment_description'] ?? null),
                                'assignment_sort_order' => $assignData['assignment_sort_order'] ?? ($index + 1),
                                'maximum_occupants' => $assignData['maximum_occupants'] ?? 1,
                                'is_recruitment_open' => $assignData['is_recruitment_open'] ?? true,
                                'is_visible' => $assignData['is_visible'] ?? true,
                            ]
                        );
                    }
                }

                $importedDivisions[] = $division;
            }
        });

        $this->clearDivisionCaches();

        return $this->jsonSuccess(
            lexicon('msg_Divisions_ImportSuccess', 'Divisions and assignments imported successfully.'),
            $importedDivisions
        );
    }
}
