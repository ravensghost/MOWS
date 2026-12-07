<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Module;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Stevebauman\Purify\Facades\Purify;

class ModuleController extends Controller
{
    /**
     * Synchronise module manifests and execute declared schema migrations safely.
     */
    public function sync(): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'manage_thematic_bindings', 'manage_themes', 'access_admin'],
            'msg_Module_Unauthorised',
            'Unauthorised access to Module Management.'
        );

        $modulePath = resource_path('views/modules');

        if (! File::exists($modulePath)) {
            return $this->jsonError(
                lexicon('msg_Module_DirectoryNotFound', 'Module directory not found.'),
                404
            );
        }

        $moduleFiles = File::files($modulePath);
        $discoveredModules = [];
        $syncedCount = 0;
        $schemaChanges = [
            'tables_created' => [],
            'columns_added' => [],
        ];

        DB::transaction(function () use ($moduleFiles, &$discoveredModules, &$syncedCount, &$schemaChanges): void {
            foreach ($moduleFiles as $file) {
                $content = File::get($file);

                // Support both canonical @ModuleManifest and legacy @WidgetManifest (with or without outer parentheses)
                if (preg_match('/@(?:Module|Widget)Manifest\s*\(?\s*(\{.*?\})\s*\)?\s*--\}\}/s', $content, $matches)) {
                    $manifest = json_decode(trim($matches[1]), true);

                    if (json_last_error() === JSON_ERROR_NONE && is_array($manifest)) {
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
                                'module_default_settings' => $defaultSettings,
                            ]
                        );

                        if (isset($manifest['schema']) && is_array($manifest['schema'])) {
                            $this->syncModuleSchema($manifest['schema'], $schemaChanges);
                        }

                        $syncedCount++;
                    }
                }
            }
        });

        Cache::forever('mows_widget_manifest', $discoveredModules);

        $schemaSummary = '';
        $tablesCount = count($schemaChanges['tables_created']);
        $columnsCount = count($schemaChanges['columns_added']);

        if ($tablesCount > 0 || $columnsCount > 0) {
            $parts = [];
            if ($tablesCount > 0) {
                $parts[] = "{$tablesCount} table(s) created";
            }
            if ($columnsCount > 0) {
                $parts[] = "{$columnsCount} column(s) added";
            }
            $schemaSummary = ' (' . implode(', ', $parts) . ')';
        }

        return $this->jsonSuccess(
            lexicon('msg_Module_Synced', "Successfully synchronised {$syncedCount} modules{$schemaSummary}."),
            [
                'modules' => $discoveredModules,
                'schema_changes' => $schemaChanges,
            ]
        );
    }

    /**
     * Store a newly created module template in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'manage_thematic_bindings', 'manage_themes', 'access_admin'],
            'msg_Module_Unauthorised',
            'Unauthorised access to Module Management.'
        );

        $validated = $request->validate([
            'module_title' => 'required|string|max:255',
            'module_token' => 'required|string|max:255|unique:modules,module_token',
            'module_default_settings' => 'nullable|array',
        ]);

        $settings = (array) ($validated['module_default_settings'] ?? []);

        if (isset($settings['content']) && is_string($settings['content'])) {
            $settings['content'] = Purify::clean($settings['content']);
        }

        $module = Module::create([
            'module_title' => $validated['module_title'],
            'module_token' => $validated['module_token'],
            'module_default_settings' => $settings,
        ]);

        return $this->jsonSuccess(
            lexicon('msg_Module_Created', 'Module template created successfully!'),
            $module
        );
    }

    /**
     * Update the specified module template in storage.
     */
    public function update(Request $request, int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'manage_thematic_bindings', 'manage_themes', 'access_admin'],
            'msg_Module_Unauthorised',
            'Unauthorised access to Module Management.'
        );

        $validated = $request->validate([
            'module_title' => 'required|string|max:255',
            'module_token' => [
                'required',
                'string',
                'max:255',
                Rule::unique('modules', 'module_token')->ignore($id),
            ],
            'module_default_settings' => 'nullable|array',
        ]);

        $module = Module::findOrFail($id);
        $settings = (array) ($validated['module_default_settings'] ?? []);

        if (isset($settings['content']) && is_string($settings['content'])) {
            $settings['content'] = Purify::clean($settings['content']);
        }

        $module->update([
            'module_title' => $validated['module_title'],
            'module_token' => $validated['module_token'],
            'module_default_settings' => $settings,
        ]);

        return $this->jsonSuccess(
            lexicon('msg_Module_Updated', 'Module template updated successfully!'),
            $module
        );
    }

    /**
     * Remove the specified module template from storage.
     */
    public function destroy(int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'manage_thematic_bindings', 'manage_themes', 'access_admin'],
            'msg_Module_Unauthorised',
            'Unauthorised access to Module Management.'
        );

        $module = Module::findOrFail($id);
        $model = $module;
        $module->delete();

        return $this->jsonSuccess(
            lexicon('msg_Module_Deleted', 'Module template deleted successfully!'),
            $model
        );
    }

    /**
     * Evaluate a module's schema declaration and execute Schema::create() or Schema::table() safely.
     */
    protected function syncModuleSchema(array $schema, array &$schemaChanges): void
    {
        // 1. Create new tables declared by the module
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
                    // If the table already exists, ensure any newly declared columns are added
                    $columns = $tableSpec['columns'] ?? [];
                    if (is_array($columns)) {
                        $this->syncTableColumns($tableName, $columns, $schemaChanges);
                    }
                }
            }
        }

        // 2. Alter existing tables with additional columns declared by the module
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
     */
    protected function syncTableColumns(string $tableName, array $columns, array &$schemaChanges): void
    {
        $missingColumns = [];

        foreach ($columns as $colName => $colSpec) {
            if (is_string($colName) && $this->isValidIdentifier($colName) && is_array($colSpec) && ! Schema::hasColumn($tableName, $colName)) {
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
     * Validate SQL table and column identifiers against a strict alphanumeric/underscore pattern.
     */
    protected function isValidIdentifier(string $identifier): bool
    {
        return (bool) preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,62}$/', $identifier);
    }
}