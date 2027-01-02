<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\HasChronologicalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a narrative Volume (mission or story arc) grouped under a Shelf
 * and containing ordered Folios.
 */
class Volume extends Model
{
    use HasChronologicalTime;

    protected $table = 'volumes';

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
            'shelf_id' => 'integer',
            'publication_state_id' => 'integer',
            'volume_sort_order' => 'integer',
            'is_confidential' => 'boolean',
        ];
    }

    /**
     * The parent shelf this volume belongs to.
     */
    public function shelf(): BelongsTo
    {
        return $this->belongsTo(Shelf::class, 'shelf_id');
    }

    /**
     * The folios published or drafted within this volume.
     */
    public function folios(): HasMany
    {
        return $this->hasMany(Folio::class, 'volume_id');
    }

    /**
     * The current lifecycle publication state of this volume.
     */
    public function publicationState(): BelongsTo
    {
        return $this->belongsTo(PublicationState::class, 'publication_state_id');
    }

    /**
     * Scope to volumes visible to the current user, excluding confidential volumes and shelves unless permitted.
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        if (auth()->check() && auth()->user()->can('manage_stories')) {
            return $query;
        }

        return $query->where('is_confidential', false)
            ->where(static function (Builder $q): void {
                $q->whereNull('shelf_id')
                    ->orWhereHas('shelf', static fn (Builder $sq): Builder => $sq->where('is_confidential', false));
            });
    }
}
