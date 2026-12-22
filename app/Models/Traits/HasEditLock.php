<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\User;
use App\Services\EditLockService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Shared Blank Core edit-lock behaviour for lockable Eloquent models
 * (such as Folio and EncyclopediaCodex) using `locked_by_user_id` and `locked_at`.
 */
trait HasEditLock
{
    /**
     * Retrieve the user currently holding the edit lock on this record.
     */
    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by_user_id');
    }

    /**
     * Determine whether this record currently has an active (non-expired) edit lock.
     */
    public function isEditLocked(?int $ttlMinutes = null): bool
    {
        if (empty($this->locked_by_user_id) || empty($this->locked_at)) {
            return false;
        }

        $ttl = $ttlMinutes ?? app(EditLockService::class)->getLockTtlMinutes();
        $lockedAt = $this->locked_at instanceof Carbon
            ? $this->locked_at
            : Carbon::parse((string) $this->locked_at);

        return $lockedAt->copy()->addMinutes($ttl)->isFuture();
    }

    /**
     * Determine whether the given user currently holds an active edit lock on this record.
     */
    public function isEditLockedBy(User|int|null $user, ?int $ttlMinutes = null): bool
    {
        if ($user === null || ! $this->isEditLocked($ttlMinutes)) {
            return false;
        }

        $userId = $user instanceof User ? (int) $user->id : (int) $user;

        return (int) $this->locked_by_user_id === $userId;
    }

    /**
     * Determine whether another user (not the given user) currently holds an active edit lock.
     */
    public function isEditLockedByAnother(User|int|null $user, ?int $ttlMinutes = null): bool
    {
        if (! $this->isEditLocked($ttlMinutes)) {
            return false;
        }

        if ($user === null) {
            return true;
        }

        $userId = $user instanceof User ? (int) $user->id : (int) $user;

        return (int) $this->locked_by_user_id !== $userId;
    }

    /**
     * Calculate the expiry timestamp of the current edit lock, or null if unlocked.
     */
    public function editLockExpiresAt(?int $ttlMinutes = null): ?Carbon
    {
        if (empty($this->locked_by_user_id) || empty($this->locked_at)) {
            return null;
        }

        $ttl = $ttlMinutes ?? app(EditLockService::class)->getLockTtlMinutes();
        $lockedAt = $this->locked_at instanceof Carbon
            ? $this->locked_at
            : Carbon::parse((string) $this->locked_at);

        return $lockedAt->copy()->addMinutes($ttl);
    }

    /**
     * Build a canonical, Safari-safe ISO-8601 edit-lock status payload for AJAX responses.
     *
     * @return array{
     *     is_locked: bool,
     *     locked_by_user_id: int|null,
     *     locked_by_name: string|null,
     *     locked_at: string|null,
     *     expires_at: string|null,
     *     ttl_minutes: int
     * }
     */
    public function editLockPayload(?int $ttlMinutes = null): array
    {
        $ttl = $ttlMinutes ?? app(EditLockService::class)->getLockTtlMinutes();
        $isLocked = $this->isEditLocked($ttl);

        if (! $isLocked) {
            return [
                'is_locked'         => false,
                'locked_by_user_id' => null,
                'locked_by_name'    => null,
                'locked_at'         => null,
                'expires_at'        => null,
                'ttl_minutes'       => $ttl,
            ];
        }

        $this->loadMissing('lockedBy:id,name');

        $lockedAt = $this->locked_at instanceof Carbon
            ? $this->locked_at
            : Carbon::parse((string) $this->locked_at);

        return [
            'is_locked'         => true,
            'locked_by_user_id' => (int) $this->locked_by_user_id,
            'locked_by_name'    => (string) ($this->lockedBy?->name ?? lexicon('label_common_AnotherWriter', 'Another writer')),
            'locked_at'         => $lockedAt->toIso8601String(),
            'expires_at'        => $lockedAt->copy()->addMinutes($ttl)->toIso8601String(),
            'ttl_minutes'       => $ttl,
        ];
    }

    /**
     * Human-readable label identifying this record in lock notifications and audit logs.
     */
    public function editLockDisplayLabel(): string
    {
        return class_basename($this) . ' #' . $this->getKey();
    }

    /**
     * Human-readable resource type name used in LockPingMail and Discord alerts.
     */
    public function editLockResourceType(): string
    {
        return class_basename($this);
    }
}