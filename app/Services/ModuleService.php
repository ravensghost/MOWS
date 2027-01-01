<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\ModuleDataSourceProvider;
use App\Enums\ModuleRenderMode;
use App\Models\BookModule;
use App\Models\Module;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Central Blank Core Site-to-Grid-Module interface.
 *
 * Handles owner-scoped @ModuleManifest discovery, allowlisted drop-in schema
 * synchronisation, two-part access_clearance gating, native JSON $moduleSettings
 * merging, PackBridgeService moduleHydrators execution, and safe missing-view skipping.
 */
class ModuleService
{
    /**
     * Legacy module token aliases mapped to their canonical Digital Library tokens.
     *
     * @var array<string, string>
     */
    public const MODULE_ALIASES = [
        'news' => 'bulletins',
        'posts' => 'folio',
        'folios' => 'folio',
        'roster' => 'personae_table',
        'user_drafts' => 'user_folio_drafts',
        'awards' => 'distinctions',
        'service_records' => 'chronological_registers',
        'character_demographics' => 'persona_metadata_summary',
        'character_biography' => 'persona_biography',
        'character_avatar' => 'persona_portrait',
    ];

    /**
     * Synchronise @ModuleManifest declarations across owner-scoped module
     * directories and execute allowlisted drop-in schema changes safely.
     *
     * @return array{
     *     synced_count: int,
     *     modules: array<string, array<string, mixed>>,
     *     schema_changes: array{tables_created: array<int, string>, columns_added: array<int, string>}
     * }
     */
    public function syncFromDisk(?string $basePath = null): array
    {
        $modulePath = $basePath ?? resource_path('views/modules');

        if (! File::exists($modulePath)) {
            return [
                'synced_count' => 0,
                'modules' => [],
                'schema_changes' => [
                    'tables_created' => [],
                    'columns_added' => [],
                ],
            ];
        }

        $moduleFiles = $this->collectScannableModuleFiles($modulePath);
        $discoveredModules = [];
        $syncedCount = 0;
        $schemaChanges = [
            'tables_created' => [],
            'columns_added' => [],
        ];

        $pendingSchemas = [];

        DB::transaction(function () use ($moduleFiles, &$discoveredModules, &$syncedCount, &$pendingSchemas): void {
            foreach ($moduleFiles as $file) {
                $content = File::get($file->getRealPath());

                // Support both canonical @ModuleManifest and legacy @WidgetManifest
                if (! preg_match('/@(?:Module|Widget)Manifest\s*\(?\s*(\{.*?\})\s*\)?\s*--\}/s', $content, $matches)) {
                    continue;
                }

                $manifest = json_decode(trim($matches[1]), true);
                if (json_last_error() !== JSON_ERROR_NONE || ! is_array($manifest)) {
                    continue;
                }

                $moduleToken = str_replace('.blade.php', '', $file->getFilename());
                $discoveredModules[$moduleToken] = $manifest;

                $defaultSettings = [];
                if (isset($manifest['fields']) && is_array($manifest['fields'])) {
                    foreach ($manifest['fields'] as $key => $field) {
                        if (is_array($field) && array_key_exists('default', $field)) {
                            $defaultSettings[$key] = $field['default'];
                        }
                    }
                }

                Module::updateOrCreate(
                    ['module_token' => $moduleToken],
                    [
                        'module_title' => $manifest['module_title']
                            ?? $manifest['name']
                            ?? Str::title(str_replace('_', ' ', $moduleToken)),
                        'default_settings' => $defaultSettings,
                    ]
                );

                if (isset($manifest['schema']) && is_array($manifest['schema'])) {
                    $pendingSchemas[] = $manifest['schema'];
                }

                $syncedCount++;
            }
        });

        // Execute declared drop-in DDL outside the transaction so MySQL implicit commits never invalidate savepoints.
        foreach ($pendingSchemas as $schema) {
            $this->syncModuleSchema($schema, $schemaChanges);
        }

        Cache::forever(Module::CACHE_KEY, $discoveredModules);

        return [
            'synced_count' => $syncedCount,
            'modules' => $discoveredModules,
            'schema_changes' => $schemaChanges,
        ];
    }

    /**
     * Resolve a Book-attached Module for rendering inside <x-grid-wrapper>,
     * enforcing two-part access clearance, view existence, merged JSON settings,
     * and PackBridgeService module hydration.
     *
     * @return array{view: string, settings: array<string, mixed>, hydrated: array<string, mixed>}|null
     */
    public function resolveForRender(object $module): ?array
    {
        if (! $this->canViewModule($module)) {
            return null;
        }

        $defaultSettings = $module instanceof Module
            ? ($module->default_settings ? $module->default_settings->getArrayCopy() : [])
            : $this->decodeSettings($module->module_default_settings ?? $module->default_settings ?? []);

        $pivot = $module->pivot ?? null;
        $bookConfig = $pivot instanceof BookModule
            ? $pivot->configAttributesArray()
            : $this->decodeSettings($pivot->book_config ?? $pivot->settings ?? []);

        $mergedSettings = array_merge($defaultSettings, $bookConfig);
        $canonicalToken = self::MODULE_ALIASES[(string) $module->module_token] ?? (string) $module->module_token;

        $isDeclarative = ($module instanceof Module && $module->render_mode === ModuleRenderMode::Declarative)
            || ($mergedSettings['render_mode'] ?? null) === ModuleRenderMode::Declarative->value;

        // Lightweight Declarative Module Runtime Renderer (zero raw PHP/HTML)
        if ($isDeclarative) {
            $blueprint = $this->loadDeclarativeBlueprint($canonicalToken);
            if ($blueprint === null) {
                return null;
            }

            $requiredPack = isset($blueprint['pack_slug']) ? strtolower(trim((string) $blueprint['pack_slug'])) : '';
            if ($requiredPack !== '' && ! app(PackBridgeService::class)->isFeatureEnabled($requiredPack)) {
                return null;
            }

            $dataSourceRecords = $this->resolveDeclarativeDataSource($blueprint, $mergedSettings);

            return [
                'view' => 'modules.core._declarative_renderer',
                'settings' => $mergedSettings,
                'hydrated' => [
                    'blueprint' => $blueprint,
                    'records' => $dataSourceRecords,
                ],
            ];
        }

        $viewName = $this->resolveViewName((string) $module->module_token);
        if ($viewName === null) {
            return null;
        }

        $hydrated = app(PackBridgeService::class)->hydrateModule($canonicalToken, $mergedSettings, $module);

        return [
            'view' => $viewName,
            'settings' => $mergedSettings,
            'hydrated' => $hydrated,
        ];
    }

    /**
     * Evaluate two-part Module Access Clearance (`access_clearance: public|guest|auth`
     * + optional Spatie `required_permission`), supporting both BookModule models and mocks.
     */
    public function canViewModule(object $module): bool
    {
        $pivot = $module->pivot ?? null;

        if ($pivot instanceof BookModule) {
            $audience = $pivot->access_clearance;
            $requiredPermission = (string) ($pivot->required_permission ?? '');
        } else {
            $rawClearance = trim((string) ($pivot->access_clearance ?? ''));
            $rawPermission = trim((string) ($pivot->required_permission ?? ''));
            $lowerClearance = strtolower($rawClearance);

            if ($rawClearance === '') {
                $audience = 'public';
                $requiredPermission = $rawPermission;
            } elseif (in_array($lowerClearance, ['public', 'guest', 'auth'], true)) {
                $audience = $lowerClearance;
                $requiredPermission = $rawPermission;
            } else {
                // Legacy permission string directly in access_clearance (e.g. unit/feature mocks)
                $audience = 'auth';
                $requiredPermission = $rawClearance;
            }
        }

        $isAuthed = auth()->check();

        if ($audience === 'guest') {
            return ! $isAuthed;
        }

        if ($audience === 'auth') {
            if (! $isAuthed) {
                return false;
            }

            return $requiredPermission === '' || (bool) auth()->user()?->can($requiredPermission);
        }

        // 'public' audience (still honours an explicit required_permission if set)
        if ($requiredPermission !== '') {
            return $isAuthed && (bool) auth()->user()?->can($requiredPermission);
        }

        return true;
    }

    /**
     * Resolve a module token (or legacy alias) to its Blade view name across
     * owner-scoped folders (`core/`, `custom/`) with a flat-folder fallback.
     */
    public function resolveViewName(string $moduleToken): ?string
    {
        $canonicalToken = self::MODULE_ALIASES[$moduleToken] ?? $moduleToken;

        $candidates = [
            'modules.core.'.$canonicalToken,
            'modules.custom.'.$canonicalToken,
        ];

        $packBridge = app(PackBridgeService::class);
        foreach ($packBridge->cachedInstalledPacks() as $pack) {
            $slug = strtolower(trim((string) ($pack['pack_slug'] ?? '')));
            if ($slug !== '' && $packBridge->isFeatureEnabled($slug)) {
                $candidates[] = 'modules.'.$slug.'.'.$canonicalToken;
            }
        }

        $candidates[] = 'modules.'.$canonicalToken;

        foreach ($candidates as $viewName) {
            if (view()->exists($viewName)) {
                return $viewName;
            }
        }

        return null;
    }

    /**
     * Safely unwrap single- or double-encoded JSON settings into a plain PHP array.
     *
     * @return array<string, mixed>
     */
    public function decodeSettings(mixed $raw): array
    {
        $value = $raw;

        while (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return [];
            }
            $value = $decoded;
        }

        return is_array($value) ? $value : [];
    }

    /**
     * Collect scannable module Blade files from `core/`, `custom/`, and the
     * legacy flat `modules/` root (excluding inactive package subfolders).
     *
     * @return array<int, SplFileInfo>
     */
    protected function collectScannableModuleFiles(string $basePath): array
    {
        $files = [];
        $scanDirectories = [
            $basePath.DIRECTORY_SEPARATOR.'core',
            $basePath.DIRECTORY_SEPARATOR.'custom',
            $basePath,
        ];

        $packBridge = app(PackBridgeService::class);
        foreach ($packBridge->cachedInstalledPacks() as $pack) {
            $slug = strtolower(trim((string) ($pack['pack_slug'] ?? '')));
            if ($slug !== '' && $packBridge->isFeatureEnabled($slug)) {
                $scanDirectories[] = $basePath.DIRECTORY_SEPARATOR.$slug;
            }
        }

        foreach ($scanDirectories as $directory) {
            if (! is_dir($directory)) {
                continue;
            }

            foreach (File::files($directory) as $file) {
                if (str_ends_with($file->getFilename(), '.blade.php')) {
                    $files[] = $file;
                }
            }
        }

        return $files;
    }

    /**
     * Evaluate a module's schema declaration and execute Schema::create() or Schema::table() safely.
     *
     * @param  array<string, mixed>  $schema
     * @param  array{tables_created: array<int, string>, columns_added: array<int, string>}  $schemaChanges
     */
    protected function syncModuleSchema(array $schema, array &$schemaChanges): void
    {
        if (! empty($schema['tables']) && is_array($schema['tables'])) {
            foreach ($schema['tables'] as $tableName => $tableSpec) {
                if (! is_string($tableName) || ! $this->isValidIdentifier($tableName) || ! is_array($tableSpec)) {
                    continue;
                }

                if (! Schema::hasTable($tableName)) {
                    Schema::create($tableName, function (Blueprint $table) use ($tableSpec): void {
                        $table->id();

                        $columns = $tableSpec['columns'] ?? [];
                        if (is_array($columns)) {
                            foreach ($columns as $colName => $colSpec) {
                                if (is_string($colName) && $this->isValidIdentifier($colName) && is_array($colSpec)) {
                                    $this->applyColumnDefinition($table, $colName, $colSpec);
                                }
                            }
                        }

                        if (($tableSpec['timestamps'] ?? true) === true) {
                            $table->timestamps();
                        }
                    });

                    $schemaChanges['tables_created'][] = $tableName;
                } else {
                    $columns = $tableSpec['columns'] ?? [];
                    if (is_array($columns)) {
                        $this->syncTableColumns($tableName, $columns, $schemaChanges);
                    }
                }
            }
        }

        if (! empty($schema['alter']) && is_array($schema['alter'])) {
            foreach ($schema['alter'] as $tableName => $columns) {
                if (! is_string($tableName) || ! $this->isValidIdentifier($tableName) || ! is_array($columns)) {
                    continue;
                }

                if (Schema::hasTable($tableName)) {
                    $this->syncTableColumns($tableName, $columns, $schemaChanges);
                }
            }
        }
    }

    /**
     * Add missing columns to an existing table via Schema::table().
     *
     * @param  array<string, mixed>  $columns
     * @param  array{tables_created: array<int, string>, columns_added: array<int, string>}  $schemaChanges
     */
    protected function syncTableColumns(string $tableName, array $columns, array &$schemaChanges): void
    {
        $missingColumns = [];

        foreach ($columns as $colName => $colSpec) {
            if (
                is_string($colName)
                && $this->isValidIdentifier($colName)
                && is_array($colSpec)
                && ! Schema::hasColumn($tableName, $colName)
            ) {
                $missingColumns[$colName] = $colSpec;
            }
        }

        if (! empty($missingColumns)) {
            Schema::table($tableName, function (Blueprint $table) use ($missingColumns): void {
                foreach ($missingColumns as $colName => $colSpec) {
                    $this->applyColumnDefinition($table, $colName, $colSpec);
                }
            });

            foreach (array_keys($missingColumns) as $colName) {
                $schemaChanges['columns_added'][] = "{$tableName}.{$colName}";
            }
        }
    }

    /**
     * Map a declarative column specification onto Laravel's Blueprint builder using a strict allowlist.
     *
     * @param  array<string, mixed>  $colSpec
     */
    protected function applyColumnDefinition(Blueprint $table, string $colName, array $colSpec): void
    {
        $type = strtolower((string) ($colSpec['type'] ?? 'string'));

        $column = match ($type) {
            'string' => $table->string($colName, (int) ($colSpec['length'] ?? 255)),
            'text' => $table->text($colName),
            'longtext' => $table->longText($colName),
            'integer', 'int' => $table->integer($colName),
            'unsignedbiginteger', 'foreignid' => $table->unsignedBigInteger($colName),
            'boolean', 'bool' => $table->boolean($colName),
            'json' => $table->json($colName),
            'timestamp' => $table->timestamp($colName),
            'date' => $table->date($colName),
            'decimal' => $table->decimal(
                $colName,
                (int) ($colSpec['precision'] ?? 8),
                (int) ($colSpec['scale'] ?? 2)
            ),
            default => $table->string($colName),
        };

        if (! empty($colSpec['nullable'])) {
            $column->nullable();
        }

        if (array_key_exists('default', $colSpec)) {
            $column->default($colSpec['default']);
        }

        if (! empty($colSpec['unique'])) {
            $column->unique();
        }

        if (! empty($colSpec['index'])) {
            $column->index();
        }
    }

    /**
     * Load and cache a schema-validated declarative module blueprint from
     * `storage/app/module_blueprints/{token}.json` as a plain PHP array.
     *
     * @return array<string, mixed>|null
     */
    public function loadDeclarativeBlueprint(string $moduleToken): ?array
    {
        $safeToken = strtolower(trim($moduleToken));
        if ($safeToken === '' || preg_match('/^[a-z0-9_]+$/', $safeToken) !== 1) {
            return null;
        }

        $cacheKey = 'module_blueprint_'.$safeToken;

        $cached = Cache::rememberForever($cacheKey, static function () use ($safeToken): ?array {
            $path = storage_path('app/module_blueprints/'.$safeToken.'.json');
            if (! is_file($path)) {
                return null;
            }

            $decoded = json_decode((string) File::get($path), true);
            if (! is_array($decoded) || ! is_array($decoded['blocks'] ?? null)) {
                return null;
            }

            return $decoded;
        });

        return is_array($cached) ? $cached : null;
    }

    /**
     * Resolve whitelisted read-only records for a declarative blueprint via
     * PackBridgeService::getProviders('ModuleDataSourceProvider').
     *
     * @param  array<string, mixed>  $blueprint
     * @param  array<string, mixed>  $settings
     * @return list<array<string, mixed>>
     */
    protected function resolveDeclarativeDataSource(array $blueprint, array $settings): array
    {
        $sourceKey = trim((string) ($blueprint['data_source'] ?? ''));
        if ($sourceKey === '') {
            return [];
        }

        $user = auth()->user();

        foreach (app(PackBridgeService::class)->getProviders('ModuleDataSourceProvider') as $provider) {
            if ($provider instanceof ModuleDataSourceProvider && $provider->sourceKey() === $sourceKey) {
                $rows = $provider->resolveData([
                    'settings' => $settings,
                    'user' => $user,
                ]);

                return array_values($rows);
            }

            if (method_exists($provider, 'supportsDataSource') && method_exists($provider, 'fetchDataSource')) {
                if ($provider->supportsDataSource($sourceKey)) {
                    $rows = $provider->fetchDataSource($sourceKey, $settings, $user);

                    return is_array($rows) ? array_values($rows) : [];
                }
            }
        }

        return [];
    }

    /**
     * Validate SQL table and column identifiers against a strict alphanumeric/underscore pattern.
     */
    public function isValidIdentifier(string $identifier): bool
    {
        return (bool) preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,62}$/', $identifier);
    }
}
