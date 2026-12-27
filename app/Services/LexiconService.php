<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LexiconCodex;
use App\Models\UserAttribute;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Central Blank Core semantic dictionary service.
 *
 * Manages cached runtime lexicon lookups, case-insensitive token matching,
 * auto-seeding of missing tokens, request-end cache persistence, and
 * locale resolution with safe `gb` fallback.
 */
class LexiconService
{
    public const CACHE_KEY = 'lexicon_codex';

    /**
     * @var array<string, array{default: string, payloads: array<string, mixed>}>|null
     */
    protected ?array $memoryCache = null;

    /**
     * @var array<string, string>|null
     */
    protected ?array $lowerTokenMap = null;

    protected bool $cacheDirty = false;

    protected bool $shutdownRegistered = false;

    public function __construct(
        protected ConfigurationService $configurationService
    ) {}

    /**
     * Resolve a semantic token into its localised string, auto-seeding missing tokens.
     */
    public function resolve(string $semanticToken, ?string $default = ''): string
    {
        $locale = strtolower(App::getLocale() ?: 'gb');
        $default = $default ?? '';

        // In automated tests, bypass process-wide memoisation so Cache::forever() fixtures never leak across tests.
        if (app()->runningUnitTests()) {
            $this->resetMemory();
        }

        // Allow controllers that flush `lexicon_codex` mid-request to signal a reset without querying Cache::has().
        if (app()->bound('_lexicon_cache_invalidated') && app()->make('_lexicon_cache_invalidated') === true) {
            $this->resetMemory();
            app()->instance('_lexicon_cache_invalidated', false);
        }

        if ($this->memoryCache === null) {
            if (! $this->loadDictionary()) {
                return $default !== '' ? $default : $semanticToken;
            }
        }

        $lowerKey = strtolower($semanticToken);
        $actualToken = $this->lowerTokenMap[$lowerKey] ?? null;

        if ($actualToken === null) {
            return $this->autoDiscoverToken($semanticToken, $lowerKey, $default);
        }

        $entry = $this->memoryCache[$actualToken];
        $payloads = isset($entry['payloads']) && is_array($entry['payloads'])
            ? array_change_key_case($entry['payloads'], CASE_LOWER)
            : [];

        $resolvedPayload = $payloads[$locale] ?? null;

        if ($resolvedPayload === '' || $resolvedPayload === null) {
            $resolvedPayload = $payloads['gb'] ?? null;
        }

        if ($resolvedPayload === '' || $resolvedPayload === null) {
            $resolvedPayload = $entry['default'] ?? null;
        }

        return ($resolvedPayload !== '' && $resolvedPayload !== null) ? (string) $resolvedPayload : $default;
    }

    /**
     * Resolve the active lexicon locale from user_attributes or global configurations.
     */
    public function resolveLocale(): string
    {
        if (! app()->runningUnitTests() && ! is_file(storage_path('framework/installed.lock'))) {
            return 'gb';
        }

        try {
            if (auth()->check()) {
                $user = auth()->user();
                $userLocale = method_exists($user, 'getAttr')
                    ? $user->getAttr('lexicon_version')
                    : UserAttribute::where('user_id', $user->id)
                        ->where('attribute_key', 'lexicon_version')
                        ->value('attribute_value');

                if (! empty($userLocale)) {
                    return (string) $userLocale;
                }
            }

            $globalConfiguration = Cache::rememberForever('global_lexicon_setting', function (): mixed {
                return $this->configurationService->get('global_lexicon_setting');
            });

            if (! $globalConfiguration || $globalConfiguration === 'auto') {
                $availableLocales = $this->installedLocales();

                return request()->getPreferredLanguage($availableLocales)
                    ?? (string) config('app.fallback_locale', 'gb');
            }

            return (string) $globalConfiguration;
        } catch (Throwable) {
            return 'gb';
        }
    }

    /**
     * Return all locale codes currently present in the cached lexicon dictionary.
     *
     * @return list<string>
     */
    public function installedLocales(): array
    {
        $lexicon = Cache::get(self::CACHE_KEY, []);
        $availableLocales = [];

        if (is_array($lexicon)) {
            foreach ($lexicon as $entry) {
                $payloads = $entry['payloads'] ?? [];
                if (is_array($payloads)) {
                    foreach (array_keys($payloads) as $lang) {
                        $availableLocales[strtolower((string) $lang)] = true;
                    }
                }
            }
        }

        if (! isset($availableLocales['gb'])) {
            $availableLocales['gb'] = true;
        }

        return array_keys($availableLocales);
    }

    /**
     * Clear the in-memory dictionary cache for the current request.
     */
    public function resetMemory(): void
    {
        $this->memoryCache = null;
        $this->lowerTokenMap = null;
        $this->cacheDirty = false;
    }

    /**
     * Flush both persistent and in-memory lexicon caches.
     */
    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->resetMemory();
        app()->instance('_lexicon_cache_invalidated', true);
    }

    /**
     * Load the cached lexicon dictionary into memory and build the case-insensitive map.
     */
    protected function loadDictionary(): bool
    {
        try {
            $this->memoryCache = Cache::rememberForever(self::CACHE_KEY, static function (): array {
                return LexiconCodex::all()->mapWithKeys(static function (LexiconCodex $item): array {
                    return [
                        $item->semantic_token => [
                            'default' => $item->default_lexicon_string,
                            'payloads' => is_array($item->translation_payloads)
                                ? $item->translation_payloads
                                : (json_decode((string) $item->translation_payloads, true) ?: []),
                        ],
                    ];
                })->toArray();
            });
        } catch (Throwable) {
            return false;
        }

        $this->lowerTokenMap = [];
        foreach (array_keys($this->memoryCache) as $tokenKey) {
            $this->lowerTokenMap[strtolower($tokenKey)] = $tokenKey;
        }

        return true;
    }

    /**
     * Auto-seed a newly discovered semantic token into `lexicon_codex` and schedule
     * a single terminating cache write.
     */
    protected function autoDiscoverToken(string $semanticToken, string $lowerKey, string $default): string
    {
        $prefixGroup = 'general';
        $groupTitle = 'common';

        if (str_starts_with($semanticToken, 'admin_label_')) {
            $prefixGroup = 'admin_label';
            $remainder = substr($semanticToken, strlen('admin_label_'));
            $parts = $remainder !== '' ? explode('_', $remainder) : [];
            $groupTitle = ! empty($parts[0]) ? $parts[0] : 'NotDefinedRight';
        } elseif (str_starts_with($semanticToken, 'public_label_')) {
            $prefixGroup = 'public_label';
            $remainder = substr($semanticToken, strlen('public_label_'));
            $parts = $remainder !== '' ? explode('_', $remainder) : [];
            $groupTitle = ! empty($parts[0]) ? $parts[0] : 'NotDefinedRight';
        } else {
            $parts = explode('_', $semanticToken);
            if (count($parts) >= 3 && ! empty($parts[0]) && ! empty($parts[1])) {
                $prefixGroup = $parts[0];
                $groupTitle = $parts[1];
            } else {
                $prefixGroup = ! empty($parts[0]) ? $parts[0] : 'NotDefinedRight';
            }
        }

        $safeDefault = Str::limit($default, 255, '');
        $defaultPayloads = ['gb' => $default];
        $persisted = false;

        try {
            LexiconCodex::firstOrCreate(
                ['semantic_token' => $semanticToken],
                [
                    'prefix_group_title' => $prefixGroup,
                    'group_title' => $groupTitle,
                    'default_lexicon_string' => $safeDefault,
                    'translation_payloads' => $defaultPayloads,
                ]
            );
            $persisted = true;
        } catch (Throwable $e) {
            Log::warning("Lexicon auto-discover failed for [{$semanticToken}]: {$e->getMessage()}");
        }

        if ($persisted) {
            $this->memoryCache[$semanticToken] = [
                'default' => $safeDefault,
                'payloads' => $defaultPayloads,
            ];
            $this->lowerTokenMap[$lowerKey] = $semanticToken;
            $this->cacheDirty = true;

            if (! $this->shutdownRegistered) {
                $this->shutdownRegistered = true;
                app()->terminating(function (): void {
                    if ($this->cacheDirty && is_array($this->memoryCache)) {
                        Cache::forever(self::CACHE_KEY, $this->memoryCache);
                        $this->cacheDirty = false;
                    }
                });
            }
        }

        return $default;
    }
}
