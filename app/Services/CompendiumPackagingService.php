<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ChronologicalEngine;
use App\Models\CompendiumPreset;
use App\Models\Configuration;
use App\Models\Distinction;
use App\Models\DistinctionCatalogue;
use App\Models\Division;
use App\Models\DivisionCatalogue;
use App\Models\EncyclopediaCodex;
use App\Models\InsigniaCatalogue;
use App\Models\LexiconCodex;
use App\Models\LineageCatalogue;
use App\Models\Metadata;
use App\Models\ThematicBinding;
use Exception;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Compiles Starter-Pack Compendium .zip archives and granular domain JSON manifests,
 * supporting preset-scoped database filtering, selective .woff2 font bundling,
 * and curated per-preset seed overrides.
 */
class CompendiumPackagingService
{
    /**
     * Directories and files excluded from starter-pack compendium builds to preserve the 30,000 inode limit.
     *
     * @var array<int, string>
     */
    protected array $excludedPaths = [
        '.git',
        '.github',
        '.vscode',
        'node_modules',
        'tests',
        'audit',
        'codebase',
        'storage/logs',
        'storage/framework/cache/data',
        'storage/framework/sessions',
        'storage/framework/views',
        '.env',
    ];

    /**
     * Universal self-hosted .woff2 fonts always bundled into every starter pack (Blank Core & accessibility).
     *
     * @var array<int, string>
     */
    protected array $universalFonts = [
        'inter-regular.woff2',
        'inter-italic.woff2',
        'inter-bold.woff2',
        'inter-bolditalic.woff2',
        'open-dyslexic-regular.woff2',
        'open-dyslexic-italic.woff2',
        'open-dyslexic-bold.woff2',
        'open-dyslexic-bolditalic.woff2',
    ];

    /**
     * Safe configuration tokens allowed inside starter-pack exports (strictly excluding API keys, passwords, and webhooks).
     *
     * @var array<int, string>
     */
    protected array $safeConfigurationTokens = [
        'game_setting',
        'lore_context',
        'unit_designation',
        'unit_class',
        'era_setting',
        'continuity_timeline',
        'portrait_default_art_style',
        'portrait_default_negative_prompt',
        'universe_time_system',
        'rating_language_max',
        'rating_sex_max',
        'rating_violence_max',
        'ai_policy_rating',
        'comms_templates',
    ];

    /**
     * Safe configuration token prefixes allowed inside starter-pack exports.
     *
     * @var array<int, string>
     */
    protected array $safeConfigurationPrefixes = [
        'comms_template_',
        'lexicon_label_',
    ];

    /**
     * Export a granular JSON manifest for a specific domain, optionally scoped to a CompendiumPreset slug.
     *
     * @return array<string, mixed>
     */
    public function exportDomainManifest(string $domain, ?string $presetSlug = null): array
    {
        $preset = $this->resolvePreset($presetSlug);
        $scope = $preset?->scopeRules() ?? [];

        return match (strtolower(trim($domain))) {
            'divisions', 'sections' => $this->resolveOrBuildManifest($preset, 'mows_divisions_assignments_export.json', fn (): array => $this->buildDivisionsManifest($scope)),
            'insignia', 'ranks' => $this->resolveOrBuildManifest($preset, 'mows_insignia_export.json', fn (): array => $this->buildInsigniaManifest($scope)),
            'distinctions', 'awards' => $this->resolveOrBuildManifest($preset, 'mows_distinctions_export.json', fn (): array => $this->buildDistinctionsManifest($scope)),
            'lineages', 'species' => $this->resolveOrBuildManifest($preset, 'mows_lineages_export.json', fn (): array => $this->buildLineagesManifest($scope)),
            'chronological_engines', 'time_systems' => $this->resolveOrBuildManifest($preset, 'mows_chronological_engines_export.json', fn (): array => $this->buildChronologicalEnginesManifest($scope)),
            'metadata', 'forms' => $this->resolveOrBuildManifest($preset, 'mows_metadata_export.json', fn (): array => $this->buildMetadataManifest($scope)),
            'configurations', 'settings' => $this->resolveOrBuildManifest($preset, 'mows_configurations_export.json', fn (): array => $this->buildConfigurationsManifest($scope)),
            'lexicon_overrides', 'lexicon' => $this->resolveOrBuildManifest($preset, 'mows_lexicon_overrides_export.json', fn (): array => $this->buildLexiconOverridesManifest($scope)),
            'conlangs', 'dialects' => $this->resolveOrBuildManifest($preset, 'mows_conlangs_export.json', fn (): array => $this->buildConlangsManifest($scope)),
            'codex', 'wiki' => $this->resolveOrBuildManifest($preset, 'mows_codex_export.json', fn (): array => $this->buildCodexManifest($scope)),
            'schematics', 'msd' => $this->resolveOrBuildManifest($preset, 'schematic_atlases.json', fn (): array => $this->buildSchematicsManifest($scope)),
            'credits' => $this->resolveOrBuildManifest($preset, 'portrait_credits.json', fn (): array => $this->buildCreditsManifest($scope)),
            default => throw new Exception("Unsupported export manifest domain: {$domain}"),
        };
    }

    /**
     * Compile a complete Starter-Pack Compendium .zip archive and return its absolute path on disk.
     */
    public function buildStarterPackZip(string $presetSlug = 'blank', ?string $skinDirectory = null): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new Exception('PHP ZipArchive extension is required to build starter-pack compendiums.');
        }

        $normalisedSlug = $this->normaliseSlug($presetSlug);
        $preset = $this->resolvePreset($normalisedSlug);
        $scope = $preset?->scopeRules() ?? [];

        $activeSkinDir = $this->resolveSkinDirectory($skinDirectory, $preset);

        $exportDir = storage_path('app/public/compendiums');
        if (! is_dir($exportDir)) {
            @mkdir($exportDir, 0755, true);
        }

        $zipFilename = sprintf('mows_compendium_%s_%s.zip', $normalisedSlug, now()->format('Ymd_His'));
        $zipPath = $exportDir.DIRECTORY_SEPARATOR.$zipFilename;

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception("Unable to create compendium archive at {$zipPath}.");
        }

        // 1. Generate and embed all 12 JSON seed manifests inside storage/app/seeds/
        $seedPayloads = [
            'mows_divisions_assignments_export.json' => $this->resolveOrBuildManifest($preset, 'mows_divisions_assignments_export.json', fn (): array => $this->buildDivisionsManifest($scope)),
            'mows_insignia_export.json' => $this->resolveOrBuildManifest($preset, 'mows_insignia_export.json', fn (): array => $this->buildInsigniaManifest($scope)),
            'mows_distinctions_export.json' => $this->resolveOrBuildManifest($preset, 'mows_distinctions_export.json', fn (): array => $this->buildDistinctionsManifest($scope)),
            'mows_lineages_export.json' => $this->resolveOrBuildManifest($preset, 'mows_lineages_export.json', fn (): array => $this->buildLineagesManifest($scope)),
            'mows_chronological_engines_export.json' => $this->resolveOrBuildManifest($preset, 'mows_chronological_engines_export.json', fn (): array => $this->buildChronologicalEnginesManifest($scope)),
            'mows_metadata_export.json' => $this->resolveOrBuildManifest($preset, 'mows_metadata_export.json', fn (): array => $this->buildMetadataManifest($scope)),
            'mows_configurations_export.json' => $this->resolveOrBuildManifest($preset, 'mows_configurations_export.json', fn (): array => $this->buildConfigurationsManifest($scope)),
            'mows_lexicon_overrides_export.json' => $this->resolveOrBuildManifest($preset, 'mows_lexicon_overrides_export.json', fn (): array => $this->buildLexiconOverridesManifest($scope)),
            'mows_conlangs_export.json' => $this->resolveOrBuildManifest($preset, 'mows_conlangs_export.json', fn (): array => $this->buildConlangsManifest($scope)),
            'mows_codex_export.json' => $this->resolveOrBuildManifest($preset, 'mows_codex_export.json', fn (): array => $this->buildCodexManifest($scope)),
            'schematic_atlases.json' => $this->resolveOrBuildManifest($preset, 'schematic_atlases.json', fn (): array => $this->buildSchematicsManifest($scope)),
            'portrait_credits.json' => $this->resolveOrBuildManifest($preset, 'portrait_credits.json', fn (): array => $this->buildCreditsManifest($scope)),
        ];

        foreach ($seedPayloads as $filename => $payload) {
            $zip->addFromString(
                'storage/app/seeds/'.$filename,
                (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            );
        }

        // 2. Bundle the selected Thematic Binding skin folder (/public/skins/{skin}/)
        $skinFullPath = public_path('skins/'.$activeSkinDir);
        if (is_dir($skinFullPath)) {
            $this->addDirectoryToZip($zip, $skinFullPath, 'public/skins/'.$activeSkinDir);
        }

        // 3. Selectively bundle .woff2 fonts + matching scoped public/fonts/fonts.json
        $bundledFontFiles = $this->bundleSelectiveFonts($zip, $preset);

        // 4. Selectively bundle scoped insignia, distinction, and lineage image assets
        $bundledAssetPaths = $this->bundleSelectiveAssets($zip, $preset);

        // 5. Write root mows_manifest.json
        $rootManifest = [
            'engine' => 'MOWS Engine',
            'version' => (string) config('app.version', '1.0.0'),
            'preset' => $normalisedSlug,
            'display_name' => $preset?->display_name ?? Str::title(str_replace('_', ' ', $normalisedSlug)),
            'genre_family' => $preset?->genre_family,
            'faction_era_tag' => $preset?->faction_era_tag,
            'directory_name' => $activeSkinDir,
            'built_at' => now()->toIso8601String(),
            'seeds' => array_keys($seedPayloads),
            'bundled_fonts' => $bundledFontFiles,
            'bundled_asset_paths' => $bundledAssetPaths,
        ];

        $zip->addFromString(
            'mows_manifest.json',
            (string) json_encode($rootManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        $zip->close();

        return $zipPath;
    }

    /**
     * Resolve a CompendiumPreset model by slug, returning null cleanly if the table does not exist or has no match.
     */
    protected function resolvePreset(?string $presetSlug): ?CompendiumPreset
    {
        if ($presetSlug === null || trim($presetSlug) === '') {
            return null;
        }

        try {
            if (! Schema::hasTable('compendium_presets')) {
                return null;
            }

            return CompendiumPreset::where('preset_slug', $this->normaliseSlug($presetSlug))->first();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Resolve the skin folder to bundle: explicit override -> preset target_skin -> global default -> 'default'.
     */
    protected function resolveSkinDirectory(?string $skinDirectory, ?CompendiumPreset $preset): string
    {
        if ($skinDirectory !== null && trim($skinDirectory) !== '') {
            return basename(trim($skinDirectory));
        }

        if ($preset !== null && trim((string) $preset->target_skin) !== '') {
            return basename(trim((string) $preset->target_skin));
        }

        return basename((string) (
            ThematicBinding::where('is_global_default', true)->value('directory_name') ?? 'default'
        ));
    }

    /**
     * Prefer a curated per-preset JSON seed override on disk if present; otherwise build dynamically from the database.
     *
     * @param  callable(): array<string, mixed>  $builder
     * @return array<string, mixed>
     */
    protected function resolveOrBuildManifest(?CompendiumPreset $preset, string $filename, callable $builder): array
    {
        if ($preset !== null) {
            $overridePath = storage_path('app/seeds/presets/'.$preset->preset_slug.'/'.$filename);
            if (is_file($overridePath)) {
                $decoded = json_decode((string) file_get_contents($overridePath), true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return $builder();
    }

    /**
     * Build the Divisions & Assignments export manifest.
     *
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function buildDivisionsManifest(array $scope = []): array
    {
        $catalogueQuery = DivisionCatalogue::query();
        $divisionQuery = Division::with('assignments')->orderBy('division_sort_order');

        if (! empty($scope['division_catalogue_ids']) && is_array($scope['division_catalogue_ids'])) {
            $ids = array_map('intval', $scope['division_catalogue_ids']);
            $catalogueQuery->whereIn('id', $ids);
            $divisionQuery->whereIn('division_catalogue_id', $ids);
        } elseif (! empty($scope['division_catalogue_titles']) && is_array($scope['division_catalogue_titles'])) {
            $titles = array_values(array_filter(array_map('strval', $scope['division_catalogue_titles'])));
            $catalogueQuery->whereIn('catalogue_title', $titles);
            $matchedIds = (clone $catalogueQuery)->pluck('id')->all();
            $divisionQuery->whereIn('division_catalogue_id', $matchedIds);
        }

        return [
            'domain' => 'divisions_and_assignments',
            'exported_at' => now()->toIso8601String(),
            'catalogues' => $catalogueQuery->orderBy('catalogue_title')->get()->toArray(),
            'divisions' => $divisionQuery->get()->toArray(),
        ];
    }

    /**
     * Build the Insignia Catalogues export manifest.
     *
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function buildInsigniaManifest(array $scope = []): array
    {
        $query = InsigniaCatalogue::with(['insignia' => static fn ($q) => $q->orderBy('insignia_sort_order')])
            ->orderBy('catalogue_title');

        if (! empty($scope['insignia_catalogue_ids']) && is_array($scope['insignia_catalogue_ids'])) {
            $query->whereIn('id', array_map('intval', $scope['insignia_catalogue_ids']));
        } elseif (! empty($scope['insignia_catalogue_titles']) && is_array($scope['insignia_catalogue_titles'])) {
            $query->whereIn('catalogue_title', array_values(array_filter(array_map('strval', $scope['insignia_catalogue_titles']))));
        }

        return [
            'domain' => 'insignia',
            'exported_at' => now()->toIso8601String(),
            'catalogues' => $query->get()->toArray(),
        ];
    }

    /**
     * Build the Distinctions export manifest.
     *
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function buildDistinctionsManifest(array $scope = []): array
    {
        $catalogueQuery = DistinctionCatalogue::query()->orderBy('catalogue_title');
        $distinctionQuery = Distinction::query()->orderBy('distinction_title');

        if (! empty($scope['distinction_catalogue_ids']) && is_array($scope['distinction_catalogue_ids'])) {
            $ids = array_map('intval', $scope['distinction_catalogue_ids']);
            $catalogueQuery->whereIn('id', $ids);
            $distinctionQuery->whereIn('distinction_catalogue_id', $ids);
        } elseif (! empty($scope['distinction_catalogue_titles']) && is_array($scope['distinction_catalogue_titles'])) {
            $titles = array_values(array_filter(array_map('strval', $scope['distinction_catalogue_titles'])));
            $catalogueQuery->whereIn('catalogue_title', $titles);
            $matchedIds = (clone $catalogueQuery)->pluck('id')->all();
            $distinctionQuery->whereIn('distinction_catalogue_id', $matchedIds);
        }

        return [
            'domain' => 'distinctions',
            'exported_at' => now()->toIso8601String(),
            'catalogues' => $catalogueQuery->get()->toArray(),
            'distinctions' => $distinctionQuery->get()->toArray(),
        ];
    }

    /**
     * Build the Lineage Catalogues export manifest.
     *
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function buildLineagesManifest(array $scope = []): array
    {
        $query = LineageCatalogue::query()->orderBy('lineage_title');

        if (! empty($scope['lineage_titles']) && is_array($scope['lineage_titles'])) {
            $query->whereIn('lineage_title', array_values(array_filter(array_map('strval', $scope['lineage_titles']))));
        }

        return [
            'domain' => 'lineage_catalogues',
            'exported_at' => now()->toIso8601String(),
            'lineages' => $query->get()->toArray(),
        ];
    }

    /**
     * Build the Chronological Engines export manifest.
     *
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function buildChronologicalEnginesManifest(array $scope = []): array
    {
        $query = ChronologicalEngine::query()->orderBy('engine_title');

        if (! empty($scope['chronological_engine_ids']) && is_array($scope['chronological_engine_ids'])) {
            $query->whereIn('id', array_map('intval', $scope['chronological_engine_ids']));
        } elseif (! empty($scope['chronological_engine_titles']) && is_array($scope['chronological_engine_titles'])) {
            $query->whereIn('engine_title', array_values(array_filter(array_map('strval', $scope['chronological_engine_titles']))));
        }

        return [
            'domain' => 'chronological_engines',
            'exported_at' => now()->toIso8601String(),
            'engines' => $query->get()->toArray(),
        ];
    }

    /**
     * Build the Metadata fields export manifest.
     *
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function buildMetadataManifest(array $scope = []): array
    {
        $query = Metadata::query()
            ->orderBy('meta_mode')
            ->orderBy('metadata_sort_order');

        if (! empty($scope['metadata_modes']) && is_array($scope['metadata_modes'])) {
            $query->whereIn('meta_mode', array_values(array_filter(array_map('strval', $scope['metadata_modes']))));
        }

        return [
            'domain' => 'metadata',
            'exported_at' => now()->toIso8601String(),
            'fields' => $query->get()->toArray(),
        ];
    }

    /**
     * Build the allowlisted Configurations & Comms Templates export manifest.
     *
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function buildConfigurationsManifest(array $scope = []): array
    {
        $allowedTokens = $this->safeConfigurationTokens;

        if (! empty($scope['configuration_tokens']) && is_array($scope['configuration_tokens'])) {
            $requested = array_values(array_filter(array_map('strval', $scope['configuration_tokens'])));
            // Strictly intersect with the safe allowlist so credentials and secrets can never be exported
            $allowedTokens = array_values(array_intersect($allowedTokens, $requested));
        }

        $query = Configuration::query()->where(function ($q) use ($allowedTokens): void {
            if (! empty($allowedTokens)) {
                $q->whereIn('configuration_token', $allowedTokens);
            }

            foreach ($this->safeConfigurationPrefixes as $prefix) {
                $q->orWhere('configuration_token', 'like', $prefix.'%');
            }
        });

        $configurations = $query->orderBy('configuration_token')
            ->pluck('configuration_payload', 'configuration_token')
            ->map(static function ($raw) {
                if (is_string($raw) && (str_starts_with(trim($raw), '{') || str_starts_with(trim($raw), '['))) {
                    $decoded = json_decode($raw, true);

                    return json_last_error() === JSON_ERROR_NONE ? $decoded : $raw;
                }

                return $raw;
            })
            ->toArray();

        return [
            'domain' => 'configurations_and_comms_templates',
            'exported_at' => now()->toIso8601String(),
            'configurations' => $configurations,
        ];
    }

    /**
     * Build the Lexicon Overrides export manifest.
     *
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function buildLexiconOverridesManifest(array $scope = []): array
    {
        $query = LexiconCodex::query()
            ->where('prefix_group_title', 'not like', 'dialect_vocab%')
            ->orderBy('prefix_group_title')
            ->orderBy('group_title')
            ->orderBy('semantic_token');

        if (! empty($scope['lexicon_override_tokens']) && is_array($scope['lexicon_override_tokens'])) {
            $query->whereIn('semantic_token', array_values(array_filter(array_map('strval', $scope['lexicon_override_tokens']))));
        } elseif (! empty($scope['lexicon_override_groups']) && is_array($scope['lexicon_override_groups'])) {
            $query->whereIn('group_title', array_values(array_filter(array_map('strval', $scope['lexicon_override_groups']))));
        }

        return [
            'domain' => 'lexicon_overrides',
            'exported_at' => now()->toIso8601String(),
            'overrides' => $query->get()->toArray(),
        ];
    }

    /**
     * Build the Conlang Profiles & Dialect Vocabulary export manifest.
     *
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function buildConlangsManifest(array $scope = []): array
    {
        $locales = ! empty($scope['conlang_locales']) && is_array($scope['conlang_locales'])
            ? array_values(array_filter(array_map(static fn ($l): string => strtolower(trim((string) $l)), $scope['conlang_locales'])))
            : [];

        $profileQuery = Configuration::where('configuration_token', 'like', 'conlang_profile_%');
        if (! empty($locales)) {
            $profileTokens = array_map(static fn (string $locale): string => 'conlang_profile_'.$locale, $locales);
            $profileQuery->whereIn('configuration_token', $profileTokens);
        }

        $profiles = $profileQuery
            ->pluck('configuration_payload', 'configuration_token')
            ->map(static fn ($raw) => is_string($raw) ? (json_decode($raw, true) ?: $raw) : $raw)
            ->toArray();

        $vocabulary = LexiconCodex::where('prefix_group_title', 'like', 'dialect_vocab%')
            ->get()
            ->filter(static function (LexiconCodex $entry) use ($locales): bool {
                if (empty($locales)) {
                    return true;
                }

                $payloads = is_array($entry->translation_payloads)
                    ? array_change_key_case($entry->translation_payloads, CASE_LOWER)
                    : [];

                foreach ($locales as $locale) {
                    if (! empty($payloads[$locale])) {
                        return true;
                    }
                }

                return false;
            })
            ->values()
            ->toArray();

        return [
            'domain' => 'conlangs_and_dialect_vocab',
            'exported_at' => now()->toIso8601String(),
            'profiles' => $profiles,
            'vocabulary' => $vocabulary,
        ];
    }

    /**
     * Build the Encyclopedia Codex export manifest.
     *
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function buildCodexManifest(array $scope = []): array
    {
        $query = EncyclopediaCodex::query()
            ->orderBy('article_category')
            ->orderBy('article_title');

        if (! empty($scope['codex_categories']) && is_array($scope['codex_categories'])) {
            $query->whereIn('article_category', array_values(array_filter(array_map('strval', $scope['codex_categories']))));
        }

        return [
            'domain' => 'encyclopedia_codex',
            'exported_at' => now()->toIso8601String(),
            'entries' => $query->get()->toArray(),
        ];
    }

    /**
     * Build the Schematic Atlases export manifest from storage/app/public/schematic_atlases.json.
     *
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function buildSchematicsManifest(array $scope = []): array
    {
        $path = storage_path('app/public/schematic_atlases.json');
        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true) ?: [];

        if (! empty($scope['schematic_keys']) && is_array($scope['schematic_keys'])) {
            $allowed = array_flip(array_map('strval', $scope['schematic_keys']));

            return array_intersect_key($data, $allowed);
        }

        return $data;
    }

    /**
     * Build the Portrait Credits export manifest from storage/app/public/portrait_credits.json.
     *
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function buildCreditsManifest(array $scope = []): array
    {
        $path = storage_path('app/public/portrait_credits.json');
        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true) ?: [];

        if (! empty($scope['credit_prefixes']) && is_array($scope['credit_prefixes'])) {
            $prefixes = array_values(array_filter(array_map('strval', $scope['credit_prefixes'])));

            return array_filter($data, static function ($entry, $key) use ($prefixes): bool {
                $haystack = (string) ($entry['uri'] ?? $key);
                foreach ($prefixes as $prefix) {
                    if (str_contains($haystack, $prefix)) {
                        return true;
                    }
                }

                return false;
            }, ARRAY_FILTER_USE_BOTH);
        }

        return $data;
    }

    /**
     * Selectively bundle universal + preset-specific .woff2 fonts and write a matching scoped public/fonts/fonts.json.
     *
     * @return array<int, string>
     */
    protected function bundleSelectiveFonts(ZipArchive $zip, ?CompendiumPreset $preset): array
    {
        $fontsDir = public_path('fonts');
        if (! is_dir($fontsDir)) {
            return [];
        }

        $requestedFonts = array_values(array_unique(array_merge(
            $this->universalFonts,
            $preset?->bundledFonts() ?? []
        )));

        $bundledFiles = [];

        foreach ($requestedFonts as $filename) {
            $safeFilename = basename($filename);
            if (! str_ends_with(strtolower($safeFilename), '.woff2')) {
                continue;
            }

            $fullPath = $fontsDir.DIRECTORY_SEPARATOR.$safeFilename;
            if (is_file($fullPath)) {
                $zip->addFile($fullPath, 'public/fonts/'.$safeFilename);
                $bundledFiles[] = $safeFilename;
            }
        }

        // Build a matching scoped public/fonts/fonts.json so <x-tt-tb> displays only installed fonts
        $scopedFontFamilies = $this->resolveFontFamiliesForFiles($bundledFiles);
        $zip->addFromString(
            'public/fonts/fonts.json',
            (string) json_encode($scopedFontFamilies, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        return $bundledFiles;
    }

    /**
     * Map bundled .woff2 filenames to their canonical font-family names from resources/css/fonts.css.
     *
     * @param  array<int, string>  $bundledFiles
     * @return array<int, string>
     */
    protected function resolveFontFamiliesForFiles(array $bundledFiles): array
    {
        if (empty($bundledFiles)) {
            return [];
        }

        $fileToFamily = [];
        $cssPath = resource_path('css/fonts.css');

        if (is_file($cssPath)) {
            $cssContent = (string) file_get_contents($cssPath);
            if (preg_match_all('/@font-face\s*\{([^}]+)\}/is', $cssContent, $blocks)) {
                foreach ($blocks[1] as $block) {
                    if (
                        preg_match('/font-family:\s*[\'"]([^\'"]+)[\'"]\s*;/i', $block, $famMatch)
                        && preg_match('/url\([\'" ]?[^\'"\)]*\/([^\/\'"\)]+\.woff2)[\'" ]?\)/i', $block, $urlMatch)
                    ) {
                        $fileToFamily[strtolower(basename($urlMatch[1]))] = trim($famMatch[1]);
                    }
                }
            }
        }

        $families = [];
        foreach ($bundledFiles as $file) {
            $lower = strtolower(basename($file));
            if (isset($fileToFamily[$lower])) {
                $families[] = $fileToFamily[$lower];
            } else {
                $stem = preg_replace('/-(regular|bold|italic|bolditalic|bold-italic|medium|black)$/i', '', pathinfo($file, PATHINFO_FILENAME));
                $families[] = Str::title(str_replace(['-', '_'], ' ', (string) $stem));
            }
        }

        $unique = array_values(array_unique(array_filter($families)));
        $pinned = ['Inter', 'Open Dyslexic'];
        $top = array_values(array_intersect($pinned, $unique));
        $rest = array_values(array_diff($unique, $pinned));
        sort($rest, SORT_NATURAL | SORT_FLAG_CASE);

        return array_merge($top, $rest);
    }

    /**
     * Selectively bundle scoped insignia, distinction, and lineage image assets declared in asset_folders_json.
     *
     * @return array<int, string>
     */
    protected function bundleSelectiveAssets(ZipArchive $zip, ?CompendiumPreset $preset): array
    {
        $assetFolders = $preset?->assetFolders() ?? [];
        $bundledPaths = [];

        $allowedBases = [
            'insignia' => 'images/insignia',
            'distinctions' => 'images/distinctions',
            'lineages' => 'images/lineages',
        ];

        foreach ($allowedBases as $domainKey => $publicRelativeBase) {
            $entries = $assetFolders[$domainKey] ?? [];
            if (is_string($entries) && trim($entries) !== '') {
                $entries = [$entries];
            }

            if (! is_array($entries) || empty($entries)) {
                continue;
            }

            $baseFullPath = public_path($publicRelativeBase);
            if (! is_dir($baseFullPath)) {
                continue;
            }

            foreach ($entries as $entry) {
                $cleanEntry = trim(str_replace('\\', '/', (string) $entry), '/');
                if ($cleanEntry === '' || str_contains($cleanEntry, '..')) {
                    continue;
                }

                if ($cleanEntry === '*') {
                    $this->addDirectoryToZip($zip, $baseFullPath, 'public/'.$publicRelativeBase);
                    $bundledPaths[] = 'public/'.$publicRelativeBase;
                    break;
                }

                $targetPath = $baseFullPath.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $cleanEntry);
                $zipTarget = 'public/'.$publicRelativeBase.'/'.$cleanEntry;

                if (is_dir($targetPath)) {
                    $this->addDirectoryToZip($zip, $targetPath, $zipTarget);
                    $bundledPaths[] = $zipTarget;
                } elseif (is_file($targetPath)) {
                    $zip->addFile($targetPath, $zipTarget);
                    $bundledPaths[] = $zipTarget;
                }
            }
        }

        return $bundledPaths;
    }

    /**
     * Recursively add all files from a local directory into the ZipArchive under the given prefix.
     */
    protected function addDirectoryToZip(ZipArchive $zip, string $sourceDir, string $zipPrefix): void
    {
        $files = File::allFiles($sourceDir);
        foreach ($files as $file) {
            $relativePath = str_replace('\\', '/', $file->getRelativePathname());
            $zip->addFile($file->getRealPath(), rtrim($zipPrefix, '/').'/'.$relativePath);
        }
    }

    /**
     * Normalise a preset slug into a safe lowercase alphanumeric/underscore/hyphen token.
     */
    protected function normaliseSlug(string $slug): string
    {
        $cleaned = strtolower(trim($slug));
        $cleaned = (string) preg_replace('/[^a-z0-9_\-]/', '_', $cleaned);

        return $cleaned !== '' ? $cleaned : 'blank';
    }
}
