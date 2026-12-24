<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Records a council member's evaluation vote and commentary on a CandidatePetition.
 */
class CouncilEvaluation extends Model
{
    protected $table = 'council_evaluations';

    /**
     * @var array<int, string>
     */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'candidate_petition_id' => 'integer',
            'subject_user_id' => 'integer',
            'evaluating_user_id' => 'integer',
        ];
    }

    /**
     * The applicant user account being evaluated.
     */
    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    /**
     * The staff or council member who cast this evaluation.
     */
    public function evaluatingUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluating_user_id');
    }

    /**
     * The candidate petition this evaluation applies to.
     */
    public function candidatePetition(): BelongsTo
    {
        return $this->belongsTo(CandidatePetition::class, 'candidate_petition_id');
    }
}
