<?php

declare(strict_types=1);

namespace App\Models;

use App\Observers\UserObserver;
use App\Services\PackBridgeService;
use Carbon\Carbon;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Throwable;

#[ObservedBy(UserObserver::class)]
#[Fillable([
    'name',
    'email',
    'password',
    'role',
    'preferences',
    'force_password_change',
    'muted_until',
    'is_on_loa',
    'loa_return_date',
    'last_login_at',
    'selected_skin',
    'lexicon_version',
    'app_status',
    'content_shield_bypass',
    'twitter_handle',
    'facebook_handle',
    'discord_id',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Eager-load Spatie roles by default to prevent N+1 queries.
     *
     * @var array<int, string>
     */
    protected $with = ['roles'];

    /**
     * Canonical preference keys stored in the native JSON `users.preferences` column.
     *
     * @var list<string>
     */
    public const NORMALISED_ATTRIBUTES = [
        'twitter_handle',
        'facebook_handle',
        'discord_id',
        'selected_skin',
        'lexicon_version',
        'is_on_loa',
        'loa_return_date',
        'last_login_at',
        'app_status',
        'content_shield_bypass',
    ];

    /**
     * Backwards-compatible alias for NORMALISED_ATTRIBUTES.
     *
     * @var list<string>
     */
    public const NORMALIZED_ATTRIBUTES = self::NORMALISED_ATTRIBUTES;

    /**
     * Internal security, MFA, and moderation keys blocked from UI/AJAX writers and GDPR exports.
     *
     * @var list<string>
     */
    public const PROTECTED_ATTRIBUTE_KEYS = [
        'emergency_webmaster_bypass',
        'force_password_change',
        'muted_until',
        'mute_reason',
        'totp_secret_encrypted',
        'totp_pending_secret_encrypted',
        'totp_enabled',
        'totp_confirmed_at',
        'last_totp_timestep',
        'totp_backup_codes_json',
    ];

    /**
     * Pending Spatie role queued via legacy `$user->role` assignment or fill().
     */
    protected ?string $pendingSpatieRole = null;

    /**
     * Consume and clear any queued Spatie role name (invoked by UserObserver::saved()).
     */
    public function consumePendingSpatieRole(): ?string
    {
        $role = $this->pendingSpatieRole;
        $this->pendingSpatieRole = null;

        return $role;
    }

    /**
     * Determine whether a preference key is protected from UI/AJAX writes and GDPR exports.
     *
     * Enforces:
     * 1. Blank Core security, MFA, and moderation keys (`PROTECTED_ATTRIBUTE_KEYS`)
     * 2. Reserved `sys_` and `secret_` prefixes
     * 3. Active Feature Pack `protected_user_attributes` manifests and
     *    `ProtectedUserAttributeProvider` registrations via `PackBridgeService`
     */
    public static function isProtectedAttributeKey(string $key): bool
    {
        $normalised = strtolower(trim($key));

        if ($normalised === '') {
            return false;
        }

        if (
            in_array($normalised, self::PROTECTED_ATTRIBUTE_KEYS, true)
            || str_starts_with($normalised, 'sys_')
            || str_starts_with($normalised, 'secret_')
        ) {
            return true;
        }

        if (function_exists('app')) {
            try {
                $packBridge = app(PackBridgeService::class);

                if (in_array($normalised, $packBridge->protectedUserAttributes(), true)) {
                    return true;
                }

                foreach ($packBridge->getProviders('ProtectedUserAttributeProvider') as $provider) {
                    if (! method_exists($provider, 'protectedUserAttributes')) {
                        continue;
                    }

                    $providerKeys = $provider->protectedUserAttributes();
                    if (! is_array($providerKeys)) {
                        continue;
                    }

                    foreach ($providerKeys as $providerKey) {
                        if (strtolower(trim((string) $providerKey)) === $normalised) {
                            return true;
                        }
                    }
                }
            } catch (Throwable) {
                // Gracefully ignore container lookup failures in isolated unit tests
            }
        }

        return false;
    }

    // -------------------------------------------------------------------------
    // Native JSON Preference Helpers (Backwards-Compatible with getAttr/setAttr)
    // -------------------------------------------------------------------------

    /**
     * Read a preference value from `users.preferences` JSON with an optional default.
     */
    public function getAttr(string $key, mixed $default = null): mixed
    {
        $prefs = $this->preferences ? $this->preferences->getArrayCopy() : [];

        return array_key_exists($key, $prefs) ? $prefs[$key] : $default;
    }

    /**
     * Return all stored preference key-value pairs as a plain PHP array.
     *
     * @return array<string, mixed>
     */
    public function getAttrsArray(): array
    {
        return $this->preferences ? $this->preferences->getArrayCopy() : [];
    }

    /**
     * Write a non-protected preference into `users.preferences` JSON and persist if saved.
     */
    public function setAttr(string $key, mixed $value): void
    {
        if (self::isProtectedAttributeKey($key)) {
            return;
        }

        $this->stagePreference($key, $value);

        if ($this->exists) {
            $this->save();
        }
    }

    /**
     * Write an internal protected security/MFA/moderation key into `users.preferences`
     * and persist immediately when the model exists in the database.
     */
    public function writeProtectedAttribute(string $key, ?string $value): void
    {
        $this->stagePreference($key, $value);

        if ($this->exists) {
            $this->save();
        }
    }

    /**
     * Stage a key-value update on the in-memory `preferences` ArrayObject.
     */
    protected function stagePreference(string $key, mixed $value): void
    {
        $prefs = $this->preferences ? $this->preferences->getArrayCopy() : [];

        if ($value === null || $value === '') {
            unset($prefs[$key]);
        } else {
            $prefs[$key] = is_bool($value) ? ($value ? '1' : '0') : $value;
        }

        $this->preferences = $prefs;
    }

    // -------------------------------------------------------------------------
    // Forced Password Change & Local Password Helpers
    // -------------------------------------------------------------------------

    /**
     * Determine whether the member must change a staff-issued temporary password.
     */
    public function requiresPasswordChange(): bool
    {
        if ($this->force_password_change) {
            return true;
        }

        return filter_var($this->getAttr('force_password_change', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Flag this account as requiring a password update on next login.
     */
    public function markForcePasswordChange(): void
    {
        $this->force_password_change = true;
        $this->writeProtectedAttribute('force_password_change', '1');
    }

    /**
     * Clear the forced password change requirement once the member updates their password.
     */
    public function clearForcePasswordChange(): void
    {
        $this->force_password_change = false;
        $this->writeProtectedAttribute('force_password_change', '0');
    }

    /**
     * Determine whether this account has a non-empty local password hash stored.
     */
    public function hasLocalPassword(): bool
    {
        return trim((string) ($this->password ?? '')) !== '';
    }

    // -------------------------------------------------------------------------
    // TOTP Multi-Factor Authentication & Passkey Helpers (Protected Preferences)
    // -------------------------------------------------------------------------

    /**
     * Determine whether confirmed TOTP MFA is active on this account.
     */
    public function hasTotpEnabled(): bool
    {
        return filter_var($this->getAttr('totp_enabled', false), FILTER_VALIDATE_BOOLEAN)
            && trim((string) ($this->getAttr('totp_secret_encrypted') ?? '')) !== '';
    }

    /**
     * Determine whether this account has at least one registered WebAuthn passkey.
     */
    public function hasPasskeys(): bool
    {
        if ($this->relationLoaded('passkeys')) {
            return $this->passkeys->isNotEmpty();
        }

        return $this->passkeys()->exists();
    }

    /**
     * Determine whether either TOTP MFA or a WebAuthn passkey is enrolled on this account.
     */
    public function hasAnyMfaConfigured(): bool
    {
        return $this->hasTotpEnabled() || $this->hasPasskeys();
    }

    /**
     * Return the encrypted active TOTP secret payload, or null if not set.
     */
    public function totpSecretEncrypted(): ?string
    {
        $raw = trim((string) ($this->getAttr('totp_secret_encrypted') ?? ''));

        return $raw !== '' ? $raw : null;
    }

    /**
     * Return the encrypted in-progress TOTP enrolment secret payload, or null if none.
     */
    public function pendingTotpSecretEncrypted(): ?string
    {
        $raw = trim((string) ($this->getAttr('totp_pending_secret_encrypted') ?? ''));

        return $raw !== '' ? $raw : null;
    }

    /**
     * Store a pending encrypted TOTP secret prior to initial code verification.
     */
    public function setPendingTotpSecret(string $encryptedSecret): void
    {
        $this->writeProtectedAttribute('totp_pending_secret_encrypted', trim($encryptedSecret));
    }

    /**
     * Clear any unconfirmed pending TOTP enrolment secret.
     */
    public function clearPendingTotpSecret(): void
    {
        $this->writeProtectedAttribute('totp_pending_secret_encrypted', '');
    }

    /**
     * Activate TOTP MFA with an encrypted secret, hashed backup codes, and optional initial timestep.
     *
     * @param  list<string>  $hashedBackupCodes
     */
    public function enableTotpMfa(
        string $encryptedSecret,
        array $hashedBackupCodes,
        ?int $initialTimestep = null
    ): void {
        $this->stagePreference('totp_secret_encrypted', trim($encryptedSecret));
        $this->stagePreference('totp_enabled', '1');
        $this->stagePreference('totp_confirmed_at', now()->toIso8601String());
        $this->stagePreference('totp_backup_codes_json', (string) json_encode(array_values($hashedBackupCodes)));
        $this->stagePreference('totp_pending_secret_encrypted', '');

        if ($initialTimestep !== null) {
            $this->stagePreference('last_totp_timestep', (string) $initialTimestep);
        }

        if ($this->exists) {
            $this->save();
        }
    }

    /**
     * Disable TOTP MFA and wipe all stored TOTP secrets, timesteps, and backup code hashes.
     */
    public function disableTotpMfa(): void
    {
        $this->stagePreference('totp_secret_encrypted', '');
        $this->stagePreference('totp_pending_secret_encrypted', '');
        $this->stagePreference('totp_enabled', '0');
        $this->stagePreference('totp_confirmed_at', '');
        $this->stagePreference('last_totp_timestep', '');
        $this->stagePreference('totp_backup_codes_json', '');

        if ($this->exists) {
            $this->save();
        }
    }

    /**
     * Return the last accepted 30-second TOTP timestep for replay protection, or null.
     */
    public function lastTotpTimestep(): ?int
    {
        $raw = trim((string) ($this->getAttr('last_totp_timestep') ?? ''));

        return ($raw !== '' && ctype_digit($raw)) ? (int) $raw : null;
    }

    /**
     * Persist the most recently accepted 30-second TOTP timestep to block code reuse.
     */
    public function recordTotpTimestep(int $timestep): void
    {
        $this->writeProtectedAttribute('last_totp_timestep', (string) $timestep);
    }

    /**
     * Return all remaining hashed single-use TOTP backup codes.
     *
     * @return list<string>
     */
    public function totpBackupCodeHashes(): array
    {
        $raw = trim((string) ($this->getAttr('totp_backup_codes_json') ?? ''));

        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn (mixed $item): string => trim((string) $item), $decoded),
            static fn (string $hash): bool => $hash !== ''
        ));
    }

    /**
     * Return the count of remaining unused TOTP backup codes.
     */
    public function remainingTotpBackupCodesCount(): int
    {
        return count($this->totpBackupCodeHashes());
    }

    /**
     * Overwrite the stored single-use TOTP backup code hashes.
     *
     * @param  list<string>  $hashedBackupCodes
     */
    public function updateTotpBackupCodes(array $hashedBackupCodes): void
    {
        $this->writeProtectedAttribute(
            'totp_backup_codes_json',
            (string) json_encode(array_values($hashedBackupCodes))
        );
    }

    /**
     * Return the Carbon timestamp when TOTP MFA was confirmed, or null.
     */
    public function totpConfirmedAt(): ?Carbon
    {
        $raw = trim((string) ($this->getAttr('totp_confirmed_at') ?? ''));

        if ($raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw);
        } catch (Throwable) {
            return null;
        }
    }

    // -------------------------------------------------------------------------
    // Temporary Mute (Read-Only Suspension) Helpers
    // -------------------------------------------------------------------------

    /**
     * Return the Carbon expiry timestamp of an active Temporary Mute, or null.
     */
    public function mutedUntil(): ?Carbon
    {
        if ($this->muted_until instanceof Carbon) {
            return $this->muted_until;
        }

        $raw = trim((string) ($this->getAttr('muted_until') ?? ''));

        if ($raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Determine whether this account is currently under an active timed Temporary Mute.
     */
    public function isMuted(): bool
    {
        $until = $this->mutedUntil();

        return $until !== null && $until->isFuture();
    }

    /**
     * Return the optional staff-recorded reason for an active Temporary Mute.
     */
    public function muteReason(): ?string
    {
        $reason = trim((string) ($this->getAttr('mute_reason') ?? ''));

        return $reason !== '' ? $reason : null;
    }

    /**
     * Place this account under a timed Temporary Mute (Read-Only Suspension).
     */
    public function applyTemporaryMute(int $hours, ?string $reason = null): Carbon
    {
        $clampedHours = max(1, min(720, $hours));
        $expiresAt = now()->addHours($clampedHours);

        $this->muted_until = $expiresAt;
        $this->stagePreference('muted_until', $expiresAt->toIso8601String());
        $this->stagePreference('mute_reason', $reason !== null ? trim($reason) : '');

        if ($this->exists) {
            $this->save();
        }

        return $expiresAt;
    }

    /**
     * Lift an active Temporary Mute immediately.
     */
    public function clearTemporaryMute(): void
    {
        $this->muted_until = null;
        $this->stagePreference('muted_until', '');
        $this->stagePreference('mute_reason', '');

        if ($this->exists) {
            $this->save();
        }
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'preferences' => AsArrayObject::class,
            'force_password_change' => 'boolean',
            'muted_until' => 'datetime',
        ];
    }

    // -------------------------------------------------------------------------
    // Relationships
    // -------------------------------------------------------------------------

    public function passkeys(): HasMany
    {
        return $this->hasMany(UserPasskey::class, 'user_id');
    }

    public function personae(): HasMany
    {
        return $this->hasMany(Persona::class, 'user_id');
    }

    public function characters(): HasMany
    {
        return $this->personae();
    }

    public function folios(): HasMany
    {
        return $this->hasMany(Folio::class, 'user_id');
    }

    public function posts(): HasMany
    {
        return $this->folios();
    }

    public function chronologicalRegisters(): HasMany
    {
        return $this->hasMany(ChronologicalRegister::class, 'user_id');
    }

    public function oocAwards(): HasMany
    {
        return $this->chronologicalRegisters();
    }

    public function councilEvaluations(): HasMany
    {
        return $this->hasMany(CouncilEvaluation::class, 'subject_user_id');
    }

    public function applicationVotes(): HasMany
    {
        return $this->councilEvaluations();
    }

    // -------------------------------------------------------------------------
    // Transparent Eloquent Accessors & Mutators for JSON Preferences
    // -------------------------------------------------------------------------

    protected function twitterHandle(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getAttr('twitter_handle'),
            set: function ($value): array {
                $this->stagePreference('twitter_handle', $value);

                return [];
            }
        );
    }

    protected function facebookHandle(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getAttr('facebook_handle'),
            set: function ($value): array {
                $this->stagePreference('facebook_handle', $value);

                return [];
            }
        );
    }

    protected function discordId(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getAttr('discord_id'),
            set: function ($value): array {
                $this->stagePreference('discord_id', $value);

                return [];
            }
        );
    }

    protected function selectedSkin(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getAttr('selected_skin'),
            set: function ($value): array {
                $this->stagePreference('selected_skin', $value);

                return [];
            }
        );
    }

    protected function lexiconVersion(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getAttr('lexicon_version'),
            set: function ($value): array {
                $this->stagePreference('lexicon_version', $value);

                return [];
            }
        );
    }

    protected function isOnLoa(): Attribute
    {
        return Attribute::make(
            get: fn () => filter_var($this->getAttr('is_on_loa', false), FILTER_VALIDATE_BOOLEAN),
            set: function ($value): array {
                $this->stagePreference('is_on_loa', $value ? '1' : '0');

                return [];
            }
        );
    }

    protected function loaReturnDate(): Attribute
    {
        return Attribute::make(
            get: function () {
                $val = $this->getAttr('loa_return_date');

                return $val ? Carbon::parse($val) : null;
            },
            set: function ($value): array {
                $this->stagePreference(
                    'loa_return_date',
                    $value instanceof Carbon
                        ? $value->toDateString()
                        : ($value ? Carbon::parse($value)->toDateString() : null)
                );

                return [];
            }
        );
    }

    protected function appStatus(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getAttr('app_status', 'pending'),
            set: function ($value): array {
                $this->stagePreference('app_status', $value ?? 'pending');

                return [];
            }
        );
    }

    protected function contentShieldBypass(): Attribute
    {
        return Attribute::make(
            get: fn () => filter_var($this->getAttr('content_shield_bypass', false), FILTER_VALIDATE_BOOLEAN),
            set: function ($value): array {
                $this->stagePreference('content_shield_bypass', $value ? '1' : '0');

                return [];
            }
        );
    }

    protected function lastLoginAt(): Attribute
    {
        return Attribute::make(
            get: function () {
                $val = $this->getAttr('last_login_at');

                return $val ? Carbon::parse($val) : null;
            },
            set: function ($value): array {
                $this->stagePreference(
                    'last_login_at',
                    $value instanceof Carbon
                        ? $value->toDateTimeString()
                        : ($value ? Carbon::parse($value)->toDateTimeString() : null)
                );

                return [];
            }
        );
    }

    /**
     * Virtual `role` accessor/mutator backed by Spatie Roles.
     */
    protected function role(): Attribute
    {
        return Attribute::make(
            get: function () {
                if ($this->pendingSpatieRole !== null) {
                    return $this->pendingSpatieRole;
                }

                return $this->roles->first()?->name ?? 'user';
            },
            set: function ($value): array {
                $this->pendingSpatieRole = $value;

                return [];
            }
        );
    }

    /**
     * Synchronise user LOA status, automatically determine LOA vs ELOA by date (> 30 days),
     * update living personae, and log entries in chronological_registers.
     */
    public function syncLoaStatus(bool $isOnLoa, ?string $returnDateString = null, ?string $reason = null, ?int $issuedById = null): string
    {
        $returnDate = ($isOnLoa && $returnDateString) ? Carbon::parse($returnDateString)->startOfDay() : null;

        $this->stagePreference('is_on_loa', $isOnLoa ? '1' : '0');
        $this->stagePreference('loa_return_date', $returnDate ? $returnDate->toDateString() : null);

        if ($this->exists) {
            $this->save();
        }

        // Automatically determine LOA vs ELOA based on return date (> 30 days = ELOA)
        $targetCharacterStatus = 'active';
        $statusLabel = 'Active Duty';

        if ($isOnLoa && $returnDate) {
            $daysAway = now()->startOfDay()->diffInDays($returnDate, false);
            if ($daysAway > 30) {
                $targetCharacterStatus = 'eloa';
                $statusLabel = 'Extended Leave of Absence (ELOA)';
            } else {
                $targetCharacterStatus = 'loa';
                $statusLabel = 'Leave of Absence (LOA)';
            }
        } elseif ($isOnLoa) {
            $targetCharacterStatus = 'loa';
            $statusLabel = 'Leave of Absence (LOA)';
        }

        // Only auto-adjust living personae (exclude honoured_dead and memorial)
        $livingCharacters = $this->personae()
            ->whereIn('persona_status', ['active', 'loa', 'eloa'])
            ->get();

        $issuer = $issuedById ?? auth()->id() ?? $this->id;
        $dateNote = $returnDate ? ' (Expected return: '.$returnDate->format('Y-m-d').')' : '';
        $reasonNote = $reason ? ' Reason: '.$reason : '';

        foreach ($livingCharacters as $character) {
            if ($character->persona_status !== $targetCharacterStatus) {
                $character->update(['persona_status' => $targetCharacterStatus]);

                ChronologicalRegister::create([
                    'user_id' => $this->id,
                    'persona_id' => $character->id,
                    'register_event_mode' => 'status_change',
                    'chronicle_text' => "Status automatically updated to {$statusLabel}{$dateNote}.{$reasonNote}",
                    'authorising_user_id' => $issuer,
                    'scope_target' => 'BOTH',
                ]);
            }
        }

        Cache::forget('widget_roster_sections');

        return $statusLabel;
    }
}
