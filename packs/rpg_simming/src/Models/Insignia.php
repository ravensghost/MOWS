<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents a 3-layer rank or insignia badge within an InsigniaCatalogue.
 */
class Insignia extends Model
{
    protected $table = 'insignia';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'insignia_catalogue_id',
        'insignia_title',
        'abbreviated_title',
        'mid_layer_mode',
        'mid_layer_asset',
        'mid_layer_modifier',
        'mid_layer_hue',
        'top_layer_mode',
        'top_layer_asset',
        'top_layer_modifier',
        'top_layer_hue',
        'insignia_synopsis',
        'insignia_sort_order',
        'is_visible',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'insignia_catalogue_id' => 'integer',
            'insignia_sort_order' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    /**
     * The insignia catalogue this rank badge belongs to.
     */
    public function insigniaCatalogue(): BelongsTo
    {
        return $this->belongsTo(InsigniaCatalogue::class, 'insignia_catalogue_id');
    }

    /**
     * Alias for insigniaCatalogue().
     */
    public function catalogue(): BelongsTo
    {
        return $this->insigniaCatalogue();
    }

    /**
     * Legacy alias for insigniaCatalogue().
     */
    public function rankSet(): BelongsTo
    {
        return $this->insigniaCatalogue();
    }
}
