<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Services\ModuleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

/**
 * Manages CMS Grid Module templates and delegates @ModuleManifest discovery
 * and schema synchronisation to ModuleService.
 */
class ModuleController extends Controller
{
    public function __construct(
        private readonly ModuleService $moduleService
    ) {}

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

        $result = $this->moduleService->syncFromDisk($modulePath);
        $syncedCount = $result['synced_count'];
        $schemaChanges = $result['schema_changes'];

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
            $schemaSummary = ' ('.implode(', ', $parts).')';
        }

        return $this->jsonSuccess(
            lexicon('msg_Module_Synced', "Successfully synchronised {$syncedCount} modules{$schemaSummary}."),
            [
                'modules' => $result['modules'],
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
            $settings['content'] = purify_html($settings['content']);
        }

        $module = Module::create([
            'module_title' => $validated['module_title'],
            'module_token' => $validated['module_token'],
        ]);

        $module->syncAttrs($settings);

        return $this->jsonSuccess(
            lexicon('msg_Module_Created', 'Module template created successfully!'),
            $module->load('attributes')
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
            $settings['content'] = purify_html($settings['content']);
        }

        $module->update([
            'module_title' => $validated['module_title'],
            'module_token' => $validated['module_token'],
        ]);

        $module->syncAttrs($settings);

        return $this->jsonSuccess(
            lexicon('msg_Module_Updated', 'Module template updated successfully!'),
            $module->fresh()?->load('attributes')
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
}
