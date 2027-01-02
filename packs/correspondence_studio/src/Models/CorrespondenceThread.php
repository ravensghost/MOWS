<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a private IC or OOC correspondence conversation thread.
 */
class CorrespondenceThread extends Model
{
    protected $table = 'correspondence_threads';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'thread_mode',
        'thread_title',
    ];

    /**
     * The participants enrolled in this correspondence thread.
     */
    public function participants(): HasMany
    {
        return $this->hasMany(CorrespondenceParticipant::class, 'correspondence_thread_id');
    }

    /**
     * The message entries posted within this correspondence thread.
     */
    public function entries(): HasMany
    {
        return $this->hasMany(CorrespondenceEntry::class, 'correspondence_thread_id');
    }

    /**
     * Legacy alias for entries().
     */
    public function messages(): HasMany
    {
        return $this->entries();
    }

    /**
     * Create an automated OOC system message thread for one or more recipients.
     *
     * @param  iterable<int, User|int|string>  $recipients
     */
    public static function createSystemMessage(
        ?User $sender,
        iterable $recipients,
        string $body,
        string $subject = 'System Notification'
    ): ?self {
        $recipientIds = collect($recipients)
            ->map(static fn ($r): int => $r instanceof User ? (int) $r->id : (int) $r)
            ->filter()
            ->unique()
            ->values();

        if ($recipientIds->isEmpty()) {
            return null;
        }

        $senderId = $sender?->id ?? $recipientIds->first();

        $thread = self::create([
            'thread_mode' => 'OOC',
            'thread_title' => $subject,
        ]);

        CorrespondenceParticipant::create([
            'correspondence_thread_id' => $thread->id,
            'user_id' => $senderId,
            'persona_id' => null,
            'last_read_at' => now(),
        ]);

        foreach ($recipientIds as $recipientId) {
            if ((int) $recipientId === (int) $senderId) {
                continue;
            }

            CorrespondenceParticipant::create([
                'correspondence_thread_id' => $thread->id,
                'user_id' => $recipientId,
                'persona_id' => null,
                'last_read_at' => null,
            ]);
        }

        CorrespondenceEntry::create([
            'correspondence_thread_id' => $thread->id,
            'user_id' => $senderId,
            'persona_id' => null,
            'correspondence_text' => $body,
        ]);

        return $thread;
    }
}
