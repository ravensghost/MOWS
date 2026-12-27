<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RouteAlias;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Central Blank Core dynamic URL aliasing and thematic route-masking engine.
 *
 * Compiles active `route_aliases` rows into a single plain-array database cache
 * (`route_aliases`) and resolves static exact paths, static prefix rewrites,
 * and generic parameterised patterns (e.g. `/crew/{division}/{persona}` <->
 * `/bio/{division}/{persona}`) whilst protecting reserved and signed system routes.
 */
class RouteAliasService
{
    public const CACHE_KEY = RouteAlias::CACHE_KEY;

    /**
     * Reserved internal and cryptographically signed prefixes that must never
     * be aliased, overridden, or rewritten inbound or outbound.
     *
     * @var list<string>
     */
    public const RESERVED_PREFIXES = [
        '/setup',
        '/login',
        '/register',
        '/verify-email',
        '/reset-password',
        '/confirm-password',
        '/forgot-password',
        '/logout',
        '/api',
        '/media/secure',
        '/up',
        '/diagnostics',
    ];

    /**
     * @var list<array<string, mixed>>|null
     */
    protected ?array $memoryAliases = null;

    /**
     * Determine whether a path collides with a reserved or signed-URL prefix.
     */
    public function isReservedPath(string $path): bool
    {
        $normalised = strtolower(RouteAlias::normalisePath($path));

        foreach (self::RESERVED_PREFIXES as $prefix) {
            if ($normalised === $prefix || str_starts_with($normalised, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return all active route aliases as a plain PHP array (Laravel 13 cache-safe),
     * ordered longest-alias-first for deterministic prefix matching.
     *
     * @return list<array<string, mixed>>
     */
    public function allActive(): array
    {
        if (app()->runningUnitTests()) {
            $this->memoryAliases = null;
        }

        if ($this->memoryAliases !== null) {
            return $this->memoryAliases;
        }

        if (! app()->runningUnitTests() && ! is_file(storage_path('framework/installed.lock'))) {
            return [];
        }

        try {
            $cached = Cache::rememberForever(self::CACHE_KEY, static function (): array {
                if (! Schema::hasTable('route_aliases')) {
                    return [];
                }

                return RouteAlias::query()
                    ->where('is_active', true)
                    ->orderByRaw('CHAR_LENGTH(alias_path) DESC')
                    ->orderBy('id')
                    ->get([
                        'id',
                        'canonical_path',
                        'alias_path',
                        'is_redirect_canonical',
                        'is_active',
                        'pack_slug',
                    ])
                    ->toArray();
            });

            $aliases = is_array($cached) ? array_values($cached) : [];
        } catch (Throwable) {
            $aliases = [];
        }

        // [FUTURE: Track 1 | PackBridgeService] Merge Package-registered thematic patterns via PackBridgeService::RouteAliasProvider and filter disabled pack_slug rows here.
        $this->memoryAliases = $aliases;

        return $this->memoryAliases;
    }

    /**
     * Resolve an inbound request URI path against active aliases.
     *
     * Priority:
     * 1. Exact static alias match
     * 2. Generic parameterised pattern match (e.g. `/crew/{division}/{persona}`)
     * 3. Longest static prefix match on segment boundaries (e.g. `/command/*` -> `/admin/*`)
     *
     * @return array{
     *     canonical_path: string,
     *     alias: array<string, mixed>,
     *     matched_via: 'exact'|'pattern'|'prefix'
     * }|null
     */
    public function resolveInbound(string $requestPath): ?array
    {
        $normalised = RouteAlias::normalisePath($requestPath);

        if ($normalised === '/' || $this->isReservedPath($normalised)) {
            return null;
        }

        $aliases = $this->allActive();
        if ($aliases === []) {
            return null;
        }

        // 1. Exact static match
        foreach ($aliases as $entry) {
            $aliasPath = (string) ($entry['alias_path'] ?? '');
            if ($aliasPath === '' || $this->isPattern($aliasPath)) {
                continue;
            }

            if (strcasecmp($aliasPath, $normalised) === 0) {
                return [
                    'canonical_path' => (string) $entry['canonical_path'],
                    'alias' => $entry,
                    'matched_via' => 'exact',
                ];
            }
        }

        // 2. Parameterised pattern match
        foreach ($aliases as $entry) {
            $aliasPath = (string) ($entry['alias_path'] ?? '');
            $canonicalPath = (string) ($entry['canonical_path'] ?? '');

            if (! $this->isPattern($aliasPath)) {
                continue;
            }

            $rewritten = $this->applyPattern($aliasPath, $canonicalPath, $normalised);
            if ($rewritten !== null) {
                return [
                    'canonical_path' => $rewritten,
                    'alias' => $entry,
                    'matched_via' => 'pattern',
                ];
            }
        }

        // 3. Longest static prefix match (segment-boundary safe)
        foreach ($aliases as $entry) {
            $aliasPath = (string) ($entry['alias_path'] ?? '');
            $canonicalPath = (string) ($entry['canonical_path'] ?? '');

            if ($aliasPath === '/' || $aliasPath === '' || $this->isPattern($aliasPath) || $this->isPattern($canonicalPath)) {
                continue;
            }

            if (stripos($normalised, $aliasPath.'/') === 0) {
                $suffix = substr($normalised, strlen($aliasPath));

                return [
                    'canonical_path' => RouteAlias::normalisePath($canonicalPath.$suffix),
                    'alias' => $entry,
                    'matched_via' => 'prefix',
                ];
            }
        }

        return null;
    }

    /**
     * Resolve an outbound internal canonical path into its active display alias,
     * preserving query strings and `#` fragments untouched.
     */
    public function resolveOutbound(string $path): string
    {
        $trimmed = trim($path);
        if (
            $trimmed === ''
            || $trimmed === '/'
            || str_starts_with($trimmed, '#')
            || preg_match('#^https?://#i', $trimmed)
        ) {
            return $trimmed;
        }

        [$pathOnly, $queryAndFragment] = $this->splitPathAndSuffix($trimmed);
        $normalised = RouteAlias::normalisePath($pathOnly);

        if ($normalised === '/' || $this->isReservedPath($normalised)) {
            return $normalised.$queryAndFragment;
        }

        $match = $this->findActiveAliasForCanonical($normalised);
        if ($match === null) {
            return $normalised.$queryAndFragment;
        }

        return $match['alias_path'].$queryAndFragment;
    }

    /**
     * Find the active alias masking a given canonical path (used by outbound
     * `helper_url()` and post-StartSession policy middleware).
     *
     * @return array{
     *     alias_path: string,
     *     alias: array<string, mixed>,
     *     matched_via: 'exact'|'pattern'|'prefix'
     * }|null
     */
    public function findActiveAliasForCanonical(string $canonicalPath): ?array
    {
        $normalised = RouteAlias::normalisePath($canonicalPath);
        if ($normalised === '/' || $this->isReservedPath($normalised)) {
            return null;
        }

        $aliases = $this->allActive();
        if ($aliases === []) {
            return null;
        }

        // 1. Exact static canonical match
        foreach ($aliases as $entry) {
            $canonical = (string) ($entry['canonical_path'] ?? '');
            $aliasPath = (string) ($entry['alias_path'] ?? '');

            if ($canonical === '' || $this->isPattern($canonical) || $this->isPattern($aliasPath)) {
                continue;
            }

            if (strcasecmp($canonical, $normalised) === 0) {
                return [
                    'alias_path' => $aliasPath,
                    'alias' => $entry,
                    'matched_via' => 'exact',
                ];
            }
        }

        // 2. Parameterised pattern reverse match
        foreach ($aliases as $entry) {
            $canonical = (string) ($entry['canonical_path'] ?? '');
            $aliasPath = (string) ($entry['alias_path'] ?? '');

            if (! $this->isPattern($canonical)) {
                continue;
            }

            $rewritten = $this->applyPattern($canonical, $aliasPath, $normalised);
            if ($rewritten !== null) {
                return [
                    'alias_path' => $rewritten,
                    'alias' => $entry,
                    'matched_via' => 'pattern',
                ];
            }
        }

        // 3. Longest static canonical prefix match (sort by canonical_path length desc)
        $prefixCandidates = array_values(array_filter(
            $aliases,
            fn (array $entry): bool => ! $this->isPattern((string) ($entry['canonical_path'] ?? ''))
                && ! $this->isPattern((string) ($entry['alias_path'] ?? ''))
                && (string) ($entry['canonical_path'] ?? '') !== '/'
        ));

        usort(
            $prefixCandidates,
            static fn (array $a, array $b): int => strlen((string) $b['canonical_path']) <=> strlen((string) $a['canonical_path'])
        );

        foreach ($prefixCandidates as $entry) {
            $canonical = (string) $entry['canonical_path'];
            $aliasPath = (string) $entry['alias_path'];

            if (stripos($normalised, $canonical.'/') === 0) {
                $suffix = substr($normalised, strlen($canonical));

                return [
                    'alias_path' => RouteAlias::normalisePath($aliasPath.$suffix),
                    'alias' => $entry,
                    'matched_via' => 'prefix',
                ];
            }
        }

        return null;
    }

    /**
     * Clear the in-memory request cache.
     */
    public function resetMemory(): void
    {
        $this->memoryAliases = null;
    }

    /**
     * Flush both persistent and in-memory route alias caches.
     */
    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->resetMemory();
    }

    /**
     * Check whether a route path contains `{parameter}` placeholders.
     */
    protected function isPattern(string $path): bool
    {
        return str_contains($path, '{') && str_contains($path, '}');
    }

    /**
     * Match `$subjectPath` against `$sourcePattern` and substitute captured
     * `{param}` tokens into `$targetPattern`.
     */
    protected function applyPattern(string $sourcePattern, string $targetPattern, string $subjectPath): ?string
    {
        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static fn (array $m): string => '(?P<'.$m[1].'>[^/]+)',
            preg_quote($sourcePattern, '#')
        );

        // Undo preg_quote escaping around our placeholder braces before substituting
        $escapedSegments = explode('/', trim($sourcePattern, '/'));
        $regexParts = [];
        foreach ($escapedSegments as $segment) {
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $segment, $m)) {
                $regexParts[] = '(?P<'.$m[1].'>[^/]+)';
            } else {
                $regexParts[] = preg_quote($segment, '#');
            }
        }

        $regex = '#^/'.implode('/', $regexParts).'$#i';

        if (! preg_match($regex, $subjectPath, $matches)) {
            return null;
        }

        $rewritten = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static fn (array $m): string => (string) ($matches[$m[1]] ?? $m[0]),
            $targetPattern
        );

        return RouteAlias::normalisePath((string) $rewritten);
    }

    /**
     * Split a relative path from its trailing `?query` and/or `#fragment`.
     *
     * @return array{0: string, 1: string}
     */
    protected function splitPathAndSuffix(string $path): array
    {
        $queryPos = strpos($path, '?');
        $hashPos = strpos($path, '#');

        $splitAt = null;
        if ($queryPos !== false && $hashPos !== false) {
            $splitAt = min($queryPos, $hashPos);
        } elseif ($queryPos !== false) {
            $splitAt = $queryPos;
        } elseif ($hashPos !== false) {
            $splitAt = $hashPos;
        }

        if ($splitAt === null) {
            return [$path, ''];
        }

        return [substr($path, 0, $splitAt), substr($path, $splitAt)];
    }
}
