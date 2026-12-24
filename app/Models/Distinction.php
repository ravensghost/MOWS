<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents an award, medal, or commendation (IC, OOC, or BOTH)
 * rendered with a 3-layer badge configuration.
 */
class Distinction extends Model
{
    use HasFactory;

    protected $table = 'distinctions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'distinction_title',
        'distinction_synopsis',
        'distinction_base_colour',
        'mid_layer_mode',
        'mid_layer_asset',
        'mid_layer_modifier',
        'mid_layer_hue',
        'top_layer_mode',
        'top_layer_asset',
        'top_layer_modifier',
        'top_layer_hue',
        'scope_target',
        'distinction_catalogue_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'distinction_catalogue_id' => 'integer',
        ];
    }

    /**
     * The chronological register entries recording issuances of this distinction.
     */
    public function chronologicalRegisters(): HasMany
    {
        return $this->hasMany(ChronologicalRegister::class, 'distinction_id');
    }

    /**
     * The catalogue grouping this distinction belongs to, if assigned.
     */
    public function catalogue(): BelongsTo
    {
        return $this->belongsTo(DistinctionCatalogue::class, 'distinction_catalogue_id');
    }
}
