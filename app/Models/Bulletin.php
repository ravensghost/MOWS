<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents a published news bulletin or station announcement.
 */
class Bulletin extends Model
{
    protected $table = 'bulletins';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'bulletin_title',
        'bulletin_text',
        'user_id',
        'published_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /**
     * The user account that authored this bulletin announcement.
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
