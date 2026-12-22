<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\LockPingMail;
use App\Models\Configuration;
use App\Models\User;
use App\Models\UserAttribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Coordinates shared Blank Core edit locking, configurable inactivity TTL,
 * auto-save heartbeats, multi-channel lock pings, and audited staff Force Unlock
 * across all models using the HasEditLock trait.
 */
class EditLockService
{
    public const CONFIG_TOKEN_TTL = 'edit_lock_ttl_minutes';

    public const DEFAULT_TTL_MINUTES = 10;

    public const MIN_TTL_MINUTES = 1;

    public const MAX_TTL_MINUTES = 120;

    public function __construct(
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Retrieve the configured edit-lock inactivity TTL in minutes, clamped to safe bounds.
     */
    public function getLockTtlMinutes(): int
    {
        try {
            $settings = Cache::rememberForever('configurations_global', static function (): array {
                return Configuration::whereNot('configuration_token', 'like', 'theme_%')
                    ->pluck('configuration_payload', 'configuration_token')
                    ->toArray();
            });
        } catch (Throwable) {
            $settings = [];
        }

        $raw = (int) ($settings[self::CONFIG_TOKEN_TTL] ?? self::DEFAULT_TTL_MINUTES);

        return max(self::MIN_TTL_MINUTES, min(self::MAX_TTL_MINUTES, $raw));
    }

    /**
     * Attempt to acquire (or renew) an edit lock for the given user.
     *
     * @return array{acquired: bool, lock: array<string, mixed>, holder: User|null}
     */
    public function acquire(Model $lockable, User $user): array
    {
        $ttl = $this->getLockTtlMinutes();

        if ($lockable->isEditLockedByAnother($user, $ttl)) {
            $lockable->loadMissing('lockedBy:id,name');

            return [
                'acquired' => false,
                'lock'     => $lockable->editLockPayload($ttl),
                'holder'   => $lockable->lockedBy,
            ];
        }

        $this->persistLockState($lockable, (int) $user->id, now());
        $lockable->setRelation('lockedBy', $user);

        return [
            'acquired' => true,
            'lock'     => $lockable->editLockPayload($ttl),
            'holder'   => $user,
        ];
    }

    /**
     * Refresh the edit-lock timestamp during an auto-save heartbeat.
     * Succeeds if the user already holds the lock or if the record is unlocked/expired.
     *
     * @return array{refreshed: bool, lock: array<string, mixed>, holder: User|null}
     */
    public function heartbeat(Model $lockable, User $user): array
    {
        $result = $this->acquire($lockable, $user);

        return [
            'refreshed' => $result['acquired'],
            'lock'      => $result['lock'],
            'holder'    => $result['holder'],
        ];
    }

    /**
     * Release an edit lock if it is held by the given user (or has already expired).
     */
    public function release(Model $lockable, User $user): bool
    {
        $ttl = $this->getLockTtlMinutes();

        if ($lockable->isEditLockedByAnother($user, $ttl)) {
            return false;
        }

        if ($lockable->locked_by_user_id !== null || $lockable->locked_at !== null) {
            $this->persistLockState($lockable, null, null);
            $lockable->setRelation('lockedBy', null);
        }

        return true;
    }

    /**
     * Forcefully clear an active edit lock as an authorised staff member and record an audit log entry.
     *
     * @return array{previous_holder_id: int|null, previous_holder_name: string|null, lock: array<string, mixed>}
     */
    public function forceUnlock(Model $lockable, User $staffUser, ?string $reason = null): array
    {
        $lockable->loadMissing('lockedBy:id,name');

        $previousHolderId = $lockable->locked_by_user_id !== null ? (int) $lockable->locked_by_user_id : null;
        $previousHolderName = $lockable->lockedBy?->name;

        $this->persistLockState($lockable, null, null);
        $lockable->setRelation('lockedBy', null);

        $label = $lockable->editLockDisplayLabel();
        $holderSummary = $previousHolderName
            ? "previously held by {$previousHolderName} (User #{$previousHolderId})"
            : 'with no active holder';
        $reasonSuffix = $reason !== null && trim($reason) !== ''
            ? ' Reason: ' . trim($reason)
            : '';

        $this->auditLogService->record(
            $staffUser,
            'edit_lock.force_unlocked',
            $lockable,
            "Force-unlocked {$label} ({$holderSummary}).{$reasonSuffix}"
        );

        return [
            'previous_holder_id'   => $previousHolderId,
            'previous_holder_name' => $previousHolderName,
            'lock'                 => $lockable->editLockPayload($this->getLockTtlMinutes()),
        ];
    }

    /**
     * Notify the active lock holder (or fallback owner) via on-site PM, LockPingMail, and Discord alerts.
     *
     * @return array{sent: bool, notified_user_id: int|null}
     */
    public function pingHolder(Model $lockable, User $requester, ?User $fallbackHolder = null): array
    {
        $lockable->loadMissing('lockedBy');
        $lockHolder = $lockable->lockedBy ?? $fallbackHolder;

        if (! $lockHolder) {
            return [
                'sent'             => false,
                'notified_user_id' => null,
            ];
        }

        $requesterName = (string) ($requester->name ?: lexicon('label_common_AnotherWriter', 'Another writer'));
        $label = $lockable->editLockDisplayLabel();
        $resourceType = $lockable->editLockResourceType();

        // [FUTURE: Track 2 | correspondence_studio] Route PM alerts via PackBridgeService when extracted.
        MultiChannelNotificationService::sendPm(
            $requester,
            [$lockHolder],
            "{$requesterName} sent an edit-lock ping requesting access to {$label}.",
            "Edit Lock Ping: {$label}"
        );

        if (! empty($lockHolder->email) && MultiChannelNotificationService::isChannelEnabled('email')) {
            try {
                Mail::to($lockHolder->email)->send(new LockPingMail($lockable, $requester));
            } catch (Throwable) {
                // Fail gracefully if SMTP is unreachable on shared hosting
            }
        }

        $discordId = UserAttribute::where('user_id', $lockHolder->id)
            ->where('attribute_key', 'discord_id')
            ->value('attribute_value');
        $mention = ! empty($discordId) ? "<@{$discordId}>" : $lockHolder->name;

        MultiChannelNotificationService::sendDiscord(
            'alerts',
            "🔔 **Edit Lock Ping ({$resourceType}):** {$mention}, **{$requesterName}** is requesting editing access to **{$label}**."
        );

        return [
            'sent'             => true,
            'notified_user_id' => (int) $lockHolder->id,
        ];
    }

    /**
     * Persist lock columns without mutating the model's `updated_at` timestamp,
     * preserving optimistic concurrency checks for actual content edits.
     */
    protected function persistLockState(Model $lockable, ?int $userId, mixed $lockedAt): void
    {
        $originalTimestamps = $lockable->timestamps;
        $lockable->timestamps = false;

        try {
            $lockable->forceFill([
                'locked_by_user_id' => $userId,
                'locked_at'         => $lockedAt,
            ])->saveQuietly();
        } finally {
            $lockable->timestamps = $originalTimestamps;
        }
    }
}