<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Represents an installed thematic skin package (ThematicBinding)
 * with directory resolution, global default flags, and custom head injection.
 */
class ThematicBinding extends Model
{
    public const CACHE_KEY = 'skin_default';

    public const LEGACY_CACHE_KEY = 'active_skin_default_array';

    protected $table = 'thematic_bindings';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'binding_title',
        'directory_name',
        'package_version',
        'is_active',
        'is_global_default',
        'custom_head_injection',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_global_default' => 'boolean',
        ];
    }

    /**
     * Automatically flush cached default skin payloads whenever a skin record changes.
     */
    protected static function booted(): void
    {
        $flushCache = static function (): void {
            Cache::forget(self::CACHE_KEY);
            Cache::forget(self::LEGACY_CACHE_KEY);
        };

        static::saved($flushCache);
        static::deleted($flushCache);
    }
}
