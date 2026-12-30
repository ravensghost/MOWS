<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Represents an installed Tier 2 Feature Pack registered in the Blank Core
 * Package Installer, cached as plain PHP arrays under `installed_packs`.
 */
class InstalledPack extends Model
{
    public const CACHE_KEY = 'installed_packs';

    protected $table = 'installed_packs';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'pack_slug',
        'pack_title',
        'version',
        'is_enabled',
        'namespace',
        'provider_class',
        'manifest_hash',
        'manifest_json',
        'boot_error',
        'installed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'installed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        $flush = static function (): void {
            Cache::forget(self::CACHE_KEY);
        };

        static::saved($flush);
        static::deleted($flush);
    }

    /**
     * Scope to active, enabled Feature Packs.
     */
    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_enabled', true);
    }

    /**
     * Decode the stored pack.json manifest snapshot safely into an associative array.
     *
     * @return array<string, mixed>
     */
    public function decodedManifest(): array
    {
        if (! is_string($this->manifest_json) || trim($this->manifest_json) === '') {
            return [];
        }

        $decoded = json_decode($this->manifest_json, true);

        return is_array($decoded) ? $decoded : [];
    }
}
