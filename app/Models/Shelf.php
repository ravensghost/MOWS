<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a top-level narrative Shelf grouping one or more Volumes.
 */
class Shelf extends Model
{
    protected $table = 'shelves';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'shelf_title',
        'shelf_sort_order',
        'is_confidential',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shelf_sort_order' => 'integer',
            'is_confidential' => 'boolean',
        ];
    }

    /**
     * The volumes organised under this shelf.
     */
    public function volumes(): HasMany
    {
        return $this->hasMany(Volume::class, 'shelf_id');
    }

    /**
     * Scope to shelves visible to the current user, hiding confidential shelves unless permitted.
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        if (auth()->check() && auth()->user()->can('manage_stories')) {
            return $query;
        }

        return $query->where('is_confidential', false);
    }
}
