<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores a normalised key-value configuration or clearance attribute
 * belonging to an attached BookModule pivot record.
 */
class BookModuleAttribute extends Model
{
    protected $table = 'book_module_attributes';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'book_module_id',
        'attribute_key',
        'attribute_value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'book_module_id' => 'integer',
        ];
    }

    /**
     * The attached BookModule pivot record that owns this attribute.
     */
    public function bookModule(): BelongsTo
    {
        return $this->belongsTo(BookModule::class, 'book_module_id');
    }
}
