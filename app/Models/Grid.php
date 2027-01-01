<?php

declare(strict_types=1);

namespace App\Models;

use App\Observers\GridObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a reusable 12-column CSS Grid layout template assigned to one or more Books.
 */
#[ObservedBy(GridObserver::class)]
class Grid extends Model
{
    protected $table = 'grids';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'grid_title',
        'grid_synopsis',
    ];

    /**
     * Opt-in local scope ordering grids alphabetically by title.
     *
     * @param  Builder<Grid>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('grid_title');
    }

    /**
     * Retrieve the grid modules ordered by their sort order.
     */
    public function gridModules(): HasMany
    {
        return $this->hasMany(GridModule::class, 'grid_id')->orderBy('grid_module_sort_order');
    }

    /**
     * Retrieve the books associated with the grid.
     */
    public function books(): HasMany
    {
        return $this->hasMany(Book::class, 'grid_id');
    }
}
