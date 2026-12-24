<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Metadata;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MetadataController extends Controller
{
    private function authoriseMetadataAccess(): void
    {
        $this->authoriseAccess(
            ['manage_metadata', 'manage_forms', 'access_admin', 'access-admin'],
            'msg_Metadata_Unauthorised',
            'Unauthorised access to Metadata & Forms Manager.'
        );
    }

    public function index(): View
    {
        $this->authoriseMetadataAccess();

        $systemBook = $this->loadSystemBook('/admin/metadata');
        $forms = Metadata::where('meta_mode', 'form')->orderBy('metadata_title')->get();
        $fields = Metadata::where('meta_mode', 'application')->orderBy('metadata_sort_order')->get();

        return view('admin.metadata', compact('systemBook', 'forms', 'fields'));
    }

    public function storeForm(Request $request): JsonResponse
    {
        $this->authoriseMetadataAccess();

        $validated = $request->validate([
            'metadata_title' => 'required|string|max:255',
            'is_visible' => 'nullable|boolean',
        ]);

        $form = Metadata::create([
            'metadata_title' => $validated['metadata_title'],
            'metadata_mode' => 'custom_form',
            'meta_mode' => 'form',
            'is_visible' => $request->boolean('is_visible', false),
        ]);

        return $this->jsonSuccess(
            lexicon('admin.metadata.form_created', 'Metadata form created successfully.'),
            $form
        );
    }

    public function updateForm(Request $request, int|string $id): JsonResponse
    {
        $this->authoriseMetadataAccess();

        $validated = $request->validate([
            'metadata_title' => 'required|string|max:255',
            'is_visible' => 'nullable|boolean',
        ]);

        $form = Metadata::findOrFail($id);

        $form->update([
            'metadata_title' => $validated['metadata_title'],
            'is_visible' => $request->boolean('is_visible', false),
        ]);

        return $this->jsonSuccess(
            lexicon('admin.metadata.form_updated', 'Metadata form updated successfully.'),
            $form
        );
    }

    public function destroyForm(int|string $id): JsonResponse
    {
        $this->authoriseMetadataAccess();

        $form = Metadata::findOrFail($id);
        $form->delete();

        return $this->jsonSuccess(
            lexicon('admin.metadata.form_deleted', 'Metadata form deleted successfully.')
        );
    }

    public function storeField(Request $request): JsonResponse
    {
        $this->authoriseMetadataAccess();

        $payload = $this->validateFieldPayload($request, new Metadata);
        $field = Metadata::create($payload);

        return $this->jsonSuccess(
            lexicon('admin.metadata.field_created', 'Metadata field created successfully.'),
            $field
        );
    }

    public function updateField(Request $request, int|string $id): JsonResponse
    {
        $this->authoriseMetadataAccess();

        $field = Metadata::findOrFail($id);
        $payload = $this->validateFieldPayload($request, $field);
        $field->update($payload);

        return $this->jsonSuccess(
            lexicon('admin.metadata.field_updated', 'Metadata field updated successfully.'),
            $field
        );
    }

    public function destroyField(int|string $id): JsonResponse
    {
        $this->authoriseMetadataAccess();

        $field = Metadata::findOrFail($id);
        $field->delete();

        return $this->jsonSuccess(
            lexicon('admin.metadata.field_deleted', 'Metadata field deleted successfully.')
        );
    }

    /**
     * Validate and normalise a Metadata field payload for create or update.
     */
    private function validateFieldPayload(Request $request, Metadata $model): array
    {
        $validated = $request->validate([
            'metadata_title' => 'required|string|max:255',
            'metadata_mode' => 'required|string|max:100',
            'linked_metadata' => 'nullable|string|max:255',
            'metadata_payloads' => 'nullable',
            'metadata_sort_order' => 'nullable|integer',
            'is_required' => 'nullable|boolean',
            'is_visible' => 'nullable|boolean',
        ]);

        $hasArrayCast = $model->hasCast('metadata_payloads', ['array', 'json', 'collection']);
        $groups = array_values((array) $request->input('service_record_groups', []));

        $metadataPayloads = $validated['metadata_mode'] === 'service_record'
            ? ($hasArrayCast ? $groups : json_encode($groups))
            : $request->input('metadata_payloads');

        return [
            'metadata_title' => $validated['metadata_title'],
            'metadata_mode' => $validated['metadata_mode'],
            'meta_mode' => 'application',
            'linked_metadata' => $validated['linked_metadata'] ?? null,
            'is_required' => $request->boolean('is_required', false),
            'is_visible' => $request->boolean('is_visible', false),
            'metadata_payloads' => $metadataPayloads,
            'metadata_sort_order' => $validated['metadata_sort_order'] ?? ($model->metadata_sort_order ?? 0),
        ];
    }
}
