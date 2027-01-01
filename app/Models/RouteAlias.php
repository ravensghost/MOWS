<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Casts\NormalisedUrlCast;
use App\Observers\RouteAliasObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;

/**
 * Stores Webmaster-configurable static, prefix, and parameterised URL aliases
 * decoupling immutable canonical routes from thematic display URLs.
 */
#[ObservedBy(RouteAliasObserver::class)]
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
            'canonical_path' => NormalisedUrlCast::class,
            'alias_path' => NormalisedUrlCast::class,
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
}
