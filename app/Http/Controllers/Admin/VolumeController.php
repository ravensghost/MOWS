<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Volume;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Manages CRUD operations and sort-order updates for narrative Volumes
 * within the Publication & Story Manager.
 */
class VolumeController extends Controller
{
    /**
     * Verify that the current user holds Volume Management clearance.
     */
    private function authoriseVolumeAccess(): void
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'manage_story', 'manage_Publication_arcs', 'access_admin'],
            'msg_Publication_Unauthorised',
            'Unauthorised access to Volume Management.'
        );
    }

    /**
     * Create a new narrative volume.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authoriseVolumeAccess();

        $validated = $this->validateVolume($request);

        $maxOrder = Volume::where('shelf_id', $validated['shelf_id'] ?? null)->max('volume_sort_order') ?? 0;
        $validated['volume_sort_order'] = $maxOrder + 1;

        $volume = Volume::create($validated);

        return $this->jsonSuccess(
            lexicon('msg_Publication_VolumeCreated', 'Volume created successfully.'),
            $volume
        );
    }

    /**
     * Update an existing narrative volume and signal Volume Review if newly completed.
     */
    public function update(Request $request, int|string $id): JsonResponse
    {
        $this->authoriseVolumeAccess();

        $validated = $this->validateVolume($request);

        $volume = Volume::findOrFail($id);

        // Publication state ID 3 represents a completed volume
        $wasCompleted = (int) $volume->publication_state_id === 3;
        $volume->update($validated);
        $isNowCompleted = (int) $volume->publication_state_id === 3;

        // Preserve root-level trigger_review flag read by publicationManager.js to launch Volume Review
        return response()->json([
            'status' => 'success',
            'message' => lexicon('msg_Publication_VolumeUpdated', 'Volume updated successfully.'),
            'data' => $volume,
            'redirect' => null,
            'trigger_review' => (! $wasCompleted && $isNowCompleted),
        ], 200);
    }

    /**
     * Delete a narrative volume.
     */
    public function destroy(int|string $id): JsonResponse
    {
        $this->authoriseVolumeAccess();

        $volume = Volume::findOrFail($id);
        $volume->delete();

        return $this->jsonSuccess(
            lexicon('msg_Publication_VolumeDeleted', 'Volume deleted successfully.')
        );
    }

    /**
     * Batch-update volume sort order positions within a transaction.
     */
    public function reorder(Request $request): JsonResponse
    {
        $this->authoriseVolumeAccess();

        $validated = $request->validate([
            'items' => 'nullable|array',
            'items.*.id' => 'required|exists:volumes,id',
            'items.*.volume_sort_order' => 'nullable|integer',
        ]);

        DB::transaction(static function () use ($validated): void {
            foreach ($validated['items'] ?? [] as $index => $item) {
                if (! isset($item['id'])) {
                    continue;
                }

                $sortOrder = $item['volume_sort_order'] ?? ($index + 1);

                Volume::where('id', $item['id'])->update([
                    'volume_sort_order' => (int) $sortOrder,
                ]);
            }
        });

        return $this->jsonSuccess(
            lexicon('msg_Publication_VolumesReordered', 'Volumes reordered successfully.')
        );
    }

    /**
     * Validate a Volume creation or update payload.
     *
     * @return array<string, mixed>
     */
    private function validateVolume(Request $request): array
    {
        return $request->validate([
            'volume_title' => 'required|string|max:255',
            'volume_synopsis' => 'nullable|string',
            'shelf_id' => 'nullable|exists:shelves,id',
            'publication_state_id' => 'required|exists:publication_states,id',
            'ic_day' => 'nullable|integer',
            'ic_time' => 'nullable|string|max:255',
        ]);
    }
}
