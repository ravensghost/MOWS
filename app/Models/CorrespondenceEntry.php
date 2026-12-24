<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents an individual message entry within a CorrespondenceThread.
 */
class CorrespondenceEntry extends Model
{
    protected $table = 'correspondence_entries';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'correspondence_thread_id',
        'user_id',
        'persona_id',
        'correspondence_text',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'correspondence_thread_id' => 'integer',
            'user_id' => 'integer',
            'persona_id' => 'integer',
        ];
    }

    /**
     * The correspondence thread this entry belongs to.
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(CorrespondenceThread::class, 'correspondence_thread_id');
    }

    /**
     * The user account that authored this entry.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The persona speaking in this entry, if IC correspondence.
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    /**
     * Legacy alias for persona().
     */
    public function character(): BelongsTo
    {
        return $this->persona();
    }
}
