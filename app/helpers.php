<?php

declare(strict_types=1);

use App\Models\ChronologicalEngine;
use App\Models\Configuration;
use App\Models\Module;
use App\Services\ConfigurationService;
use App\Services\LexiconService;
use App\Services\MediaStorageService;
use App\Services\ModuleService;
use App\Services\RouteAliasService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

if (! function_exists('helper_url')) {
    /**
     * Resolve a canonical internal path into its outbound URL via RouteAliasService.
     * Passes external http/https URLs and in-page # anchors through untouched.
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

        try {
            $resolved = app(RouteAliasService::class)->resolveOutbound($trimmed);
        } catch (Throwable) {
            $resolved = '/'.ltrim($trimmed, '/');
        }

        return url($resolved);
    }
}

if (! function_exists('helper_media_url')) {
    /**
     * Resolve a stored media path into its public asset URL, S3/R2 object URL,
     * or permission-gated /media/secure/* URL via MediaStorageService.
     */
    function helper_media_url(?string $path, bool $isLocked = false): string
    {
        $trimmed = trim((string) $path);

        if ($trimmed === '') {
            return '';
        }

        try {
            return app(MediaStorageService::class)->url($trimmed, $isLocked);
        } catch (Throwable) {
            if ($isLocked) {
                return url('/media/secure/'.ltrim($trimmed, '/'));
            }

            if (preg_match('#^https?://#i', $trimmed) || str_starts_with($trimmed, '/')) {
                return $trimmed;
            }

            return asset(ltrim($trimmed, '/'));
        }
    }
}

if (! function_exists('setting')) {
    /**
     * Retrieve a global configuration value via ConfigurationService.
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return app(ConfigurationService::class)->get($key, $default);
    }
}

if (! function_exists('feature_enabled')) {
    /**
     * Evaluate a boolean configuration flag or feature toggle via ConfigurationService.
     */
    function feature_enabled(string $key, bool $default = false): bool
    {
        return app(ConfigurationService::class)->isEnabled($key, $default);
    }
}

if (! function_exists('lexicon')) {
    /**
     * Resolve a semantic token into its localised translation string via LexiconService.
     */
    function lexicon(string $semanticToken, ?string $default = ''): string
    {
        return app(LexiconService::class)->resolve($semanticToken, $default);
    }
}

if (! function_exists('resolve_lexicon_locale')) {
    /**
     * Resolve the active lexicon locale via LexiconService.
     */
    function resolve_lexicon_locale(): string
    {
        return app(LexiconService::class)->resolveLocale();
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

if (! function_exists('get_module_manifest')) {
    /**
     * Get the module manifest cache, delegating self-healing discovery to ModuleService.
     *
     * @return array<string, array<string, mixed>>
     */
    function get_module_manifest(): array
    {
        return Cache::rememberForever(Module::CACHE_KEY, static function (): array {
            return app(ModuleService::class)->syncFromDisk()['modules'];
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
        $cachedSystem = Cache::remember('chronology_active', 3600, static function (): ?array {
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
            $config = app(ConfigurationService::class);
            $l = max(0, min(3, (int) $config->get('rating_language_max', 2)));
            $s = max(0, min(3, (int) $config->get('rating_sex_max', 1)));
            $v = max(0, min(3, (int) $config->get('rating_violence_max', 2)));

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
            $raw = trim((string) app(ConfigurationService::class)->get('ai_policy_rating', '0-0-0'));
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

if (! function_exists('format_reading_time')) {
    /**
     * Format an estimated human reading time label from a word count
     * (defaulting to 200 words per minute with a "< 1 min read" floor).
     */
    function format_reading_time(int $wordCount, int $wordsPerMinute = 200): string
    {
        if ($wordCount <= 0 || $wordsPerMinute <= 0) {
            return lexicon('label_common_UnderOneMinRead', '< 1 min read');
        }

        $minutes = (int) ceil($wordCount / $wordsPerMinute);

        if ($minutes <= 1) {
            return lexicon('label_common_OneMinRead', '1 min read');
        }

        return $minutes.' '.lexicon('label_common_MinReadSuffix', 'min read');
    }
}
