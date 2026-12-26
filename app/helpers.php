<?php

declare(strict_types=1);

use App\Models\ChronologicalEngine;
use App\Models\Configuration;
use App\Models\LexiconCodex;
use App\Models\Module;
use App\Models\UserAttribute;
use Carbon\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

if (! function_exists('helper_url')) {
    /**
     * Resolve a canonical internal path into its outbound URL.
     * Passes external http/https URLs and in-page # anchors through untouched.
     *
     * [FUTURE: Track 1 | RouteAliasService] Resolve cached route_aliases reverse map here for thematic route masking.
     */
    function helper_url(string $path = '/'): string
    {
        $trimmed = trim($path);

        if ($trimmed === '' || $trimmed === '/') {
            return url('/');
        }

        if (str_starts_with($trimmed, '#') || preg_match('#^https?://#i', $trimmed)) {
            return $trimmed;
        }

        $normalised = '/'.ltrim($trimmed, '/');

        return url($normalised);
    }
}

if (! function_exists('helper_media_url')) {
    /**
     * Resolve a stored media path into its public asset or media URL.
     * Passes external http/https URLs and already-rooted paths through untouched.
     *
     * [FUTURE: Track 1 | MediaStorageService] Resolve S3/R2 object URLs and permission-gated /media/secure/* paths here.
     */
    function helper_media_url(?string $path): string
    {
        $trimmed = trim((string) $path);

        if ($trimmed === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $trimmed) || str_starts_with($trimmed, '/')) {
            return $trimmed;
        }

        return asset(ltrim($trimmed, '/'));
    }
}

if (! function_exists('lexicon')) {
    /**
     * Resolve a semantic token into its localised translation string, auto-seeding missing tokens.
     */
    function lexicon(string $semanticToken, ?string $default = ''): string
    {
        static $memoryCache = null;
        static $lowerTokenMap = null;
        static $cacheDirty = false;
        static $shutdownRegistered = false;

        $locale = strtolower(App::getLocale() ?: 'gb');
        $default = $default ?? '';

        // In automated tests, bypass process-wide static memoisation so Cache::forever() fixtures never leak across tests.
        if (app()->runningUnitTests()) {
            $memoryCache = null;
            $lowerTokenMap = null;
            $cacheDirty = false;
        }

        // Allow controllers that flush `lexicon_codex` mid-request to signal a reset without querying Cache::has() on every call.
        if (app()->bound('_lexicon_cache_invalidated') && app()->make('_lexicon_cache_invalidated') === true) {
            $memoryCache = null;
            $lowerTokenMap = null;
            $cacheDirty = false;
            app()->instance('_lexicon_cache_invalidated', false);
        }

        // 1. Fetch lexicon dictionary from Cache via LexiconCodex model
        if ($memoryCache === null) {
            try {
                $memoryCache = Cache::rememberForever('lexicon_codex', function () {
                    return LexiconCodex::all()->mapWithKeys(function ($item) {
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
                return $default !== '' ? $default : $semanticToken;
            }

            $lowerTokenMap = [];
            foreach (array_keys($memoryCache) as $tokenKey) {
                $lowerTokenMap[strtolower($tokenKey)] = $tokenKey;
            }
        }

        // 2. Match token case-insensitively
        $lowerKey = strtolower($semanticToken);
        $actualToken = $lowerTokenMap[$lowerKey] ?? null;

        // 3. Auto-seed missing token into lexicon_codex if not found
        if ($actualToken === null) {
            $prefixGroup = 'general';
            $groupTitle = 'common';

            if (str_starts_with($semanticToken, 'admin_label_')) {
                $prefixGroup = 'admin_label';
                $remainder = substr($semanticToken, strlen('admin_label_'));
                $parts = $remainder !== '' ? explode('_', $remainder) : [];
                $groupTitle = (! empty($parts[0])) ? $parts[0] : 'NotDefinedRight';
            } elseif (str_starts_with($semanticToken, 'public_label_')) {
                $prefixGroup = 'public_label';
                $remainder = substr($semanticToken, strlen('public_label_'));
                $parts = $remainder !== '' ? explode('_', $remainder) : [];
                $groupTitle = (! empty($parts[0])) ? $parts[0] : 'NotDefinedRight';
            } else {
                $parts = explode('_', $semanticToken);
                if (count($parts) >= 3 && ! empty($parts[0]) && ! empty($parts[1])) {
                    $prefixGroup = $parts[0];
                    $groupTitle = $parts[1];
                } else {
                    $prefixGroup = ! empty($parts[0]) ? $parts[0] : 'NotDefinedRight';
                }
            }

            // Guard against varchar(255) truncation errors on default_lexicon_string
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

            // Only update memory & persistent cache if the DB write actually succeeded
            if ($persisted) {
                $memoryCache[$semanticToken] = [
                    'default' => $safeDefault,
                    'payloads' => $defaultPayloads,
                ];
                $lowerTokenMap[$lowerKey] = $semanticToken;
                $cacheDirty = true;

                if (! $shutdownRegistered) {
                    $shutdownRegistered = true;
                    app()->terminating(function () use (&$memoryCache, &$cacheDirty): void {
                        if ($cacheDirty && is_array($memoryCache)) {
                            Cache::forever('lexicon_codex', $memoryCache);
                            $cacheDirty = false;
                        }
                    });
                }
            }

            return $default;
        }

        // 4. Resolve active locale payload with fallback to default_lexicon_string
        $entry = $memoryCache[$actualToken];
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
}

if (! function_exists('purify_html')) {
    /**
     * Execute the unified backend HTML sanitisation pass via symfony/html-sanitizer,
     * preserving safe authoring spans, dialect tags, roll badges, scene splits,
     * comms classes, inline placeholder markers, and TipTap formatting.
     *
     * [FUTURE: Track 2 | Editor Add-Ons] Keep this allowlist synchronised with resources/js/third-party/purifyHelper.js.
     */
    function purify_html(?string $dirtyHtml): string
    {
        if ($dirtyHtml === null || trim($dirtyHtml) === '') {
            return '';
        }

        static $sanitizer = null;

        if ($sanitizer === null) {
            $config = (new HtmlSanitizerConfig)
                ->allowSafeElements()
                ->allowRelativeLinks()
                ->allowRelativeMedias()
                ->allowAttribute('class', '*')
                ->allowAttribute('style', ['p', 'span', 'div', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'])
                ->allowAttribute('data-lexicon-lang', ['span', 'div', 'blockquote'])
                ->allowAttribute('data-lexicon-register', ['span', 'div', 'blockquote'])
                ->allowAttribute('data-lexicon-translated', ['span', 'div', 'blockquote'])
                ->allowAttribute('data-lexicon-font', ['span', 'div', 'blockquote'])
                ->allowAttribute('data-roll-id', ['span', 'div'])
                ->allowAttribute('data-roll-formula', ['span', 'div'])
                ->allowAttribute('data-roll-result', ['span', 'div'])
                ->allowAttribute('data-roll-total', ['span', 'div'])
                ->allowAttribute('data-roll-signature', ['span', 'div'])
                ->allowAttribute('data-placeholder-type', ['span', 'div'])
                ->allowAttribute('data-placeholder-key', ['span', 'div'])
                ->dropElement('script')
                ->dropElement('style')
                ->dropElement('iframe')
                ->dropElement('object')
                ->dropElement('embed')
                ->dropElement('form')
                ->dropElement('input')
                ->dropElement('button')
                ->dropElement('textarea')
                ->dropElement('select');

            $sanitizer = new HtmlSanitizer($config);
        }

        try {
            $cleanHtml = $sanitizer->sanitize($dirtyHtml);
        } catch (Throwable) {
            $cleanHtml = strip_tags(
                $dirtyHtml,
                '<p><br><strong><b><em><i><u><s><del><span><blockquote><div><ul><ol><li><h1><h2><h3><h4><h5><h6><a><hr><code><pre><img>'
            );
        }

        // Enforce strict allowlist on permitted TipTap inline style properties (blocking url(), expression(), javascript:)
        $allowedCssProps = [
            'font',
            'font-size',
            'font-weight',
            'font-style',
            'font-family',
            'text-decoration',
            'padding-left',
            'color',
            'background-color',
            'text-align',
        ];

        $cleanHtml = (string) preg_replace_callback(
            '/\sstyle="([^"]*)"/i',
            static function (array $matches) use ($allowedCssProps): string {
                $rawStyle = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $declarations = explode(';', $rawStyle);
                $safeDeclarations = [];

                foreach ($declarations as $declaration) {
                    $declaration = trim($declaration);
                    if ($declaration === '' || ! str_contains($declaration, ':')) {
                        continue;
                    }

                    [$prop, $value] = explode(':', $declaration, 2);
                    $prop = strtolower(trim($prop));
                    $value = trim($value);

                    if (! in_array($prop, $allowedCssProps, true) || $value === '') {
                        continue;
                    }

                    // Block dangerous CSS functions or protocol references
                    if (preg_match('/url\s*\(|expression\s*\(|javascript\s*:|@import|behavior\s*:/i', $value)) {
                        continue;
                    }

                    $safeDeclarations[] = $prop.': '.$value;
                }

                if ($safeDeclarations === []) {
                    return '';
                }

                return ' style="'.htmlspecialchars(implode('; ', $safeDeclarations), ENT_QUOTES | ENT_HTML5, 'UTF-8').'"';
            },
            $cleanHtml
        );

        return $cleanHtml;
    }
}

if (! function_exists('markdown')) {
    /**
     * Convert raw markdown into safe, sanitised HTML using CommonMark and purify_html().
     */
    function markdown(?string $content): string
    {
        if (empty($content)) {
            return '';
        }

        $converter = new GithubFlavoredMarkdownConverter([
            'html_input' => 'allow',
            'allow_unsafe_links' => false,
        ]);

        $html = (string) $converter->convert($content);

        return purify_html($html);
    }
}

if (! function_exists('resolve_lexicon_locale')) {
    /**
     * Resolve the active lexicon locale based on user_attributes preference or global configurations.
     */
    function resolve_lexicon_locale(): string
    {
        // Bypass database lookups during the First-Run Setup Wizard before migrations exist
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

            $globalConfiguration = Cache::rememberForever('global_lexicon_setting', function () {
                return Configuration::where('configuration_token', 'global_lexicon_setting')
                    ->pluck('configuration_payload')
                    ->first();
            });

            if (! $globalConfiguration || $globalConfiguration === 'auto') {
                $lexicon = Cache::get('lexicon_codex', []);
                $availableLocales = [];

                foreach ($lexicon as $entry) {
                    $payloads = $entry['payloads'] ?? [];
                    if (is_array($payloads)) {
                        foreach (array_keys($payloads) as $lang) {
                            $availableLocales[strtolower((string) $lang)] = true;
                        }
                    }
                }

                $availableLocales = array_keys($availableLocales);

                return request()->getPreferredLanguage($availableLocales)
                    ?? config('app.fallback_locale', 'gb');
            }

            return (string) $globalConfiguration;
        } catch (Throwable) {
            return 'gb';
        }
    }
}

if (! function_exists('get_module_manifest')) {
    /**
     * Get the module manifest cache, automatically self-healing/scanning if empty.
     */
    function get_module_manifest(): array
    {
        return Cache::rememberForever(Module::CACHE_KEY, function () {
            $modulePath = resource_path('views/modules');

            if (! File::exists($modulePath)) {
                return [];
            }

            $moduleFiles = File::files($modulePath);
            $discoveredModules = [];

            foreach ($moduleFiles as $file) {
                $content = File::get($file);

                if (preg_match('/@(?:ModuleManifest|WidgetManifest)\s*\(\s*(\{.*?\})\s*\)\s*--\}\}/s', $content, $matches)) {
                    $manifest = json_decode(trim($matches[1]), true);

                    if (json_last_error() === JSON_ERROR_NONE && is_array($manifest)) {
                        $moduleToken = str_replace('.blade.php', '', $file->getFilename());
                        $discoveredModules[$moduleToken] = $manifest;

                        $defaultConfigurations = [];
                        if (isset($manifest['fields']) && is_array($manifest['fields'])) {
                            foreach ($manifest['fields'] as $fieldToken => $field) {
                                if (isset($field['default'])) {
                                    $defaultConfigurations[$fieldToken] = $field['default'];
                                }
                            }
                        }

                        try {
                            Module::updateOrCreate(
                                ['module_token' => $moduleToken],
                                [
                                    'module_title' => $manifest['module_title'] ?? $manifest['name'] ?? Str::title(str_replace('_', ' ', $moduleToken)),
                                    'module_default_settings' => $defaultConfigurations,
                                ]
                            );
                        } catch (Throwable) {
                            // Ignore DB write errors before migration
                        }
                    }
                }
            }

            return $discoveredModules;
        });
    }
}

if (! function_exists('active_time_system')) {
    /**
     * Retrieve the active chronological engine configuration from cache (memoised per request).
     *
     * [FUTURE: Track 2 | chronology_timelines] Delegate resolution to the installed chronology package when active; returns null safely in Pure Blank Core.
     */
    function active_time_system(): ?array
    {
        static $resolved = false;
        static $cachedSystem = null;

        if (app()->runningUnitTests()) {
            $resolved = false;
            $cachedSystem = null;
        }

        if ($resolved) {
            return $cachedSystem;
        }

        $resolved = true;
        $cachedSystem = Cache::remember('chronology_active', 3600, function () {
            try {
                $activeId = Configuration::where('configuration_token', 'universe_time_system')
                    ->pluck('configuration_payload')
                    ->first();

                if (! $activeId) {
                    return null;
                }

                $engine = ChronologicalEngine::find($activeId);

                return $engine ? $engine->toArray() : null;
            } catch (Throwable) {
                return null;
            }
        });

        return $cachedSystem;
    }
}

if (! function_exists('world_date')) {
    /**
     * Convert a real-world date into the active universe's primary chronological format.
     */
    function world_date(mixed $date = null, string $fallbackFormat = 'M d, Y H:i'): string
    {
        if (! $date) {
            return '';
        }

        $carbonDate = Carbon::parse($date);
        $system = active_time_system();

        if (! $system || ($system['calculation_algorithm'] ?? 'real_world') === 'real_world') {
            return $carbonDate->format($fallbackFormat);
        }

        $prefix = $system['date_prefix'] ?? '';
        $suffix = $system['date_suffix'] ?? '';
        $baseEarthYear = $system['base_earth_year'] ?? $carbonDate->year;
        $baseSystemNum = $system['base_system_value'] ?? 0;
        $multiplier = $system['temporal_multiplier'] ?? 1;
        $engineType = $system['calculation_algorithm'] ?? 'real_world';

        if ($engineType === 'fractional' || $engineType === 'stardate') {
            $yearDiff = ($carbonDate->year - $baseEarthYear) * $multiplier;
            $dayFraction = ($carbonDate->dayOfYear / max(1, $carbonDate->daysInYear)) * $multiplier;
            $calculatedNum = $baseSystemNum + $yearDiff + $dayFraction;
            $formattedPrefix = (str_ends_with((string) $prefix, ' ') || $prefix === '') ? $prefix : $prefix.' ';

            return $formattedPrefix.number_format((float) $calculatedNum, 1, '.', '').$suffix;
        }

        if ($engineType === 'offset') {
            $year = $carbonDate->year - $baseEarthYear + $baseSystemNum;
            $output = $prefix.$year.$suffix;

            return str_replace('{day}', (string) $carbonDate->dayOfYear, $output);
        }

        return $carbonDate->format($fallbackFormat);
    }
}

if (! function_exists('real_date')) {
    /**
     * Convert an in-game world_date value into its corresponding lore-era human calendar date.
     */
    function real_date(mixed $worldDate, string $fallbackFormat = 'M d, Y'): string
    {
        if ($worldDate === '' || $worldDate === null) {
            return '';
        }

        $numericFigure = (float) preg_replace('/[^0-9.]/', '', (string) $worldDate);
        $system = active_time_system();

        if (! $system || ($system['calculation_algorithm'] ?? 'real_world') === 'real_world') {
            return Carbon::parse($worldDate)->format($fallbackFormat);
        }

        $baseEarthYear = (int) ($system['base_earth_year'] ?? 1983) + (int) ($system['base_earth_modifier'] ?? 0);
        $baseSystemNum = (float) ($system['base_system_value'] ?? 0);
        $multiplier = (float) ($system['temporal_multiplier'] ?? 1);
        $engineType = $system['calculation_algorithm'] ?? 'real_world';

        if ($engineType === 'fractional' || $engineType === 'stardate') {
            $netFigure = $numericFigure - $baseSystemNum;
            $safeMultiplier = ($multiplier != 0.0) ? $multiplier : 1.0;
            $totalYears = $netFigure / $safeMultiplier;
            $yearOffset = floor($totalYears);
            $fraction = $totalYears - $yearOffset;
            $targetYear = $baseEarthYear + (int) $yearOffset;

            $dummyDate = Carbon::createFromDate($targetYear, 1, 1);
            $daysInYear = $dummyDate->daysInYear;
            $dayOfYear = max(1, min($daysInYear, (int) round($fraction * $daysInYear)));

            return $dummyDate->addDays($dayOfYear - 1)->format($fallbackFormat);
        }

        if ($engineType === 'offset') {
            $targetYear = $baseEarthYear - $baseSystemNum + $numericFigure;

            return Carbon::createFromDate((int) $targetYear, 1, 1)->format($fallbackFormat);
        }

        return Carbon::parse($worldDate)->format($fallbackFormat);
    }
}

if (! function_exists('lsv_rating')) {
    /**
     * Return the active site-wide Language-Sex-Violence (L-S-V) content maturity ceiling (e.g. '2-1-2').
     */
    function lsv_rating(): string
    {
        try {
            $settings = Cache::rememberForever('configurations_global', function () {
                return Configuration::whereNot('configuration_token', 'like', 'theme_%')
                    ->pluck('configuration_payload', 'configuration_token')
                    ->toArray();
            });

            $l = max(0, min(3, (int) ($settings['rating_language_max'] ?? 2)));
            $s = max(0, min(3, (int) ($settings['rating_sex_max'] ?? 1)));
            $v = max(0, min(3, (int) ($settings['rating_violence_max'] ?? 2)));

            return sprintf('%d-%d-%d', $l, $s, $v);
        } catch (Throwable) {
            return '2-1-2';
        }
    }
}

if (! function_exists('rsv_rating')) {
    /**
     * Return the active site-wide Roleplay-Support-Visuals (R-S-V) AI policy rating (e.g. '0-0-0').
     */
    function rsv_rating(): string
    {
        try {
            $settings = Cache::rememberForever('configurations_global', function () {
                return Configuration::whereNot('configuration_token', 'like', 'theme_%')
                    ->pluck('configuration_payload', 'configuration_token')
                    ->toArray();
            });

            $raw = trim((string) ($settings['ai_policy_rating'] ?? '0-0-0'));
            if (preg_match('/^(\d+)-(\d+)-(\d+)$/', $raw, $matches)) {
                return sprintf(
                    '%d-%d-%d',
                    max(0, min(3, (int) $matches[1])),
                    max(0, min(3, (int) $matches[2])),
                    max(0, min(3, (int) $matches[3]))
                );
            }

            return '0-0-0';
        } catch (Throwable) {
            return '0-0-0';
        }
    }
}

if (! function_exists('ai_rating')) {
    /**
     * @deprecated Use lsv_rating() for content maturity or rsv_rating() for AI policy ratings.
     */
    function ai_rating(): string
    {
        return lsv_rating();
    }
}

if (! function_exists('calculate_spm')) {
    /**
     * Compute Standardised Publication Months (SPM) based on total word count (500 words = 1.00 SPM).
     */
    function calculate_spm(int $wordCount, int $wordsPerUnit = 500): float
    {
        if ($wordCount <= 0 || $wordsPerUnit <= 0) {
            return 0.0;
        }

        return round($wordCount / $wordsPerUnit, 2);
    }
}
