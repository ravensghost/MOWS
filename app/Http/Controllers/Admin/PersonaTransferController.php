<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\ChronologicalRegister;
use App\Models\Persona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PersonaTransferController extends Controller
{
    /**
     * Transfer a persona to a new duty assignment and log the orders in the Chronological Register.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            [
                'manage_persona_assignments',
                'manage_divisions',
                'manage_petitions',
                'manage_sections',
                'manage_applications',
                'access_admin',
                'access-admin',
            ],
            'msg_PersonaTransfer_Unauthorised',
            'Unauthorised access to Persona Transfer.'
        );

        $validated = $request->validate([
            'persona_id' => 'required|exists:personae,id',
            'assignment_id' => 'required|exists:assignments,id',
            'chronicle_text' => 'required|string',
        ]);

        $persona = Persona::findOrFail($validated['persona_id']);
        $newAssignment = Assignment::with('division')->findOrFail($validated['assignment_id']);

        $assignmentLabel = $newAssignment->division
            ? "{$newAssignment->assignment_title} ({$newAssignment->division->division_title})"
            : $newAssignment->assignment_title;

        DB::transaction(function () use ($persona, $newAssignment, $assignmentLabel, $validated): void {
            $persona->assignment_id = $newAssignment->id;
            $persona->save();

            ChronologicalRegister::create([
                'user_id' => $persona->user_id,
                'persona_id' => $persona->id,
                'register_event_mode' => 'transfer',
                'chronicle_text' => "Transferred to {$assignmentLabel}. Orders: " . $validated['chronicle_text'],
                'authorising_user_id' => auth()->id(),
                'scope_target' => 'IC',
            ]);
        });

        $this->forgetCaches([
            'widget_roster_sections',
            'widget_manifest_sections',
            'widget_personae_table_sections',
            'modules_roster_divisions',
            'modules_manifest_divisions',
            'modules_personae_table_divisions',
        ]);

        return $this->jsonSuccess(
            lexicon('msg_PersonaTransfer_Updated', 'Persona transferred and logged in chronological register!'),
            $persona
        );
    }
}