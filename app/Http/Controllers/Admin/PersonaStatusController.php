<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChronologicalRegister;
use App\Models\Persona;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Handles single-action duty status updates for a persona, recording changes
 * in both the Chronological Register and immutable Audit Trail.
 */
class PersonaStatusController extends Controller
{
    /**
     * Update a persona's duty status and log the change in the Chronological Register and Audit Trail.
     */
    public function __invoke(Request $request, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            [
                'manage_persona_assignments',
                'manage_chronological_registers',
                'manage_petitions',
                'access_admin',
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
        $previousStatus = (string) $persona->persona_status;

        $statusLabels = [
            'active' => 'Active Duty',
            'loa' => 'Leave of Absence (LOA)',
            'eloa' => 'Extended Leave of Absence (ELOA)',
            'honoured_dead' => 'Honoured Dead',
            'memorial' => 'Memorial',
        ];

        $statusName = $statusLabels[$validated['persona_status']] ?? $validated['persona_status'];

        DB::transaction(static function () use ($persona, $validated, $statusName): void {
            $persona->persona_status = $validated['persona_status'];
            $persona->save();

            ChronologicalRegister::create([
                'user_id' => $persona->user_id,
                'persona_id' => $persona->id,
                'register_event_mode' => 'status_change',
                'chronicle_text' => "Status changed to {$statusName}. Reason: ".$validated['chronicle_text'],
                'authorising_user_id' => auth()->id(),
                'scope_target' => 'BOTH',
            ]);
        });

        $this->forgetCaches([
            'module_personae_table_divisions',
            'module_division_synopses_divisions',
        ]);

        $auditLogService->record(
            $request->user(),
            'persona.status_changed',
            $persona,
            "Changed persona '{$persona->persona_name}' status: {$previousStatus} -> {$validated['persona_status']}."
        );

        return $this->jsonSuccess(
            lexicon('msg_PersonaStatus_Updated', 'Persona status updated and logged in chronological register!'),
            $persona
        );
    }
}
