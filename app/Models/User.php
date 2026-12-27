<?php

declare(strict_types=1);

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Carbon\Carbon;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name',
    'email',
    'password',
    'role',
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
    use HasFactory, HasRoles, Notifiable;

    /**
     * Eager-load user_attributes and Spatie roles by default to prevent N+1 queries.
     *
     * @var array<int, string>
     */
    protected $with = ['attributes', 'roles'];

    /**
     * Keys stored in the relational `user_attributes` table rather than `users` columns.
     *
     * @var array<int, string>
     */
    public const NORMALIZED_ATTRIBUTES = [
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
     * Internal security and moderation attribute keys blocked from UI/AJAX attribute writers and GDPR exports.
     *
     * @var array<int, string>
     */
    public const PROTECTED_ATTRIBUTE_KEYS = [
        'emergency_webmaster_bypass',
        'force_password_change',
        'muted_until',
        'mute_reason',
    ];

    /**
     * Pending normalised attributes queued during fill() / property assignment before save().
     *
     * @var array<string, mixed>
     */
    protected array $pendingNormalizedAttributes = [];

    /**
     * Pending Spatie role queued via legacy $user->role assignment or fill().
     */
    protected ?string $pendingSpatieRole = null;

    /**
     * Determine whether an attribute key is protected from UI/AJAX writes and GDPR exports.
     * Enforces Core keys plus reserved `sys_` and `secret_` prefixes so Track 2 packages
     * never need to edit User.php.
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

        // [FUTURE: Track 1 | PackBridgeService] Check pack.json `protected_user_attributes` via PackBridgeService here.
        return false;
    }

    /**
     * Determine whether the member must change a staff-issued temporary password.
     */
    public function requiresPasswordChange(): bool
    {
        return filter_var($this->getAttr('force_password_change', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Flag this account as requiring a password update on next login.
     */
    public function markForcePasswordChange(): void
    {
        $this->writeProtectedAttribute('force_password_change', '1');
    }

    /**
     * Clear the forced password change requirement once the member updates their password.
     */
    public function clearForcePasswordChange(): void
    {
        $this->writeProtectedAttribute('force_password_change', '0');
    }

    /**
     * Return the Carbon expiry timestamp of an active Temporary Mute (Read-Only Suspension), or null.
     */
    public function mutedUntil(): ?Carbon
    {
        $raw = trim((string) ($this->getAttr('muted_until') ?? ''));

        if ($raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw);
        } catch (\Throwable) {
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

        $this->writeProtectedAttribute('muted_until', $expiresAt->toIso8601String());
        $this->writeProtectedAttribute('mute_reason', $reason !== null ? trim($reason) : '');

        return $expiresAt;
    }

    /**
     * Lift an active Temporary Mute immediately.
     */
    public function clearTemporaryMute(): void
    {
        $this->writeProtectedAttribute('muted_until', '');
        $this->writeProtectedAttribute('mute_reason', '');
    }

    /**
     * Persist a protected internal attribute key and keep the in-memory relation in sync.
     */
    protected function writeProtectedAttribute(string $key, string $value): void
    {
        $record = $this->attributes()->updateOrCreate(
            ['attribute_key' => $key],
            ['attribute_value' => $value]
        );

        if ($this->relationLoaded('attributes')) {
            $collection = $this->getRelation('attributes')
                ->reject(static fn ($item): bool => $item->attribute_key === $key);
            $collection->push($record);
            $this->setRelation('attributes', $collection);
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
        ];
    }

    /**
     * Boot model lifecycle hooks so legacy mass-assignment or property assignment
     * automatically routes normalised attributes to `user_attributes` and `roles`.
     */
    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            foreach (self::NORMALIZED_ATTRIBUTES as $key) {
                if (array_key_exists($key, $user->attributes)) {
                    $user->pendingNormalizedAttributes[$key] = $user->attributes[$key];
                    unset($user->attributes[$key]);
                }
            }

            if (array_key_exists('role', $user->attributes)) {
                $user->pendingSpatieRole = $user->attributes['role'];
                unset($user->attributes['role']);
            }
        });

        static::saved(function (User $user): void {
            if (! empty($user->pendingNormalizedAttributes)) {
                foreach ($user->pendingNormalizedAttributes as $key => $val) {
                    $user->setAttr($key, $val);
                }
                $user->pendingNormalizedAttributes = [];
            }

            if ($user->pendingSpatieRole !== null) {
                $roleName = $user->pendingSpatieRole;
                $user->pendingSpatieRole = null;

                $existingRole = Role::where('name', $roleName)->where('guard_name', 'web')->first();
                if ($existingRole) {
                    $user->syncRoles([$existingRole]);
                }
            }
        });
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

    public function attributes(): HasMany
    {
        return $this->hasMany(UserAttribute::class, 'user_id');
    }

    /**
     * Retrieve a normalised user attribute from the eager-loaded `attributes` relationship.
     */
    public function getAttr(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->pendingNormalizedAttributes)) {
            return $this->pendingNormalizedAttributes[$key];
        }

        if (! $this->exists) {
            return $default;
        }

        $relations = $this->getRelations();
        if (! isset($relations['attributes'])) {
            $this->load('attributes');
            $relations = $this->getRelations();
        }

        $found = $relations['attributes']->firstWhere('attribute_key', $key);

        return $found !== null && $found->attribute_value !== null ? $found->attribute_value : $default;
    }

    /**
     * Persist a normalised user attribute into `user_attributes` and refresh the in-memory relation.
     * Protected security keys (such as `emergency_webmaster_bypass` and `muted_until`) are strictly blocked here.
     */
    public function setAttr(string $key, mixed $value): void
    {
        if (self::isProtectedAttributeKey($key)) {
            return;
        }

        if ($value instanceof Carbon) {
            $storedValue = $value->toDateString();
        } elseif (is_bool($value)) {
            $storedValue = $value ? '1' : '0';
        } elseif ($value === null) {
            $storedValue = null;
        } else {
            $storedValue = (string) $value;
        }

        if (! $this->exists) {
            $this->pendingNormalizedAttributes[$key] = $storedValue;

            return;
        }

        $record = $this->attributes()->updateOrCreate(
            ['attribute_key' => $key],
            ['attribute_value' => $storedValue]
        );

        $relations = $this->getRelations();
        if (isset($relations['attributes'])) {
            $collection = $relations['attributes']->reject(fn ($item) => $item->attribute_key === $key);
            $collection->push($record);
            $this->setRelation('attributes', $collection);
        }
    }

    // -------------------------------------------------------------------------
    // Transparent Eloquent Accessors & Mutators for Normalised Attributes
    // -------------------------------------------------------------------------

    protected function twitterHandle(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getAttr('twitter_handle'),
            set: function ($value) {
                $this->pendingNormalizedAttributes['twitter_handle'] = $value;

                return [];
            }
        );
    }

    protected function facebookHandle(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getAttr('facebook_handle'),
            set: function ($value) {
                $this->pendingNormalizedAttributes['facebook_handle'] = $value;

                return [];
            }
        );
    }

    protected function discordId(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getAttr('discord_id'),
            set: function ($value) {
                $this->pendingNormalizedAttributes['discord_id'] = $value;

                return [];
            }
        );
    }

    protected function selectedSkin(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getAttr('selected_skin'),
            set: function ($value) {
                $this->pendingNormalizedAttributes['selected_skin'] = $value;

                return [];
            }
        );
    }

    protected function lexiconVersion(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getAttr('lexicon_version'),
            set: function ($value) {
                $this->pendingNormalizedAttributes['lexicon_version'] = $value;

                return [];
            }
        );
    }

    protected function isOnLoa(): Attribute
    {
        return Attribute::make(
            get: fn () => filter_var($this->getAttr('is_on_loa', false), FILTER_VALIDATE_BOOLEAN),
            set: function ($value) {
                $this->pendingNormalizedAttributes['is_on_loa'] = $value ? '1' : '0';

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
            set: function ($value) {
                $this->pendingNormalizedAttributes['loa_return_date'] = $value instanceof Carbon
                    ? $value->toDateString()
                    : ($value ? Carbon::parse($value)->toDateString() : null);

                return [];
            }
        );
    }

    protected function appStatus(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getAttr('app_status', 'pending'),
            set: function ($value) {
                $this->pendingNormalizedAttributes['app_status'] = $value ?? 'pending';

                return [];
            }
        );
    }

    protected function contentShieldBypass(): Attribute
    {
        return Attribute::make(
            get: fn () => filter_var($this->getAttr('content_shield_bypass', false), FILTER_VALIDATE_BOOLEAN),
            set: function ($value) {
                $this->pendingNormalizedAttributes['content_shield_bypass'] = $value ? '1' : '0';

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
            set: function ($value) {
                $this->pendingNormalizedAttributes['last_login_at'] = $value instanceof Carbon
                    ? $value->toDateTimeString()
                    : ($value ? Carbon::parse($value)->toDateTimeString() : null);

                return [];
            }
        );
    }

    /**
     * Virtual `role` accessor/mutator backed by existing Spatie Roles.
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
            set: function ($value) {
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

        $this->setAttr('is_on_loa', $isOnLoa);
        $this->setAttr('loa_return_date', $returnDate ? $returnDate->toDateString() : null);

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
