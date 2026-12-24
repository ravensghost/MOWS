<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChronologicalRegister;
use App\Models\Folio;
use App\Models\Persona;
use App\Models\User;
use App\Models\Volume;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Handles post-completion Volume Review modals and batch issuance of
 * IC/OOC Chronological Register milestone citations to participating writers and personae.
 */
class VolumeReviewController extends Controller
{
    /**
     * Verify that the current user holds Volume Review clearance.
     */
    private function authoriseVolumeReviewAccess(): void
    {
        $this->authoriseAccess(
            [
                'manage_publications',
                'manage_stories',
                'manage_story',
                'manage_Publication_arcs',
                'manage_distinctions',
                'issue_distinctions',
                'manage_awards',
                'issue_awards',
                'access_admin',
            ],
            'msg_Publication_Unauthorised',
            'Unauthorised access to Volume Review.'
        );
    }

    /**
     * Gather participating personae and co-writers for the Volume Review modal.
     */
    public function showModal(Volume $volume): JsonResponse
    {
        $this->authoriseVolumeReviewAccess();

        $folios = $volume->folios()->with(['personae.user', 'author'])->get();

        $recipients = collect();

        foreach ($folios as $folio) {
            /** @var Folio $folio */
            $personae = $folio->personae ?? collect();

            foreach ($personae as $persona) {
                if ($persona->user) {
                    $recipients->push([
                        'type' => 'character',
                        'id' => $persona->id,
                        'name' => $persona->persona_name.' ('.$persona->user->name.') [Persona]',
                    ]);
                }
            }

            if ($folio->author) {
                $recipients->push([
                    'type' => 'user',
                    'id' => $folio->author->id,
                    'name' => $folio->author->name.' (Co-Writer)',
                ]);
            }
        }

        $payload = [
            'volume_id' => $volume->id,
            'volume_title' => $volume->volume_title,
            'volume_synopsis' => $volume->volume_synopsis,
            'recipients' => $recipients->unique(static fn (array $r): string => $r['type'].':'.$r['id'])->values(),
        ];

        return $this->jsonSuccess(
            lexicon('msg_Publication_ReviewDataLoaded', 'Volume review data loaded successfully.'),
            $payload
        );
    }

    /**
     * Issue Chronological Register milestone or citation entries to selected Volume Review recipients.
     */
    public function store(Request $request, Volume $volume): JsonResponse
    {
        $this->authoriseVolumeReviewAccess();

        $validated = $request->validate([
            'register_event_mode' => 'nullable|in:milestone,assignment,commendation,award',
            'chronicle_text' => 'nullable|string|max:255',
            'volume_synopsis' => 'nullable|string|max:255',
            'recipients' => 'required|array',
            'recipients.*.id' => 'required|integer',
            'recipients.*.type' => 'required|in:character,user',
        ]);

        $eventMode = $validated['register_event_mode'] ?? 'milestone';
        $citationText = $validated['chronicle_text']
            ?? $validated['volume_synopsis']
            ?? $volume->volume_title;

        $createdRecords = [];

        DB::transaction(static function () use ($validated, $eventMode, $citationText, &$createdRecords): void {
            foreach ($validated['recipients'] as $recipient) {
                if ($recipient['type'] === 'character') {
                    $persona = Persona::find($recipient['id']);
                    if ($persona) {
                        $createdRecords[] = ChronologicalRegister::create([
                            'persona_id' => $persona->id,
                            'user_id' => $persona->user_id,
                            'authorising_user_id' => auth()->id(),
                            'scope_target' => 'IC',
                            'register_event_mode' => $eventMode,
                            'chronicle_text' => $citationText,
                        ]);
                    }
                } else {
                    $user = User::find($recipient['id']);
                    if ($user) {
                        $createdRecords[] = ChronologicalRegister::create([
                            'user_id' => $user->id,
                            'authorising_user_id' => auth()->id(),
                            'scope_target' => 'OOC',
                            'register_event_mode' => $eventMode,
                            'chronicle_text' => $citationText,
                        ]);
                    }
                }
            }
        });

        return $this->jsonSuccess(
            lexicon('msg_Publication_ChronologicalRegistersIssued', 'Chronological register entries and milestone citations issued successfully.'),
            $createdRecords
        );
    }
}
