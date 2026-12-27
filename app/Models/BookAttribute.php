<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores a normalised key-value layout or access-clearance attribute belonging to a Book.
 */
class BookAttribute extends Model
{
    protected $table = 'book_attributes';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'book_id',
        'attribute_key',
        'attribute_value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'book_id' => 'integer',
        ];
    }

    /**
     * The parent Book that owns this attribute.
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class, 'book_id');
    }
}
