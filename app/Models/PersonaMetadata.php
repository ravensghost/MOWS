<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores a custom key-value metadata attribute belonging to a Persona.
 */
class PersonaMetadata extends Model
{
    protected $table = 'persona_metadata';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'persona_id',
        'attribute_key',
        'attribute_value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'persona_id' => 'integer',
        ];
    }

    /**
     * The persona instance that owns this metadata attribute.
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }
}
