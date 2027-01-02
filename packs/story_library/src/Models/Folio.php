<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\HasChronologicalTime;
use App\Models\Traits\HasEditLock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a narrative Folio (story post/chapter) within a Volume,
 * supporting co-authoring, revision history, turn tracking, and shared edit locks.
 */
class Folio extends Model
{
    use HasChronologicalTime;
    use HasEditLock;

    protected $table = 'folios';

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
            'volume_id' => 'integer',
            'user_id' => 'integer',
            'active_persona_id' => 'integer',
            'turn_user_id' => 'integer',
            'content_tier_l' => 'integer',
            'content_tier_s' => 'integer',
            'content_tier_v' => 'integer',
            'locked_by_user_id' => 'integer',
            'locked_at' => 'datetime',
        ];
    }

    /**
     * The parent volume (mission/story arc) this folio belongs to.
     */
    public function volume(): BelongsTo
    {
        return $this->belongsTo(Volume::class, 'volume_id');
    }

    /**
     * The primary user account that authored this folio.
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The primary persona speaking or featured in this folio.
     */
    public function activePersona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'active_persona_id');
    }

    /**
     * The user currently holding the active writing turn on a collaborative draft.
     */
    public function turnUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'turn_user_id');
    }

    /**
     * All personae tagged or participating in this folio.
     */
    public function personae(): BelongsToMany
    {
        return $this->belongsToMany(Persona::class, 'folio_personae', 'folio_id', 'persona_id');
    }

    /**
     * Historical revision snapshots saved for this folio, newest first.
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(FolioRevision::class, 'folio_id')->orderBy('created_at', 'desc');
    }

    /**
     * Per-author word count contribution ledger entries for this folio.
     */
    public function authorLedgers(): HasMany
    {
        return $this->hasMany(AuthorLedger::class, 'folio_id');
    }

    /**
     * Users who have contributed word counts to this folio.
     */
    public function contributingUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'author_ledgers', 'folio_id', 'user_id')
            ->withPivot('contribution_word_count');
    }

    /**
     * Return a human-readable label for edit-lock notifications and banners.
     */
    public function editLockDisplayLabel(): string
    {
        $location = trim((string) ($this->scene_location ?? ''));

        return $location !== ''
            ? "Folio #{$this->id} ({$location})"
            : "Folio #{$this->id}";
    }

    /**
     * Return the canonical resource type name for edit-lock telemetry.
     */
    public function editLockResourceType(): string
    {
        return 'Folio';
    }

    /**
     * Determine whether the given user (or guest) is authorised to view this folio.
     */
    public function isAccessibleBy(?User $user): bool
    {
        if ($this->folio_status === 'published') {
            if ($this->volume && ($this->volume->is_confidential || $this->volume->shelf?->is_confidential)) {
                return $user !== null && ($user->can('manage_publications') || $user->can('manage_stories'));
            }

            return true;
        }

        if (! $user) {
            return false;
        }

        if ($user->can('edit_folio') || $user->can('edit_chapter') || $user->can('manage_publications') || $user->can('manage_stories')) {
            return true;
        }

        if ((int) $this->user_id === (int) $user->id || (int) $this->turn_user_id === (int) $user->id) {
            return true;
        }

        $coAuthorUserIds = $this->personae()
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->map(static fn ($id): int => (int) $id)
            ->toArray();

        return in_array((int) $user->id, $coAuthorUserIds, true);
    }
}
