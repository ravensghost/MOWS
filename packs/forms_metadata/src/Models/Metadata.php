<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Represents a dynamic custom form or application metadata field definition.
 */
class Metadata extends Model
{
    protected $table = 'metadata';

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
            'metadata_payloads' => 'array',
            'is_required' => 'boolean',
            'is_visible' => 'boolean',
            'metadata_sort_order' => 'integer',
            'meta_mode' => 'string',
        ];
    }
}
