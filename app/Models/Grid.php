<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a reusable CSS Grid layout template assigned to one or more Books.
 */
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
