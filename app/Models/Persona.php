<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Represents a 3-tier character persona (PC, SC, or NPC) with duty assignment,
 * insignia rank, lineage catalogue, service registers, and dynamic metadata attributes.
 */
class Persona extends Model
{
    protected $table = 'personae';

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
            'user_id' => 'integer',
            'assignment_id' => 'integer',
            'insignia_id' => 'integer',
            'lineage_catalogue_id' => 'integer',
        ];
    }

    /**
     * Bridge primary_portrait_uri <-> primary_portrait_url seamlessly.
     */
    protected function primaryPortraitUri(): Attribute
    {
        return Attribute::make(
            get: static fn ($value, array $attributes) => $value ?? ($attributes['primary_portrait_url'] ?? null),
            set: static fn ($value): array => ['primary_portrait_url' => $value],
        );
    }

    /**
     * The owning user account (null for unadopted NPCs).
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The duty assignment (billet) currently held by this persona.
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class, 'assignment_id');
    }

    /**
     * The rank insignia currently held by this persona.
     */
    public function insignia(): BelongsTo
    {
        return $this->belongsTo(Insignia::class, 'insignia_id');
    }

    /**
     * The species or lineage catalogue entry assigned to this persona.
     */
    public function lineageCatalogue(): BelongsTo
    {
        return $this->belongsTo(LineageCatalogue::class, 'lineage_catalogue_id');
    }

    /**
     * The chronological service register entries recorded for this persona.
     */
    public function chronologicalRegisters(): HasMany
    {
        return $this->hasMany(ChronologicalRegister::class, 'persona_id');
    }

    /**
     * Legacy alias for chronologicalRegisters().
     */
    public function serviceRecords(): HasMany
    {
        return $this->chronologicalRegisters();
    }

    /**
     * The folios where this persona is the active speaking character.
     */
    public function folios(): HasMany
    {
        return $this->hasMany(Folio::class, 'active_persona_id');
    }

    /**
     * All folios in which this persona is tagged or featured.
     */
    public function featuredFolios(): BelongsToMany
    {
        return $this->belongsToMany(Folio::class, 'folio_personae', 'persona_id', 'folio_id');
    }

    /**
     * The custom key-value metadata attributes attached to this persona.
     */
    public function attributes(): HasMany
    {
        return $this->hasMany(PersonaMetadata::class, 'persona_id');
    }

    /**
     * The candidate petition that originated this persona, if applicable.
     */
    public function candidatePetition(): HasOne
    {
        return $this->hasOne(CandidatePetition::class, 'persona_id');
    }

    /**
     * Legacy alias for candidatePetition().
     */
    public function application(): HasOne
    {
        return $this->candidatePetition();
    }
}
