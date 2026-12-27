<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\RouteAliasService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Stores Webmaster-configurable static, prefix, and parameterised URL aliases
 * decoupling immutable canonical routes from thematic display URLs.
 */
class RouteAlias extends Model
{
    public const CACHE_KEY = 'route_aliases';

    protected $table = 'route_aliases';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'canonical_path',
        'alias_path',
        'is_redirect_canonical',
        'is_active',
        'pack_slug',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_redirect_canonical' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Normalise a URL path to a leading slash with no trailing slash (except '/').
     */
    public static function normalisePath(string $path): string
    {
        $trimmed = trim($path);
        if ($trimmed === '' || $trimmed === '/') {
            return '/';
        }

        $collapsed = (string) preg_replace('#/+#', '/', '/'.ltrim($trimmed, '/'));

        return rtrim($collapsed, '/') ?: '/';
    }

    protected static function booted(): void
    {
        static::saving(static function (self $alias): void {
            $alias->canonical_path = self::normalisePath((string) $alias->canonical_path);
            $alias->alias_path = self::normalisePath((string) $alias->alias_path);
        });

        $flush = static function (): void {
            Cache::forget(self::CACHE_KEY);

            if (app()->bound(RouteAliasService::class)) {
                app(RouteAliasService::class)->resetMemory();
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }
}
