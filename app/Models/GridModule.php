<?php

declare(strict_types=1);

namespace App\Models;

use App\Observers\GridObserver;
use App\Policies\GridPolicy;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents a structural cell (column/row span slot) within a Grid layout.
 */
#[ObservedBy(GridObserver::class)]
#[UsePolicy(GridPolicy::class)]
class GridModule extends Model
{
    protected $table = 'grid_modules';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'grid_id',
        'grid_module_title',
        'column_span',
        'row_span',
        'grid_module_sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'grid_id' => 'integer',
            'column_span' => 'integer',
            'row_span' => 'integer',
            'grid_module_sort_order' => 'integer',
        ];
    }

    /**
     * The parent grid layout this cell belongs to.
     */
    public function grid(): BelongsTo
    {
        return $this->belongsTo(Grid::class, 'grid_id');
    }
}
