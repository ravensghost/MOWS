<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Tracks a user or persona's participation and read state in a CorrespondenceThread.
 */
class CorrespondenceParticipant extends Model
{
    use SoftDeletes;

    protected $table = 'correspondence_participants';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'correspondence_thread_id',
        'user_id',
        'persona_id',
        'last_read_at',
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
            'last_read_at' => 'datetime',
        ];
    }

    /**
     * The correspondence thread this participant belongs to.
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(CorrespondenceThread::class, 'correspondence_thread_id');
    }

    /**
     * The user account participating in the thread.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The persona participating in the thread, if IC correspondence.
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
