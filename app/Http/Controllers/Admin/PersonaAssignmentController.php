<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\ChronologicalRegister;
use App\Models\Insignia;
use App\Models\Persona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Handles single-action reassignment of an active persona's duty assignment
 * and insignia, logging promotions/transfers to the Chronological Register.
 */
class PersonaAssignmentController extends Controller
{
    /**
     * Reassign an active persona's duty assignment and insignia.
     */
    public function __invoke(Request $request, int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            [
                'manage_persona_assignments',
                'manage_petitions',
                'manage_insignia',
                'manage_divisions',
                'manage_applications',
                'manage_ranks',
                'manage_sections',
                'access_admin',
                'access-admin',
            ],
            'msg_Roster_Unauthorised',
            'Unauthorised access to Roster Reassignment.'
        );

        $validated = $request->validate([
            'assignment_id' => 'required|exists:assignments,id',
            'insignia_id' => 'required|exists:insignia,id',
            'reason' => 'nullable|string',
        ]);

        $model = Persona::with(['insignia', 'assignment.division'])->findOrFail($id);

        $oldInsignia = $model->insignia;
        $oldAssignment = $model->assignment;

        $insigniaChanged = (int) $model->insignia_id !== (int) $validated['insignia_id'];
        $assignmentChanged = (int) $model->assignment_id !== (int) $validated['assignment_id'];

        $reasonSuffix = ! empty($validated['reason'])
            ? ' Reason: '.$validated['reason']
            : ' (Updated via Roster Management)';

        DB::transaction(static function () use ($model, $validated, $oldInsignia, $oldAssignment, $insigniaChanged, $assignmentChanged, $reasonSuffix): void {
            $model->update([
                'assignment_id' => $validated['assignment_id'],
                'insignia_id' => $validated['insignia_id'],
            ]);

            if ($insigniaChanged) {
                $newInsignia = Insignia::findOrFail($validated['insignia_id']);
                $actionText = 'Insignia changed to';

                if ($oldInsignia) {
                    if ($newInsignia->insignia_sort_order > $oldInsignia->insignia_sort_order) {
                        $actionText = 'Promoted to';
                    } elseif ($newInsignia->insignia_sort_order < $oldInsignia->insignia_sort_order) {
                        $actionText = 'Demoted to';
                    }
                }

                ChronologicalRegister::create([
                    'user_id' => $model->user_id,
                    'persona_id' => $model->id,
                    'register_event_mode' => 'promotion',
                    'chronicle_text' => "{$actionText} {$newInsignia->insignia_title}.{$reasonSuffix}",
                    'authorising_user_id' => auth()->id(),
                    'scope_target' => 'IC',
                ]);
            }

            if ($assignmentChanged) {
                $newAssignment = Assignment::with('division')->findOrFail($validated['assignment_id']);
                $newPosLabel = $newAssignment->division
                    ? "{$newAssignment->assignment_title} ({$newAssignment->division->division_title})"
                    : $newAssignment->assignment_title;

                $oldPosLabel = $oldAssignment
                    ? ($oldAssignment->division ? "{$oldAssignment->assignment_title} ({$oldAssignment->division->division_title})" : $oldAssignment->assignment_title)
                    : 'Unassigned';

                ChronologicalRegister::create([
                    'user_id' => $model->user_id,
                    'persona_id' => $model->id,
                    'register_event_mode' => 'transfer',
                    'chronicle_text' => "Transferred from {$oldPosLabel} to {$newPosLabel}.{$reasonSuffix}",
                    'authorising_user_id' => auth()->id(),
                    'scope_target' => 'IC',
                ]);
            }
        });

        $this->forgetCaches([
            'module_personae_table_divisions',
            'module_division_synopses_divisions',
        ]);

        $model->load(['insignia', 'assignment.division']);

        return $this->jsonSuccess(
            lexicon('msg_Roster_PersonaReassigned', "Persona '{$model->persona_name}' successfully reassigned."),
            $model
        );
    }
}
