<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/**
 * Represents a canonical media attribution and credit ledger entry
 * for Blank Core Module 8 (MediaStorageService), covering uploaded assets,
 * portraits, and public-figure face-claim attributions.
 */
class MediaCredit extends Model
{
    public const CACHE_KEY = 'media_credit';

    public const STATUS_USER_PROVIDED = 'user_provided';

    public const STATUS_PRESET_AUTO = 'preset_auto';

    public const STATUS_AI_VERIFIED = 'ai_verified';

    public const STATUS_UNCREDITED_ERROR = 'uncredited_error';

    protected $table = 'media_credit';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'media_uri',
        'uploaded_by_user_id',
        'persona_id',
        'persona_name',
        'face',
        'body',
        'background',
        'art_style',
        'source_url',
        'credit_notes',
        'alt_text',
        'credit_status',
        'is_private',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'uploaded_by_user_id' => 'integer',
            'persona_id' => 'integer',
            'is_private' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        $flushCache = static function (): void {
            Cache::forget(self::CACHE_KEY);
            // [FUTURE: Track 2 | ai_image_studio] Notify portrait attribution listeners via PackBridgeService if extended.
        };

        static::saved($flushCache);
        static::deleted($flushCache);
    }

    /**
     * The member who uploaded or registered this media asset (nullable for GDPR-safe retention).
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    /**
     * Scope to publicly visible media credit entries (excluding Dual-Zone Private Storage assets).
     */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_private', false);
    }

    /**
     * Scope to entries flagged with missing attribution metadata.
     */
    public function scopeUncredited(Builder $query): Builder
    {
        return $query->where('credit_status', self::STATUS_UNCREDITED_ERROR);
    }

    /**
     * Scope to attribution records linked to a specific Persona ID.
     */
    public function scopeForPersona(Builder $query, int $personaId): Builder
    {
        return $query->where('persona_id', $personaId);
    }
}
