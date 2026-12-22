<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EncyclopediaCodex;
use App\Services\EditLockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Manages Encyclopedia Codex articles and their shared edit locks.
 */
class EncyclopediaCodexController extends Controller
{
    private function authoriseCodex(): void
    {
        $this->authoriseAccess(
            ['manage_encyclopedia_codex', 'manage_wiki', 'access_admin', 'access-admin'],
            'msg_EncyclopediaCodex_Unauthorised',
            'Unauthorised access to the Encyclopedia Codex.'
        );
    }

    public function index(): View
    {
        $this->authoriseCodex();

        $systemBook = $this->loadSystemBook('/admin/encyclopedia-codex');

        $articles = EncyclopediaCodex::with('lockedBy:id,name')
            ->orderBy('article_category')
            ->orderBy('article_title')
            ->get();

        return view('admin.encyclopedia_codex', compact('systemBook', 'articles'));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authoriseCodex();

        $validated = $request->validate([
            'article_title'    => 'required|string|max:255',
            'article_category' => 'required|string|max:255',
            'article_text'     => 'required|string',
            'is_visible'       => 'nullable|boolean',
        ]);

        $validated['article_text'] = purify_html($validated['article_text']);
        $validated['article_url'] = Str::slug($validated['article_title']);
        $validated['is_visible'] = $request->boolean('is_visible', true);
        $validated['created_by_user_id'] = $request->user()?->id ?? auth()->id();

        $article = EncyclopediaCodex::create($validated);

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_CreatedSuccess', 'Encyclopedia Codex article created successfully.'),
            $article,
            null,
            201
        );
    }

    public function update(Request $request, EncyclopediaCodex $encyclopediaCodex, EditLockService $editLockService): JsonResponse
    {
        $this->authoriseCodex();

        if ($encyclopediaCodex->isEditLockedByAnother($request->user())) {
            return $this->jsonError(
                lexicon('msg_EncyclopediaCodex_Locked', 'This article is currently locked by another editor.'),
                423,
                $encyclopediaCodex->editLockPayload()
            );
        }

        $validated = $request->validate([
            'article_title'    => 'required|string|max:255',
            'article_category' => 'required|string|max:255',
            'article_text'     => 'required|string',
            'is_visible'       => 'nullable|boolean',
        ]);

        $validated['article_text'] = purify_html($validated['article_text']);
        $validated['article_url'] = Str::slug($validated['article_title']);
        $validated['is_visible'] = $request->has('is_visible')
            ? $request->boolean('is_visible')
            : (bool) $encyclopediaCodex->is_visible;

        $encyclopediaCodex->update($validated);
        $editLockService->release($encyclopediaCodex, $request->user());

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_UpdatedSuccess', 'Encyclopedia Codex article updated successfully.'),
            $encyclopediaCodex->fresh()
        );
    }

    public function destroy(EncyclopediaCodex $encyclopediaCodex): JsonResponse
    {
        $this->authoriseCodex();

        $encyclopediaCodex->delete();

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_DeletedSuccess', 'Encyclopedia Codex article deleted successfully.')
        );
    }

    public function acquireLock(Request $request, EncyclopediaCodex $encyclopediaCodex, EditLockService $editLockService): JsonResponse
    {
        $this->authoriseCodex();

        $result = $editLockService->acquire($encyclopediaCodex, $request->user());

        if (! $result['acquired']) {
            return $this->jsonError(
                lexicon('msg_EncyclopediaCodex_Locked', 'This article is currently locked by another editor.'),
                423,
                $result['lock']
            );
        }

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_LockAcquired', 'Article edit lock acquired.'),
            $result['lock']
        );
    }

    public function heartbeatLock(Request $request, EncyclopediaCodex $encyclopediaCodex, EditLockService $editLockService): JsonResponse
    {
        $this->authoriseCodex();

        $result = $editLockService->heartbeat($encyclopediaCodex, $request->user());

        if (! $result['refreshed']) {
            return $this->jsonError(
                lexicon('msg_EncyclopediaCodex_Locked', 'This article is currently locked by another editor.'),
                423,
                $result['lock']
            );
        }

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_LockRefreshed', 'Article edit lock refreshed.'),
            $result['lock']
        );
    }

    public function releaseLock(Request $request, EncyclopediaCodex $encyclopediaCodex, EditLockService $editLockService): JsonResponse
    {
        $this->authoriseCodex();

        $released = $editLockService->release($encyclopediaCodex, $request->user());

        if (! $released) {
            return $this->jsonError(
                lexicon('msg_EncyclopediaCodex_CannotUnlockOthers', 'You cannot release an edit lock held by another editor.'),
                423,
                $encyclopediaCodex->editLockPayload()
            );
        }

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_LockReleased', 'Article edit lock released.'),
            $encyclopediaCodex->editLockPayload()
        );
    }

    public function forceUnlock(Request $request, EncyclopediaCodex $encyclopediaCodex, EditLockService $editLockService): JsonResponse
    {
        $this->authoriseCodex();

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $editLockService->forceUnlock(
            $encyclopediaCodex,
            $request->user(),
            $validated['reason'] ?? null
        );

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_ForceUnlocked', 'Article edit lock has been forcefully cleared and logged.'),
            $result
        );
    }

    public function pingLockWriter(Request $request, EncyclopediaCodex $encyclopediaCodex, EditLockService $editLockService): JsonResponse
    {
        $this->authoriseCodex();

        $result = $editLockService->pingHolder(
            $encyclopediaCodex,
            $request->user(),
            $encyclopediaCodex->author
        );

        if (! $result['sent']) {
            return $this->jsonError(
                lexicon('msg_EncyclopediaCodex_NoLockHolder', 'No active lock holder found for this article.'),
                404
            );
        }

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_PingSent', 'Edit-lock ping dispatched successfully.'),
            ['notified_user_id' => $result['notified_user_id']]
        );
    }
}