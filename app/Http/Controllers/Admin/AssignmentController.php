<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssignmentController extends Controller
{
    /**
     * Clear cached roster and manifest assignment data.
     */
    private function clearAssignmentCaches(): void
    {
        $this->forgetCaches([
            'widget_personae_table_sections',
            'widget_roster_sections',
            'widget_manifest_sections',
            'modules_personae_table_divisions',
            'modules_roster_divisions',
            'modules_manifest_divisions',
        ]);
    }

    public function store(Request $request, int|string|null $id = null): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_divisions', 'manage_sections', 'access_admin'],
            'msg_divisionsAssignments_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $divisionId = $id ?? $request->input('division_id');
        $request->merge(['division_id' => $divisionId]);

        $validated = $request->validate([
            'division_id' => 'required|exists:divisions,id',
            'assignment_title' => 'required|string|max:255',
            'assignment_synopsis' => 'nullable|string',
            'assignment_description' => 'nullable|string',
            'assignment_sort_order' => 'nullable|integer',
            'maximum_occupants' => 'nullable|integer|min:1|max:999',
            'is_recruitment_open' => 'nullable|boolean',
            'is_visible' => 'nullable|boolean',
        ]);

        $synopsis = $validated['assignment_synopsis'] ?? $validated['assignment_description'] ?? null;
        $sortOrder = $validated['assignment_sort_order']
            ?? ((Assignment::where('division_id', $validated['division_id'])->max('assignment_sort_order') ?? 0) + 1);

        $model = Assignment::create([
            'division_id' => $validated['division_id'],
            'assignment_title' => $validated['assignment_title'],
            'assignment_synopsis' => $synopsis,
            'assignment_sort_order' => $sortOrder,
            'maximum_occupants' => $validated['maximum_occupants'] ?? 1,
            'is_recruitment_open' => $request->boolean('is_recruitment_open', false),
            'is_visible' => $request->boolean('is_visible', false),
        ]);

        $this->clearAssignmentCaches();

        return $this->jsonSuccess(
            lexicon('msg_divisionsassignments_PositionCreated', 'Assignment created successfully.'),
            $model
        );
    }

    public function update(Request $request, Assignment $assignment): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_divisions', 'manage_sections', 'access_admin'],
            'msg_divisionsassignments_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $validated = $request->validate([
            'division_id' => 'required|exists:divisions,id',
            'assignment_title' => 'required|string|max:255',
            'assignment_synopsis' => 'nullable|string',
            'assignment_description' => 'nullable|string',
            'assignment_sort_order' => 'nullable|integer',
            'maximum_occupants' => 'nullable|integer|min:1|max:999',
            'is_recruitment_open' => 'nullable|boolean',
            'is_visible' => 'nullable|boolean',
        ]);

        $synopsis = array_key_exists('assignment_synopsis', $validated)
            ? $validated['assignment_synopsis']
            : ($validated['assignment_description'] ?? $assignment->assignment_synopsis);

        $assignment->update([
            'division_id' => $validated['division_id'],
            'assignment_title' => $validated['assignment_title'],
            'assignment_synopsis' => $synopsis,
            'assignment_sort_order' => $validated['assignment_sort_order'] ?? $assignment->assignment_sort_order,
            'maximum_occupants' => $validated['maximum_occupants'] ?? 1,
            'is_recruitment_open' => $request->boolean('is_recruitment_open', false),
            'is_visible' => $request->boolean('is_visible', false),
        ]);

        $this->clearAssignmentCaches();

        return $this->jsonSuccess(
            lexicon('msg_divisionsassignments_PositionUpdated', 'Assignment updated successfully.'),
            $assignment
        );
    }

    public function destroy(Assignment $assignment): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_divisions', 'manage_sections', 'access_admin'],
            'msg_divisionsassignments_Unauthorised',
            'Unauthorised access to Divisions & Assignments.'
        );

        $model = $assignment;
        $assignment->delete();

        $this->clearAssignmentCaches();

        return $this->jsonSuccess(
            lexicon('msg_divisionsassignments_PositionDeleted', 'Assignment deleted successfully.'),
            $model
        );
    }
}