<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a candidate application petition submitted for staff or council review.
 */
class CandidatePetition extends Model
{
    protected $table = 'candidate_petitions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'proposed_persona_name',
        'user_id',
        'persona_id',
        'petition_status',
        'lodged_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'persona_id' => 'integer',
            'lodged_at' => 'datetime',
        ];
    }

    /**
     * The persona provisioned from or linked to this petition.
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    /**
     * The user account that lodged this petition.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The dynamic metadata answers submitted with this petition.
     */
    public function entries(): HasMany
    {
        return $this->hasMany(PetitionEntry::class, 'candidate_petition_id');
    }

    /**
     * Legacy alias for entries().
     */
    public function answers(): HasMany
    {
        return $this->entries();
    }

    /**
     * The council evaluations cast on this petition.
     */
    public function evaluations(): HasMany
    {
        return $this->hasMany(CouncilEvaluation::class, 'candidate_petition_id');
    }

    /**
     * Legacy alias for evaluations().
     */
    public function votes(): HasMany
    {
        return $this->evaluations();
    }
}
