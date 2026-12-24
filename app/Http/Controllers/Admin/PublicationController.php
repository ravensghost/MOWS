<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PublicationState;
use App\Models\Shelf;
use App\Models\Volume;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PublicationController extends Controller
{
    public function storyManager(): View
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'manage_story', 'manage_Publication_arcs', 'access_admin'],
            'msg_Publication_Unauthorised',
            'Unauthorised access to Publication Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/volumes');

        $shelves = Shelf::with([
            'volumes' => function ($q): void {
                $q->select('id', 'shelf_id', 'publication_state_id', 'volume_title', 'volume_synopsis', 'ic_day', 'ic_time', 'volume_sort_order')
                    ->orderBy('volume_sort_order')
                    ->orderBy('volume_title');
            },
            'volumes.folios' => function ($q): void {
                $q->select('id', 'volume_id', 'folio_mode', 'scene_location', 'folio_status', 'ic_day', 'ic_time', 'content_tier_l', 'content_tier_s', 'content_tier_v', 'folio_sort_order', 'created_at')
                    ->orderBy('folio_sort_order')
                    ->orderBy('created_at', 'desc');
            },
            'volumes.publicationState:id,state_title,state_token',
        ])
            ->select('id', 'shelf_title', 'shelf_sort_order')
            ->orderBy('shelf_sort_order')
            ->orderBy('shelf_title')
            ->get();

        $looseVolumes = Volume::whereNull('shelf_id')
            ->with([
                'folios' => function ($q): void {
                    $q->select('id', 'volume_id', 'folio_mode', 'scene_location', 'folio_status', 'ic_day', 'ic_time', 'content_tier_l', 'content_tier_s', 'content_tier_v', 'folio_sort_order', 'created_at')
                        ->orderBy('folio_sort_order')
                        ->orderBy('created_at', 'desc');
                },
                'publicationState:id,state_title,state_token',
            ])
            ->select('id', 'publication_state_id', 'volume_title', 'volume_synopsis', 'ic_day', 'ic_time', 'volume_sort_order')
            ->orderBy('volume_sort_order')
            ->orderBy('volume_title')
            ->get();

        $statuses = PublicationState::select('id', 'state_title', 'state_token')
            ->orderBy('state_sort_order')
            ->get();

        return view('admin.publication', compact('systemBook', 'shelves', 'looseVolumes', 'statuses'));
    }

    public function storeState(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'manage_story', 'manage_Publication_arcs', 'access_admin'],
            'msg_Publication_Unauthorised',
            'Unauthorised access to Publication Management.'
        );

        $validated = $request->validate([
            'state_title' => 'required|string|max:255',
        ]);

        $maxOrder = PublicationState::max('state_sort_order') ?? 0;

        $status = PublicationState::create([
            'state_title' => $validated['state_title'],
            'state_token' => Str::slug($validated['state_title']),
            'state_sort_order' => $maxOrder + 1,
        ]);

        return $this->jsonSuccess(
            lexicon('msg_Publication_StatusCreated', 'Publication state created successfully.'),
            $status
        );
    }

    public function updateState(Request $request, int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'manage_story', 'manage_Publication_arcs', 'access_admin'],
            'msg_Publication_Unauthorised',
            'Unauthorised access to Publication Management.'
        );

        $validated = $request->validate([
            'state_title' => 'required|string|max:255',
        ]);

        $status = PublicationState::findOrFail($id);
        $status->update([
            'state_title' => $validated['state_title'],
            'state_token' => Str::slug($validated['state_title']),
        ]);

        return $this->jsonSuccess(
            lexicon('msg_Publication_StatusUpdated', 'Publication state updated successfully.'),
            $status
        );
    }

    public function destroyState(int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'manage_story', 'manage_Publication_arcs', 'access_admin'],
            'msg_Publication_Unauthorised',
            'Unauthorised access to Publication Management.'
        );

        PublicationState::findOrFail($id)->delete();

        return $this->jsonSuccess(
            lexicon('msg_Publication_StatusDeleted', 'Publication state deleted successfully.')
        );
    }
}
