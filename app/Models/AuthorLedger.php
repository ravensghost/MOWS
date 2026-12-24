<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tracks per-author word count contributions for a Folio.
 */
class AuthorLedger extends Model
{
    protected $table = 'author_ledgers';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'folio_id',
        'user_id',
        'contribution_word_count',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'folio_id' => 'integer',
            'user_id' => 'integer',
            'contribution_word_count' => 'integer',
        ];
    }

    /**
     * The folio this contribution belongs to.
     */
    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class, 'folio_id');
    }

    /**
     * The user account credited with this word count contribution.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
