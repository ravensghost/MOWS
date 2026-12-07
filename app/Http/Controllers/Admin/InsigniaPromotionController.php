<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChronologicalRegister;
use App\Models\Insignia;
use App\Models\Persona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InsigniaPromotionController extends Controller
{
    /**
     * Update a persona's insignia and log the promotion or demotion in the Chronological Register.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            [
                'manage_insignia',
                'manage_character_ranks',
                'manage_ranks',
                'manage_distinctions',
                'manage_awards',
                'manage_petitions',
                'manage_applications',
                'access_admin',
                'access-admin',
            ],
            'msg_Ranks_Unauthorised',
            'Unauthorised access to Insignia Management.'
        );

        $validated = $request->validate([
            'persona_id' => 'required|exists:personae,id',
            'insignia_id' => 'required|exists:insignia,id',
            'chronicle_text' => 'required|string',
        ]);

        $persona = Persona::with('insignia')->findOrFail($validated['persona_id']);
        $newInsignia = Insignia::findOrFail($validated['insignia_id']);
        $oldInsignia = $persona->insignia;

        $actionText = 'Insignia changed to';
        if ($oldInsignia) {
            if ($newInsignia->insignia_sort_order > $oldInsignia->insignia_sort_order) {
                $actionText = 'Promoted to';
            } elseif ($newInsignia->insignia_sort_order < $oldInsignia->insignia_sort_order) {
                $actionText = 'Demoted to';
            }
        }

        DB::transaction(function () use ($persona, $newInsignia, $actionText, $validated): void {
            $persona->insignia_id = $newInsignia->id;
            $persona->save();

            ChronologicalRegister::create([
                'user_id' => $persona->user_id,
                'persona_id' => $persona->id,
                'register_event_mode' => 'promotion',
                'chronicle_text' => "{$actionText} {$newInsignia->insignia_title}. Reason: " . $validated['chronicle_text'],
                'authorising_user_id' => auth()->id(),
                'scope_target' => 'IC',
            ]);
        });

        $this->forgetCaches([
            'widget_roster_sections',
            'widget_personae_table_sections',
            'widget_roster_divisions',
            'widget_personae_table_divisions',
            'modules_roster_divisions',
            'modules_personae_table_divisions',
        ]);

        return $this->jsonSuccess(
            lexicon('msg_Ranks_Promoted', 'Insignia updated and logged in chronological register!'),
            $persona
        );
    }
}