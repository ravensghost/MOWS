<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores a single dynamic metadata field answer submitted on a CandidatePetition.
 */
class PetitionEntry extends Model
{
    protected $table = 'petition_entries';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'candidate_petition_id',
        'metadata_id',
        'petition_answer',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'candidate_petition_id' => 'integer',
            'metadata_id' => 'integer',
        ];
    }

    /**
     * The parent candidate petition this entry belongs to.
     */
    public function candidatePetition(): BelongsTo
    {
        return $this->belongsTo(CandidatePetition::class, 'candidate_petition_id');
    }

    /**
     * The metadata field definition this answer corresponds to.
     */
    public function metadata(): BelongsTo
    {
        return $this->belongsTo(Metadata::class, 'metadata_id');
    }

    /**
     * Legacy alias for metadata().
     */
    public function formField(): BelongsTo
    {
        return $this->metadata();
    }
}
