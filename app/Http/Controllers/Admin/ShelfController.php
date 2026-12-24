<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shelf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShelfController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'manage_story', 'manage_Publication_arcs', 'access_admin'],
            'msg_Publication_Unauthorised',
            'Unauthorised access to Shelf Management.'
        );

        $validated = $request->validate([
            'shelf_title' => 'required|string|max:255',
        ]);

        $validated['shelf_sort_order'] = (Shelf::max('shelf_sort_order') ?? 0) + 1;

        $shelf = Shelf::create($validated);

        return $this->jsonSuccess(
            lexicon('msg_Publication_ShelfCreated', 'Shelf created successfully.'),
            $shelf
        );
    }

    public function update(Request $request, int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'manage_story', 'manage_Publication_arcs', 'access_admin'],
            'msg_Publication_Unauthorised',
            'Unauthorised access to Shelf Management.'
        );

        $validated = $request->validate([
            'shelf_title' => 'required|string|max:255',
        ]);

        $shelf = Shelf::findOrFail($id);
        $shelf->update($validated);

        return $this->jsonSuccess(
            lexicon('msg_Publication_ShelfUpdated', 'Shelf updated successfully.'),
            $shelf
        );
    }

    public function destroy(int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'manage_story', 'manage_Publication_arcs', 'access_admin'],
            'msg_Publication_Unauthorised',
            'Unauthorised access to Shelf Management.'
        );

        $shelf = Shelf::findOrFail($id);
        $shelf->delete();

        return $this->jsonSuccess(
            lexicon('msg_Publication_ShelfDeleted', 'Shelf deleted successfully.')
        );
    }

    public function reorder(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'manage_story', 'manage_Publication_arcs', 'access_admin'],
            'msg_Publication_Unauthorised',
            'Unauthorised access to Shelf Management.'
        );

        $validated = $request->validate([
            'items' => 'nullable|array',
            'items.*.id' => 'required|exists:shelves,id',
            'items.*.shelf_sort_order' => 'required|integer',
        ]);

        DB::transaction(function () use ($validated): void {
            foreach ($validated['items'] ?? [] as $item) {
                Shelf::where('id', $item['id'])->update([
                    'shelf_sort_order' => (int) $item['shelf_sort_order'],
                ]);
            }
        });

        return $this->jsonSuccess(
            lexicon('msg_Publication_ShelvesReordered', 'Shelves reordered successfully.')
        );
    }
}
