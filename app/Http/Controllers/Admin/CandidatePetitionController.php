<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\CandidatePetition;
use App\Models\ChronologicalRegister;
use App\Models\Configuration;
use App\Models\CorrespondenceThread;
use App\Models\Division;
use App\Models\Insignia;
use App\Models\InsigniaCatalogue;
use App\Models\Metadata;
use App\Models\Persona;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Manages the Candidate Petition review queue, persona provisioning on approval,
 * rejection protocols, and active persona assignment/insignia reassignments.
 */
class CandidatePetitionController extends Controller
{
    /**
     * Flush cached roster and division synopsis keys after petition or persona mutations.
     */
    private function clearRosterCaches(): void
    {
        $this->forgetCaches([
            'module_personae_table_divisions',
            'module_division_synopses_divisions',
        ]);
    }

    /**
     * Display the Candidate Petition & Roster Queue inside the Admin Control Panel.
     */
    public function index(Request $request): View|JsonResponse
    {
        $this->authoriseAccess(
            [
                'petitions_view',
                'petitions_evaluate',
                'manage_petitions',
                'applications_view',
                'applications_vote',
                'manage_applications',
                'access_admin',
            ],
            'msg_CandidatePetitions_Unauthorised',
            'Unauthorised access to Petition Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/candidate-petitions');

        $reviewMode = Configuration::where('configuration_token', 'approval_review_mode')
            ->value('configuration_payload') ?? 'single';

        $metadataById = Metadata::all()->keyBy('id');

        $petitions = CandidatePetition::with(['user', 'persona', 'entries', 'answers', 'evaluations', 'votes'])
            ->withCount('evaluations')
            ->orderBy('lodged_at', 'desc')
            ->get();

        foreach ($petitions as $petition) {
            foreach ($petition->entries as $entry) {
                $meta = $metadataById->get($entry->metadata_id);

                $entry->setRelation('metadata', $meta);
                $entry->setRelation('formField', (object) [
                    'id' => $meta?->id ?? $entry->metadata_id,
                    'metadata_title' => $meta?->metadata_title ?? ('Field #'.$entry->metadata_id),
                    'metadata_mode' => $meta?->metadata_mode ?? 'text',
                    'metadata_sort_order' => $meta?->metadata_sort_order ?? 999,
                ]);
            }

            $petition->setRelation('answers', $petition->entries);
        }

        if ($request->wantsJson()) {
            return $this->jsonSuccess(
                lexicon('msg_CandidatePetitions_LoadedSuccess', 'Candidate petitions retrieved successfully.'),
                $petitions
            );
        }

        $activePersonae = Persona::with(['assignment', 'insignia', 'user'])
            ->whereIn('persona_status', ['active', 'loa', 'eloa'])
            ->orderBy('persona_name')
            ->get();

        $divisions = Division::with(['assignments' => static function ($query): void {
            $query->orderBy('assignment_sort_order')->orderBy('assignment_title');
        }])->orderBy('division_sort_order')->get();

        $insigniaCatalogues = InsigniaCatalogue::with(['insignia' => static function ($query): void {
            $query->orderBy('insignia_sort_order', 'desc');
        }])->get();

        $assignments = Assignment::orderBy('assignment_sort_order')->orderBy('assignment_title')->get();
        $insignias = Insignia::orderBy('insignia_sort_order', 'desc')->get();

        return view('admin.candidate_petitions', [
            'systemBook' => $systemBook,
            'petitions' => $petitions,
            'activePersonae' => $activePersonae,
            'personas' => $activePersonae,
            'divisions' => $divisions,
            'insigniaCatalogues' => $insigniaCatalogues,
            'assignments' => $assignments,
            'insignias' => $insignias,
            'reviewMode' => $reviewMode,
        ]);
    }

    /**
     * Store a newly created candidate petition from the Admin Control Panel.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_petitions', 'manage_applications', 'access_admin'],
            'msg_CandidatePetitions_Unauthorised',
            'Unauthorised access to Petition Management.'
        );

        $validated = $request->validate([
            'proposed_persona_name' => 'required|string|max:255',
            'user_id' => 'nullable|integer|exists:users,id',
            'persona_id' => 'nullable|integer|exists:personae,id',
            'petition_status' => 'nullable|string|max:50',
        ]);

        $model = CandidatePetition::create([
            'user_id' => $validated['user_id'] ?? auth()->id(),
            'persona_id' => $validated['persona_id'] ?? null,
            'proposed_persona_name' => $validated['proposed_persona_name'],
            'petition_status' => $validated['petition_status'] ?? 'Pending',
            'lodged_at' => now(),
        ]);

        return $this->jsonSuccess(
            lexicon('msg_CandidatePetitions_CreatedSuccess', 'Candidate petition created successfully.'),
            $model
        );
    }

    /**
     * Update an existing candidate petition record.
     */
    public function update(Request $request, int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_petitions', 'manage_applications', 'access_admin'],
            'msg_CandidatePetitions_Unauthorised',
            'Unauthorised access to Petition Management.'
        );

        $validated = $request->validate([
            'proposed_persona_name' => 'sometimes|required|string|max:255',
            'persona_id' => 'nullable|integer|exists:personae,id',
            'petition_status' => 'sometimes|required|string|max:50',
            'assignment_id' => 'nullable|integer|exists:assignments,id',
            'insignia_id' => 'nullable|integer|exists:insignia,id',
        ]);

        $model = CandidatePetition::findOrFail($id);

        $model->update([
            'proposed_persona_name' => $validated['proposed_persona_name'] ?? $model->proposed_persona_name,
            'persona_id' => array_key_exists('persona_id', $validated) ? $validated['persona_id'] : $model->persona_id,
            'petition_status' => $validated['petition_status'] ?? $model->petition_status,
        ]);

        if ($model->persona_id && (! empty($validated['assignment_id']) || ! empty($validated['insignia_id']))) {
            $persona = Persona::find($model->persona_id);
            if ($persona) {
                $persona->update([
                    'persona_name' => $validated['proposed_persona_name'] ?? $persona->persona_name,
                    'assignment_id' => $validated['assignment_id'] ?? $persona->assignment_id,
                    'insignia_id' => $validated['insignia_id'] ?? $persona->insignia_id,
                ]);
            }
        }

        $this->clearRosterCaches();
        $model->load(['user', 'persona', 'entries', 'evaluations']);

        return $this->jsonSuccess(
            lexicon('msg_CandidatePetitions_UpdatedSuccess', 'Candidate petition updated successfully.'),
            $model
        );
    }

    /**
     * Delete a candidate petition record.
     */
    public function destroy(int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_petitions', 'manage_applications', 'access_admin'],
            'msg_CandidatePetitions_Unauthorised',
            'Unauthorised access to Petition Management.'
        );

        $model = CandidatePetition::findOrFail($id);
        $model->delete();

        return $this->jsonSuccess(
            lexicon('msg_CandidatePetitions_DeletedSuccess', 'Candidate petition deleted successfully.'),
            $model
        );
    }

    /**
     * Approve a pending candidate petition, create the Persona, migrate chronological register records
     * and custom metadata attributes, and notify the petitioner.
     */
    public function approve(Request $request, AuditLogService $auditLogService, int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['petitions_approve', 'manage_petitions', 'applications_approve', 'manage_applications', 'access_admin'],
            'msg_CandidatePetitions_Unauthorised',
            'Unauthorised access to Petition Management.'
        );

        $validated = $request->validate([
            'assignment_id' => 'nullable|integer|exists:assignments,id',
            'insignia_id' => 'nullable|integer|exists:insignia,id',
        ]);

        $model = CandidatePetition::with(['entries', 'user', 'persona'])->findOrFail($id);

        if (strtolower((string) $model->petition_status) !== 'pending') {
            return $this->jsonError(
                lexicon('msg_CandidatePetitions_NotPending', 'This petition is no longer pending review.'),
                422,
                $model
            );
        }

        $assignmentId = $validated['assignment_id']
            ?? $model->persona?->assignment_id
            ?? Assignment::orderBy('assignment_sort_order')->orderBy('id')->value('id');

        $insigniaId = $validated['insignia_id']
            ?? $model->persona?->insignia_id
            ?? Insignia::orderBy('insignia_sort_order')->value('id');

        $metadataById = Metadata::all()->keyBy('id');

        DB::transaction(static function () use ($model, $assignmentId, $insigniaId, $metadataById): void {
            $persona = Persona::create([
                'user_id' => $model->user_id,
                'persona_name' => $model->proposed_persona_name,
                'persona_status' => 'active',
                'assignment_id' => $assignmentId,
                'insignia_id' => $insigniaId,
            ]);

            foreach ($model->entries as $entry) {
                $meta = $metadataById->get($entry->metadata_id);
                $mode = $meta?->metadata_mode ?? 'text';
                $keyName = $meta?->metadata_title ?? ('field_'.$entry->metadata_id);

                if (in_array($mode, ['service_record', 'servicerecord'], true) && ! empty($entry->petition_answer)) {
                    $records = json_decode((string) $entry->petition_answer, true);
                    if (is_array($records)) {
                        foreach ($records as $record) {
                            $desc = trim((string) ($record['chronicle_text'] ?? ''));
                            if ($desc === '') {
                                continue;
                            }

                            $era = trim((string) ($record['era'] ?? $record['in_universe_date'] ?? ''));
                            $chronicleText = $era !== '' ? "[{$era}] {$desc}" : $desc;
                            $eventMode = in_array($record['register_event_mode'] ?? '', ChronologicalRegister::allEventTypes(), true)
                                ? $record['register_event_mode']
                                : 'background';

                            ChronologicalRegister::create([
                                'user_id' => $model->user_id,
                                'persona_id' => $persona->id,
                                'register_event_mode' => $eventMode,
                                'chronicle_text' => $chronicleText,
                                'authorising_user_id' => auth()->id(),
                                'scope_target' => 'IC',
                            ]);
                        }
                    }
                } else {
                    $persona->attributes()->updateOrCreate(
                        ['attribute_key' => $keyName],
                        ['attribute_value' => (string) $entry->petition_answer]
                    );
                }
            }

            $assignmentTitle = $assignmentId
                ? (Assignment::where('id', $assignmentId)->value('assignment_title') ?? 'Assigned Position')
                : 'Unassigned';
            $insigniaTitle = $insigniaId
                ? (Insignia::where('id', $insigniaId)->value('insignia_title') ?? 'Assigned Insignia')
                : 'Unranked';

            ChronologicalRegister::create([
                'user_id' => $model->user_id,
                'persona_id' => $persona->id,
                'register_event_mode' => 'assignment',
                'chronicle_text' => "Petition approved. Integrated into active roster as {$insigniaTitle}, {$assignmentTitle}.",
                'authorising_user_id' => auth()->id(),
                'scope_target' => 'BOTH',
            ]);

            $model->update([
                'persona_id' => $persona->id,
                'petition_status' => 'Approved',
            ]);

            if ($model->user) {
                $model->user->setAttr('app_status', 'approved');
            }
        });

        $this->clearRosterCaches();

        $auditLogService->record(
            $request->user(),
            'petition.approved',
            $model,
            "Approved candidate petition for '{$model->proposed_persona_name}' (Persona #{$model->persona_id})."
        );

        if ($model->user && class_exists(CorrespondenceThread::class)) {
            CorrespondenceThread::createSystemMessage(
                auth()->user(),
                [$model->user],
                "Your candidate petition for **{$model->proposed_persona_name}** has been approved and integrated into the active roster!",
                'Petition Approved: '.$model->proposed_persona_name
            );
        }

        $model->load(['persona', 'user', 'entries', 'evaluations']);

        return $this->jsonSuccess(
            lexicon('msg_CandidatePetitions_ApprovedSuccess', 'Petition approved and persona integrated into the active roster!'),
            $model
        );
    }

    /**
     * Reject a pending candidate petition and execute the configured rejection protocol.
     */
    public function reject(Request $request, AuditLogService $auditLogService, int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['petitions_approve', 'manage_petitions', 'applications_approve', 'manage_applications', 'access_admin'],
            'msg_CandidatePetitions_Unauthorised',
            'Unauthorised access to Petition Management.'
        );

        $model = CandidatePetition::with('user')->findOrFail($id);

        if (strtolower((string) $model->petition_status) !== 'pending') {
            return $this->jsonError(
                lexicon('msg_CandidatePetitions_NotPending', 'This petition is no longer pending review.'),
                422,
                $model
            );
        }

        $rejectionProtocol = Configuration::where('configuration_token', 'rejection_protocol')
            ->value('configuration_payload') ?? 'soft_lock';

        DB::transaction(static function () use ($model, $rejectionProtocol): void {
            $model->update([
                'petition_status' => 'Rejected',
            ]);

            $applicant = $model->user;

            if ($applicant) {
                $hasActivePersonae = $applicant->personae()->exists();

                if ($rejectionProtocol === 'hard_purge' && ! $hasActivePersonae && $applicant->role !== 'webmaster') {
                    $applicant->delete();
                } else {
                    $applicant->setAttr('app_status', 'rejected');

                    if (class_exists(CorrespondenceThread::class)) {
                        CorrespondenceThread::createSystemMessage(
                            auth()->user(),
                            [$applicant],
                            "Your candidate petition for **{$model->proposed_persona_name}** was not approved at this time.",
                            'Petition Outcome: '.$model->proposed_persona_name
                        );
                    }
                }
            }
        });

        $auditLogService->record(
            $request->user(),
            'petition.rejected',
            $model,
            "Rejected candidate petition for '{$model->proposed_persona_name}' (protocol: {$rejectionProtocol})."
        );

        $model->load(['persona', 'user', 'entries', 'evaluations']);

        return $this->jsonSuccess(
            lexicon('msg_CandidatePetitions_RejectedSuccess', 'Petition has been rejected.'),
            $model
        );
    }

    /**
     * Reassign an active persona's assignment and insignia, logging changes to the ChronologicalRegister.
     */
    public function reassign(Request $request, int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_petitions', 'manage_persona_assignments', 'manage_applications', 'access_admin'],
            'msg_CandidatePetitions_Unauthorised',
            'Unauthorised access to Petition Management.'
        );

        $validated = $request->validate([
            'assignment_id' => 'required|integer|exists:assignments,id',
            'insignia_id' => 'required|integer|exists:insignia,id',
        ]);

        $model = Persona::findOrFail($id);

        $oldAssignmentId = $model->assignment_id;
        $oldInsigniaId = $model->insignia_id;

        $model->update([
            'assignment_id' => $validated['assignment_id'],
            'insignia_id' => $validated['insignia_id'],
        ]);

        if ((int) $oldInsigniaId !== (int) $validated['insignia_id']) {
            $newInsigniaTitle = Insignia::where('id', $validated['insignia_id'])->value('insignia_title') ?? 'New Insignia';
            ChronologicalRegister::create([
                'user_id' => $model->user_id,
                'persona_id' => $model->id,
                'register_event_mode' => 'promotion',
                'chronicle_text' => "Insignia updated to {$newInsigniaTitle}.",
                'authorising_user_id' => auth()->id(),
                'scope_target' => 'IC',
            ]);
        }

        if ((int) $oldAssignmentId !== (int) $validated['assignment_id']) {
            $newAssignmentTitle = Assignment::where('id', $validated['assignment_id'])->value('assignment_title') ?? 'New Assignment';
            ChronologicalRegister::create([
                'user_id' => $model->user_id,
                'persona_id' => $model->id,
                'register_event_mode' => 'transfer',
                'chronicle_text' => "Transferred to assignment: {$newAssignmentTitle}.",
                'authorising_user_id' => auth()->id(),
                'scope_target' => 'IC',
            ]);
        }

        $this->clearRosterCaches();

        return $this->jsonSuccess(
            lexicon('msg_CandidatePetitions_ReassignedSuccess', 'Persona assignment updated successfully.'),
            $model
        );
    }
}
