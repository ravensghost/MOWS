<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Folio;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Manages administrative Folio operations including volume relocation,
 * sort-order updates, AI generation hooks, and audited deletion.
 */
class FolioController extends Controller
{
    /**
     * Relocate a folio to a different volume.
     */
    public function move(Request $request, int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'manage_story', 'manage_story_arcs', 'access_admin'],
            'msg_Folio_Unauthorised',
            'Unauthorised access to Folio Management.'
        );

        $validated = $request->validate([
            'volume_id' => 'required|exists:volumes,id',
        ]);

        $folio = Folio::findOrFail($id);
        $folio->update($validated);

        return $this->jsonSuccess(
            lexicon('msg_Folio_Relocated', 'Folio relocated successfully.'),
            $folio
        );
    }

    /**
     * Delete a folio and record the action in the immutable audit log.
     */
    public function destroy(AuditLogService $auditLogService, int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'manage_story', 'manage_story_arcs', 'access_admin'],
            'msg_Folio_Unauthorised',
            'Unauthorised access to Folio Management.'
        );

        $folio = Folio::findOrFail($id);
        $label = $folio->folio_title ?: ($folio->scene_location ?: "Folio #{$folio->id}");
        $volumeId = $folio->volume_id;

        $folio->delete();

        $auditLogService->record(
            auth()->user(),
            'folio.deleted',
            $folio,
            "Deleted folio '{$label}' (Volume #{$volumeId})."
        );

        return $this->jsonSuccess(
            lexicon('msg_Folio_Deleted', 'Folio deleted successfully.')
        );
    }

    /**
     * Batch-update folio sort order positions within a transaction.
     */
    public function reorder(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'manage_story', 'manage_story_arcs', 'access_admin'],
            'msg_Folio_Unauthorised',
            'Unauthorised access to Folio Management.'
        );

        $validated = $request->validate([
            'items' => 'nullable|array',
            'items.*.id' => 'required|exists:folios,id',
            'items.*.folio_sort_order' => 'required|integer',
        ]);

        DB::transaction(static function () use ($validated): void {
            foreach ($validated['items'] ?? [] as $item) {
                Folio::where('id', $item['id'])->update([
                    'folio_sort_order' => (int) $item['folio_sort_order'],
                ]);
            }
        });

        return $this->jsonSuccess(
            lexicon('msg_Folio_Reordered', 'Folios reordered successfully.')
        );
    }

    /**
     * Handle an administrative AI folio content generation request.
     */
    public function aiGenerate(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'manage_story', 'manage_story_arcs', 'access_admin'],
            'msg_Folio_Unauthorised',
            'Unauthorised access to Folio Management.'
        );

        $validated = $request->validate([
            'prompt' => 'required|string',
            'folio_id' => 'nullable|exists:folios,id',
            'volume_id' => 'nullable|exists:volumes,id',
        ]);

        return $this->jsonSuccess(
            lexicon('msg_Folio_AiGenerated', 'Folio content generated successfully.'),
            [
                'prompt' => $validated['prompt'],
                'content' => '',
            ]
        );
    }
}
