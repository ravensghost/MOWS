<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Stores key-value global site configuration tokens and payloads.
 */
class Configuration extends Model
{
    public const CACHE_KEY = 'configurations_global';

    protected $table = 'configurations';

    /**
     * @var array<int, string>
     */
    protected $guarded = [];

    /**
     * Automatically flush cached global configurations whenever a setting changes.
     */
    protected static function booted(): void
    {
        $flushCache = static function (): void {
            Cache::forget(self::CACHE_KEY);
        };

        static::saved($flushCache);
        static::deleted($flushCache);
    }
}
