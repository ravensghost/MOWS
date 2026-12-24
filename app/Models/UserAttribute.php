<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores a normalised key-value attribute belonging to a User account.
 */
class UserAttribute extends Model
{
    protected $table = 'user_attributes';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'attribute_key',
        'attribute_value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
        ];
    }

    /**
     * The user account that owns this normalised attribute.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
