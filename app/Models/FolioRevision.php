<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores a historical text revision snapshot for a Folio.
 */
class FolioRevision extends Model
{
    protected $table = 'folio_revisions';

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
            'folio_id' => 'integer',
            'user_id' => 'integer',
        ];
    }

    /**
     * The parent folio this revision snapshot belongs to.
     */
    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class, 'folio_id');
    }

    /**
     * The user account that saved this revision snapshot.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
