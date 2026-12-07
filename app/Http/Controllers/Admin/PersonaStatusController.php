<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChronologicalRegister;
use App\Models\Persona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PersonaStatusController extends Controller
{
    /**
     * Update a persona's duty status and log the change in the Chronological Register.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            [
                'manage_persona_status',
                'manage_character_status',
                'manage_petitions',
                'manage_applications',
                'access_admin',
                'access-admin',
            ],
            'msg_PersonaStatus_Unauthorised',
            'Unauthorised access to Persona Status Management.'
        );

        $validated = $request->validate([
            'persona_id' => 'required|exists:personae,id',
            'persona_status' => 'required|in:active,loa,eloa,honoured_dead,memorial',
            'chronicle_text' => 'required|string',
        ]);

        $persona = Persona::findOrFail($validated['persona_id']);

        $statusLabels = [
            'active' => 'Active Duty',
            'loa' => 'Leave of Absence (LOA)',
            'eloa' => 'Extended Leave of Absence (ELOA)',
            'honoured_dead' => 'Honoured Dead',
            'memorial' => 'Memorial',
        ];

        $statusName = $statusLabels[$validated['persona_status']] ?? $validated['persona_status'];

        DB::transaction(function () use ($persona, $validated, $statusName): void {
            $persona->persona_status = $validated['persona_status'];
            $persona->save();

            ChronologicalRegister::create([
                'user_id' => $persona->user_id,
                'persona_id' => $persona->id,
                'register_event_mode' => 'status_change',
                'chronicle_text' => "Status changed to {$statusName}. Reason: " . $validated['chronicle_text'],
                'authorising_user_id' => auth()->id(),
                'scope_target' => 'BOTH',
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
            lexicon('msg_PersonaStatus_Updated', 'Persona status updated and logged in chronological register!'),
            $persona
        );
    }
}