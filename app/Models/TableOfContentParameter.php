<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Stores configurable parameter options (locations, targets, groupings)
 * used when building TableOfContent navigation entries.
 */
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

    /**
     * Automatically flush cached navigation group labels whenever parameter options change.
     */
    protected static function booted(): void
    {
        $flushCache = static function (): void {
            Cache::forget(self::CACHE_KEY);
        };

        static::saved($flushCache);
        static::deleted($flushCache);
    }
}
