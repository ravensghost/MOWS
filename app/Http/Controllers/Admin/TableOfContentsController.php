<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;

class TableOfContentsController extends Controller
{
    public function index(): View
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/table-of-contents');

        $entries = TableOfContent::whereNull('parent_entry_id')
            ->with('children')
            ->orderBy('display_location')
            ->orderBy('group_sort_order')
            ->orderBy('group_title')
            ->orderBy('entry_sort_order')
            ->get();

        $parentOptions = TableOfContent::whereNull('parent_entry_id')
            ->where('display_location', 'primary')
            ->orderBy('translation_code_key')
            ->get();

        $allParameters = TableOfContentParameter::orderBy('parameter_mode')
            ->orderBy('parameter_sort_order')
            ->get();

        $grouped = $allParameters->groupBy('parameter_mode');
        $permissions = Permission::orderBy('name')->get();

        return view('admin.table_of_contents', [
            'systemBook' => $systemBook,
            'entries' => $entries,
            'parentOptions' => $parentOptions,
            'allParameters' => $allParameters,
            'groupOptions' => $grouped->get('group', collect()),
            'locationOptions' => $grouped->get('display_location', collect()),
            'visibilityOptions' => $grouped->get('access_clearance', collect()),
            'permissions' => $permissions,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        $validated = $this->validateEntry($request);
        $entry = TableOfContent::create($validated);

        if (! empty($validated['group_title'])) {
            TableOfContent::where('group_title', $validated['group_title'])
                ->update(['group_sort_order' => $validated['group_sort_order']]);
        }

        $this->forgetCaches('table_of_contents_all_array');

        return $this->jsonSuccess(
            lexicon('msg_TableOfContents_Created', 'Navigation item created successfully.'),
            $entry
        );
    }

    public function update(Request $request, TableOfContent $entry): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        $validated = $this->validateEntry($request);
        $entry->update($validated);

        if (! empty($validated['group_title'])) {
            TableOfContent::where('group_title', $validated['group_title'])
                ->update(['group_sort_order' => $validated['group_sort_order']]);
        }

        $this->forgetCaches('table_of_contents_all_array');

        return $this->jsonSuccess(
            lexicon('msg_TableOfContents_Updated', 'Navigation item updated successfully.'),
            $entry
        );
    }

    public function destroy(TableOfContent $entry): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        $model = $entry;
        $entry->delete();

        $this->forgetCaches('table_of_contents_all_array');

        return $this->jsonSuccess(
            lexicon('msg_TableOfContents_Removed', 'Navigation item removed successfully.'),
            $model
        );
    }

    public function parametersIndex(): View
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/table-of-contents/options');

        $parameters = TableOfContentParameter::orderBy('parameter_mode')
            ->orderBy('parameter_sort_order')
            ->get();

        return view('admin.table_of_content_parameters', [
            'parameters' => $parameters,
            'systemBook' => $systemBook,
        ]);
    }

    public function storeParameter(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        $validated = $this->validateParameter($request);
        $parameter = TableOfContentParameter::create($validated);

        $this->forgetCaches('table_of_contents_all_array');

        return $this->jsonSuccess(
            lexicon('msg_TableOfContents_OptionAdded', 'Navigation parameter added successfully.'),
            $parameter
        );
    }

    public function updateParameter(Request $request, TableOfContentParameter $parameter): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        $validated = $this->validateParameter($request);
        $parameter->update($validated);

        $this->forgetCaches('table_of_contents_all_array');

        return $this->jsonSuccess(
            lexicon('msg_TableOfContents_OptionUpdated', 'Navigation parameter updated successfully.'),
            $parameter
        );
    }

    public function destroyParameter(TableOfContentParameter $parameter): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_table_of_contents', 'manage_navigation'],
            'msg_TableOfContents_Unauthorised',
            'Unauthorised access to Navigation Management.'
        );

        $model = $parameter;
        $parameter->delete();

        $this->forgetCaches('table_of_contents_all_array');

        return $this->jsonSuccess(
            lexicon('msg_TableOfContents_OptionDeleted', 'Navigation parameter deleted successfully.'),
            $model
        );
    }

    /**
     * Validate and normalise a Table of Contents entry payload.
     */
    private function validateEntry(Request $request): array
    {
        $validated = $request->validate([
            'parent_entry_id' => 'nullable|exists:table_of_contents,id',
            'translation_code_key' => 'required|string|max:255',
            'destination_url' => 'required|string|max:255',
            'display_location' => 'required|string|exists:table_of_content_parameters,parameter_value',
            'access_clearance' => 'required|string|exists:table_of_content_parameters,parameter_value',
            'required_permission' => 'nullable|string|exists:permissions,name',
            'window_target' => 'required|in:_self,_blank',
            'entry_sort_order' => 'required|integer',
            'group_title' => 'nullable|string|max:255',
            'group_sort_order' => 'nullable|integer',
            'is_visible' => 'nullable|boolean',
        ]);

        $validated['group_sort_order'] = $validated['group_sort_order'] ?? 0;
        $validated['is_visible'] = $request->boolean('is_visible', false);

        return $validated;
    }

    /**
     * Validate and normalise a Table of Contents parameter payload.
     */
    private function validateParameter(Request $request): array
    {
        $validated = $request->validate([
            'parameter_mode' => 'required|string|max:50',
            'parameter_value' => 'required|string|max:255',
            'parameter_label' => 'nullable|string|max:255',
            'parameter_sort_order' => 'nullable|integer',
        ]);

        $validated['parameter_sort_order'] = $validated['parameter_sort_order'] ?? 0;
        $validated['parameter_label'] = filled($validated['parameter_label'] ?? null)
            ? $validated['parameter_label']
            : $validated['parameter_value'];

        return $validated;
    }
}