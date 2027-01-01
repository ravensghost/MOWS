<?php

declare(strict_types=1);

namespace App\Models;

use App\Observers\TableOfContentObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Stores configurable parameter options (locations, targets, groupings)
 * used when building TableOfContent navigation entries.
 */
#[ObservedBy(TableOfContentObserver::class)]
class TableOfContentParameter extends Model
{
    public const CACHE_KEY = 'toc_group_parameter_titles';

    protected $table = 'table_of_content_parameters';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'parameter_mode',
        'parameter_value',
        'parameter_title',
        'parameter_sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parameter_sort_order' => 'integer',
        ];
    }
}
