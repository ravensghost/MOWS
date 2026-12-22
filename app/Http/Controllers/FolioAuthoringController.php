<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuthorLedger;
use App\Models\ContentTier;
use App\Models\Folio;
use App\Models\FolioRevision;
use App\Models\Persona;
use App\Models\UserAttribute;
use App\Models\Volume;
use App\Services\AiTranslationService;
use App\Services\EditLockService;
use App\Services\MultiChannelNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Handles Folio authoring, debounced draft auto-saving, shared edit locks
 * (via EditLockService), and co-writer lock pings.
 */
class FolioAuthoringController extends Controller
{
    public function createFolio(Request $request): JsonResponse|RedirectResponse
    {
        $activeBooks = Volume::whereHas('publicationState', function ($q): void {
            $q->where('state_token', 'active');
        })->with('shelf')->orderBy('volume_sort_order')->get();

        $allCharacters = Persona::where('persona_status', 'active')->orderBy('persona_name')->get();
        $languageRatings = ContentTier::where('tier_category', 'Language')->orderBy('tier_sort_order')->get();
        $sexRatings = ContentTier::where('tier_category', 'Sex')->orderBy('tier_sort_order')->get();
        $violenceRatings = ContentTier::where('tier_category', 'Violence')->orderBy('tier_sort_order')->get();

        if ($request->wantsJson()) {
            return $this->jsonSuccess(
                lexicon('msg_Folio_FormLoaded', 'Folio authoring payload loaded.'),
                [
                    'activeBooks'     => $activeBooks,
                    'allCharacters'   => $allCharacters,
                    'languageRatings' => $languageRatings,
                    'sexRatings'      => $sexRatings,
                    'violenceRatings' => $violenceRatings,
                ]
            );
        }

        return redirect()->route('dashboard');
    }

    public function editFolio(Folio $folio): JsonResponse
    {
        if (! $folio->isAccessibleBy(auth()->user())) {
            abort(403, lexicon('msg_Folio_Unauthorised', 'Unauthorised access to this draft folio.'));
        }

        $folio->load('personae:id,persona_name');
        $characterIds = $folio->personae->pluck('id')->map(fn ($id): string => (string) $id)->values();

        $payload = [
            'id'                => $folio->id,
            'volume_id'         => $folio->volume_id,
            'active_persona_id' => $folio->active_persona_id,
            'folio_mode'        => $folio->folio_mode,
            'ic_day'            => $folio->ic_day,
            'ic_time'           => $folio->ic_time,
            'scene_location'    => $folio->scene_location,
            'content_tier_l'    => $folio->content_tier_l,
            'content_tier_s'    => $folio->content_tier_s,
            'content_tier_v'    => $folio->content_tier_v,
            'folio_text'        => $folio->folio_text,
            'folio_status'      => $folio->folio_status,
            'character_ids'     => $characterIds,
            'edit_lock'         => $folio->editLockPayload(),
        ];

        return response()->json(array_merge([
            'status'   => 'success',
            'message'  => lexicon('msg_Folio_Loaded', 'Folio loaded.'),
            'data'     => $payload,
            'redirect' => null,
        ], $payload), 200);
    }

    public function storeFolio(Request $request, EditLockService $editLockService): JsonResponse
    {
        $validated = $request->validate([
            'folio_id'          => 'nullable|exists:folios,id',
            'volume_id'         => 'required|exists:volumes,id',
            'active_persona_id' => 'required|exists:personae,id',
            'character_ids'     => 'nullable|array',
            'character_ids.*'   => 'string',
            'folio_mode'        => 'required|in:mission,personal_log',
            'ic_day'            => 'required|integer',
            'ic_time'           => 'required|string',
            'scene_location'    => 'required|string',
            'content_tier_l'    => 'required|integer',
            'content_tier_s'    => 'required|integer',
            'content_tier_v'    => 'required|integer',
            'folio_text'        => 'required|string',
            'folio_status'      => 'required|in:draft,pending_approval,published',
        ]);

        $folioId = $validated['folio_id'] ?? null;
        if ($folioId) {
            $existingFolio = Folio::findOrFail($folioId);
            if ($existingFolio->isEditLockedByAnother($request->user())) {
                return $this->jsonError(
                    lexicon('msg_Folio_Locked', 'This folio is currently locked by another writer.'),
                    423,
                    $existingFolio->editLockPayload()
                );
            }
        }

        $rawHtml = $validated['folio_text'];
        if (str_contains($rawHtml, 'mows-lexicon-tag') && class_exists(AiTranslationService::class)) {
            try {
                $rawHtml = app(AiTranslationService::class)->bakeFolioDialectTags($rawHtml);
            } catch (Throwable) {
                // Keep raw HTML if dialect baking fails
            }
        }

        $cleanText = function_exists('purify_html') ? purify_html($rawHtml) : $rawHtml;

        $rawCharacterIds = $validated['character_ids'] ?? [];
        unset($validated['character_ids'], $validated['folio_id']);

        $user = $request->user();
        $userId = $user?->id;
        $resolvedCharacterIds = $this->resolveCharacterIds($rawCharacterIds);

        // Consolidate scene-splitting logic (<hr> breaks split into sequential folios)
        $scenes = preg_split('/<hr\s*\/?>/i', $cleanText) ?: [];
        $scenes = array_values(array_filter(array_map('trim', $scenes), fn (string $scene): bool => trim(strip_tags($scene)) !== ''));

        if (empty($scenes)) {
            $scenes = [$cleanText];
        }

        $primaryFolio = null;
        $attachedCharacterIds = [];

        DB::transaction(function () use (
            $scenes,
            $validated,
            $folioId,
            $user,
            $userId,
            $resolvedCharacterIds,
            $editLockService,
            &$primaryFolio,
            &$attachedCharacterIds
        ): void {
            foreach ($scenes as $index => $sceneHtml) {
                $payload = $validated;
                $payload['folio_text'] = $sceneHtml;
                $currentWordCount = str_word_count(strip_tags($sceneHtml));

                if ($index === 0 && $folioId) {
                    $folio = Folio::findOrFail($folioId);
                    $previousWordCount = str_word_count(strip_tags((string) $folio->folio_text));
                    $wordDelta = max(0, $currentWordCount - $previousWordCount);

                    if ($folio->folio_text !== $sceneHtml) {
                        FolioRevision::create([
                            'folio_id'      => $folio->id,
                            'user_id'       => $userId,
                            'revision_text' => $folio->folio_text,
                        ]);
                    }

                    $folio->update($payload);
                    if ($user) {
                        $editLockService->release($folio, $user);
                    }
                } else {
                    $maxSortOrder = Folio::where('volume_id', $payload['volume_id'])->max('folio_sort_order') ?? 0;
                    $payload['user_id'] = $userId;
                    $payload['folio_sort_order'] = $maxSortOrder + 1;
                    $folio = Folio::create($payload);
                    $wordDelta = $currentWordCount;
                }

                if ($userId && $wordDelta > 0) {
                    AuthorLedger::updateOrCreate(
                        ['folio_id' => $folio->id, 'user_id' => $userId],
                        ['contribution_word_count' => DB::raw("contribution_word_count + {$wordDelta}")]
                    );
                }

                $syncResults = $folio->personae()->sync($resolvedCharacterIds);

                if ($index === 0) {
                    $primaryFolio = $folio;
                    $attachedCharacterIds = $syncResults['attached'] ?? [];
                }
            }
        });

        if (! empty($attachedCharacterIds) && $primaryFolio) {
            $taggedCharacters = Persona::whereIn('id', $attachedCharacterIds)->with('user')->get();
            $authorHandle = (string) ($user?->name ?? 'Another writer');

            foreach ($taggedCharacters as $char) {
                if ($char->user_id && (int) $char->user_id !== (int) $userId && $char->user) {
                    $discordId = UserAttribute::where('user_id', $char->user_id)
                        ->where('attribute_key', 'discord_id')
                        ->value('attribute_value');

                    $recipientHandle = (string) ($char->user->name ?? 'Writer');
                    $userMention = ! empty($discordId) ? "<@{$discordId}>" : $recipientHandle;
                    $folioUrl = url('/dashboard');
                    $folioLink = "[Folio #{$primaryFolio->id}]({$folioUrl})";

                    MultiChannelNotificationService::sendDiscord(
                        'alerts',
                        "🏷️ **Writer Tagged:** Persona **{$char->persona_name}** ({$userMention}) was added as present in {$folioLink} (*{$primaryFolio->scene_location}*) by {$authorHandle}."
                    );
                }
            }
        }

        if ($primaryFolio && $primaryFolio->folio_status === 'published') {
            MultiChannelNotificationService::sendDiscord(
                'folios',
                "Folio #{$primaryFolio->id} ({$primaryFolio->folio_mode}) located at *{$primaryFolio->scene_location}* is now live."
            );

            MultiChannelNotificationService::sendPbemDispatch(
                "Published Folio #{$primaryFolio->id}: {$primaryFolio->scene_location}",
                (string) $primaryFolio->folio_text,
                [
                    'persona'  => $primaryFolio->activePersona?->persona_name ?? 'Unknown Persona',
                    'location' => $primaryFolio->scene_location,
                    'ic_date'  => "Day {$primaryFolio->ic_day} @ {$primaryFolio->ic_time}",
                ]
            );
        }

        return $this->jsonSuccess(
            lexicon('msg_Folio_SavedSuccess', 'Folio successfully saved!'),
            $primaryFolio,
            '/dashboard'
        );
    }

    public function autoSave(Request $request, EditLockService $editLockService, ?Folio $folio = null): JsonResponse
    {
        $validated = $request->validate([
            'folio_id'          => 'nullable|exists:folios,id',
            'volume_id'         => 'nullable|exists:volumes,id',
            'active_persona_id' => 'nullable|exists:personae,id',
            'character_ids'     => 'nullable|array',
            'character_ids.*'   => 'string',
            'folio_mode'        => 'nullable|in:mission,personal_log',
            'ic_day'            => 'nullable|integer',
            'ic_time'           => 'nullable|string',
            'scene_location'    => 'nullable|string',
            'content_tier_l'    => 'nullable|integer',
            'content_tier_s'    => 'nullable|integer',
            'content_tier_v'    => 'nullable|integer',
            'folio_text'        => 'required|string',
            'folio_status'      => 'nullable|in:draft,pending_approval,published',
        ]);

        if (empty($validated['volume_id'])) {
            return response()->json([
                'status'   => 'waiting_for_volume',
                'message'  => lexicon('msg_Folio_WaitingForVolume', 'Waiting for volume selection.'),
                'data'     => null,
                'redirect' => null,
            ], 200);
        }

        $rawCharacterIds = $validated['character_ids'] ?? [];
        $folioId = $folio?->id ?? ($validated['folio_id'] ?? null);
        unset($validated['character_ids'], $validated['folio_id']);

        $validated['folio_text'] = function_exists('purify_html')
            ? purify_html($validated['folio_text'])
            : $validated['folio_text'];
        $validated['folio_mode'] = $validated['folio_mode'] ?? 'mission';
        $validated['ic_day'] = $validated['ic_day'] ?? 1;
        $validated['ic_time'] = $validated['ic_time'] ?? '0800';
        $validated['content_tier_l'] = $validated['content_tier_l'] ?? 0;
        $validated['content_tier_s'] = $validated['content_tier_s'] ?? 0;
        $validated['content_tier_v'] = $validated['content_tier_v'] ?? 0;

        $user = $request->user();

        if ($folioId) {
            $existingFolio = Folio::find($folioId);
            if ($existingFolio && ! $existingFolio->isAccessibleBy($user)) {
                return $this->jsonError(
                    lexicon('msg_Folio_Unauthorised', 'Unauthorised access to this draft folio.'),
                    403
                );
            }

            if ($existingFolio) {
                $heartbeat = $editLockService->heartbeat($existingFolio, $user);
                if (! $heartbeat['refreshed']) {
                    return $this->jsonError(
                        lexicon('msg_Folio_Locked', 'This folio is currently locked by another writer.'),
                        423,
                        $heartbeat['lock']
                    );
                }

                $folio = $existingFolio;
                $folio->update($validated);
            }
        } else {
            $validated['user_id'] = $user?->id;
            $validated['folio_status'] = 'draft';
            $folio = Folio::create($validated);

            if ($user) {
                $editLockService->acquire($folio, $user);
            }
        }

        if ($folio && ! empty($rawCharacterIds)) {
            $resolvedCharacterIds = $this->resolveCharacterIds($rawCharacterIds);
            $folio->personae()->sync($resolvedCharacterIds);
        }

        return $this->jsonSuccess(
            lexicon('msg_Folio_AutoSaved', 'Draft auto-saved successfully.'),
            $folio
        );
    }

    /**
     * Resolve submitted character IDs or create new unowned NPC records for free-text names.
     *
     * @param  array<int, string|int>  $rawCharacterIds
     * @return array<int, int>
     */
    protected function resolveCharacterIds(array $rawCharacterIds): array
    {
        $resolved = [];
        foreach ($rawCharacterIds as $item) {
            if (is_numeric($item)) {
                $resolved[] = (int) $item;
            } elseif (trim((string) $item) !== '') {
                $npc = Persona::firstOrCreate(
                    ['persona_name' => trim((string) $item)],
                    ['persona_mode' => 'NPC', 'persona_status' => 'active', 'user_id' => null]
                );
                $resolved[] = $npc->id;
            }
        }

        return $resolved;
    }

    /**
     * Acquire or renew the shared edit lock on a Folio.
     */
    public function acquireLock(Request $request, Folio $folio, EditLockService $editLockService): JsonResponse
    {
        if (! $folio->isAccessibleBy($request->user())) {
            return $this->jsonError(
                lexicon('msg_Folio_Unauthorised', 'Unauthorised access to this draft folio.'),
                403
            );
        }

        $result = $editLockService->acquire($folio, $request->user());

        if (! $result['acquired']) {
            return $this->jsonError(
                lexicon('msg_Folio_Locked', 'This folio is currently locked by another writer.'),
                423,
                $result['lock']
            );
        }

        return $this->jsonSuccess(
            lexicon('msg_Folio_LockAcquired', 'Folio lock acquired.'),
            $result['lock']
        );
    }

    /**
     * Release the shared edit lock on a Folio if held by the requesting user.
     */
    public function releaseLock(Request $request, Folio $folio, EditLockService $editLockService): JsonResponse
    {
        if (! $folio->isAccessibleBy($request->user())) {
            return $this->jsonError(
                lexicon('msg_Folio_Unauthorised', 'Unauthorised access to this draft folio.'),
                403
            );
        }

        $released = $editLockService->release($folio, $request->user());

        if (! $released) {
            return $this->jsonError(
                lexicon('msg_Folio_CannotUnlockOthers', 'You cannot release an edit lock held by another writer.'),
                423,
                $folio->editLockPayload()
            );
        }

        return $this->jsonSuccess(
            lexicon('msg_Folio_LockReleased', 'Folio edit lock released.'),
            $folio->editLockPayload()
        );
    }

    /**
     * Forcefully clear an active Folio edit lock as an authorised staff member (audited).
     */
    public function forceUnlock(Request $request, Folio $folio, EditLockService $editLockService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_publications', 'manage_stories', 'access_admin', 'access-admin'],
            'msg_Folio_ForceUnlockUnauthorised',
            'Unauthorised to force-unlock this folio.'
        );

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $editLockService->forceUnlock(
            $folio,
            $request->user(),
            $validated['reason'] ?? null
        );

        return $this->jsonSuccess(
            lexicon('msg_Folio_ForceUnlocked', 'Folio edit lock has been forcefully cleared and logged.'),
            $result
        );
    }

    /**
     * Ping the writer currently holding the edit lock on a Folio.
     */
    public function pingLockWriter(Request $request, Folio $folio, EditLockService $editLockService): JsonResponse
    {
        if (! $folio->isAccessibleBy($request->user())) {
            return $this->jsonError(
                lexicon('msg_Folio_Unauthorised', 'Unauthorised access to this draft folio.'),
                403
            );
        }

        $result = $editLockService->pingHolder(
            $folio,
            $request->user(),
            $folio->turnUser ?? $folio->author
        );

        if (! $result['sent']) {
            return $this->jsonError(
                lexicon('msg_Folio_NoLockHolder', 'No active lock holder found for this folio.'),
                404
            );
        }

        return $this->jsonSuccess(
            lexicon('msg_Folio_PingSent', 'Co-writer lock ping dispatched successfully.'),
            ['notified_user_id' => $result['notified_user_id']]
        );
    }
}