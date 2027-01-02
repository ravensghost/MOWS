<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Translation\Loader;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Custom Laravel translation loader reading lexicon_codex from a plain-array
 * database cache so standard __() powers Filament 5, Livewire 4, Blade, and
 * Form Requests with British English / static file fallbacks.
 */
final class LexiconTranslationLoader implements Loader
{
    public const CACHE_KEY_PREFIX = 'lexicon_codex_loader_';

    /**
     * @var array<string, string>
     */
    protected array $hints = [];

    public function __construct(
        private readonly Filesystem $files,
        private readonly string $path,
    ) {}

    /**
     * Load the messages for the given locale and group.
     *
     * @param  string  $locale
     * @param  string  $group
     * @param  string|null  $namespace
     * @return array<string, mixed>
     */
    public function load($locale, $group, $namespace = null): array
    {
        $fileLines = $this->loadFileLines($locale, $group, $namespace);

        if ($namespace !== null && $namespace !== '*') {
            return $fileLines;
        }

        $dbLines = $this->loadDatabaseOverrides($locale, $group);

        return array_replace_recursive($fileLines, $dbLines);
    }

    /**
     * Add a new namespace to the loader.
     *
     * @param  string  $namespace
     * @param  string  $hint
     */
    public function addNamespace($namespace, $hint): void
    {
        $this->hints[$namespace] = $hint;
    }

    /**
     * Add a new JSON path to the loader.
     *
     * @param  string  $path
     */
    public function addJsonPath($path): void
    {
        // JSON paths are resolved by the framework translator layer.
    }

    /**
     * Get an array of all the registered namespaces.
     *
     * @return array<string, string>
     */
    public function namespaces(): array
    {
        return $this->hints;
    }

    /**
     * Load static PHP translation lines from lang/{locale}/{group}.php.
     *
     * @return array<string, mixed>
     */
    private function loadFileLines(string $locale, string $group, ?string $namespace): array
    {
        $basePath = $namespace !== null && $namespace !== '*'
            ? ($this->hints[$namespace] ?? null)
            : $this->path;

        if (! is_string($basePath) || $basePath === '') {
            return [];
        }

        $file = "{$basePath}/{$locale}/{$group}.php";
        if (! $this->files->exists($file)) {
            return [];
        }

        $loaded = $this->files->getRequire($file);

        return is_array($loaded) ? $loaded : [];
    }

    /**
     * Load plain-array overrides from `lexicon_codex` (`semantic_token`,
     * `default_lexicon_string`, and JSON `translation_payloads`) for the given locale.
     *
     * @return array<string, string>
     */
    private function loadDatabaseOverrides(string $locale, string $group): array
    {
        if ($group !== '*' && $group !== 'lexicon') {
            return [];
        }

        $normalisedLocale = strtolower(trim($locale));
        $cacheKey = self::CACHE_KEY_PREFIX.$normalisedLocale;

        try {
            $cached = Cache::rememberForever($cacheKey, static function () use ($normalisedLocale): array {
                if (! Schema::hasTable('lexicon_codex')) {
                    return [];
                }

                $rows = DB::table('lexicon_codex')
                    ->select(['semantic_token', 'default_lexicon_string', 'translation_payloads'])
                    ->get();

                $plain = [];
                foreach ($rows as $row) {
                    $token = is_string($row->semantic_token ?? null) ? trim($row->semantic_token) : '';
                    if ($token === '') {
                        continue;
                    }

                    $payloads = [];
                    if (is_string($row->translation_payloads ?? null) && $row->translation_payloads !== '') {
                        $decoded = json_decode($row->translation_payloads, true);
                        if (is_array($decoded)) {
                            $payloads = array_change_key_case($decoded, CASE_LOWER);
                        }
                    }

                    $resolved = $payloads[$normalisedLocale]
                        ?? ($normalisedLocale === 'en' ? ($payloads['gb'] ?? null) : null)
                        ?? $payloads['gb']
                        ?? $row->default_lexicon_string
                        ?? null;

                    if (is_scalar($resolved) && (string) $resolved !== '') {
                        $plain[$token] = (string) $resolved;
                    }
                }

                return $plain;
            });

            return is_array($cached) ? $cached : [];
        } catch (Throwable) {
            return [];
        }
    }
}
