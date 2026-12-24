<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CandidatePetition;
use App\Models\CouncilEvaluation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Records and updates council member evaluation votes on pending CandidatePetitions.
 */
class CouncilEvaluationController extends Controller
{
    /**
     * Store or update a council evaluation for a candidate petition.
     */
    public function store(Request $request, int|string $petitionId): JsonResponse
    {
        $this->authoriseAccess(
            ['petitions_evaluate', 'manage_petitions', 'applications_vote', 'manage_applications', 'access_admin'],
            'msg_CandidatePetitions_Unauthorised',
            'Unauthorised access to Petition Management.'
        );

        $validated = $request->validate([
            'evaluation_decision' => 'required|in:accept,reject,abstain',
            'evaluation_commentary' => 'nullable|string|max:1000',
        ]);

        $petition = CandidatePetition::findOrFail($petitionId);

        if (strtolower((string) $petition->petition_status) !== 'pending') {
            return $this->jsonError(
                lexicon('msg_CandidatePetitions_NoLongerPending', 'This candidate petition is no longer pending.'),
                422,
                $petition
            );
        }

        $model = CouncilEvaluation::updateOrCreate(
            [
                'candidate_petition_id' => $petition->id,
                'evaluating_user_id' => auth()->id(),
            ],
            [
                'subject_user_id' => $petition->user_id,
                'evaluation_decision' => $validated['evaluation_decision'],
                'evaluation_commentary' => $validated['evaluation_commentary'] ?? null,
            ]
        );

        return $this->jsonSuccess(
            lexicon('msg_CandidatePetitions_VoteCastSuccess', 'Your council evaluation has been successfully cast.'),
            $model
        );
    }
}
