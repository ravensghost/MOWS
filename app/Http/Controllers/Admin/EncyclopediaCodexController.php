<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Configuration;
use App\Models\EncyclopediaCodex;
use App\Services\EditLockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Manages Encyclopedia Codex articles, shared edit locks (via EditLockService),
 * unpublished draft auto-saving, and non-destructive auto-save buffering for
 * already-published canon articles.
 */
class EncyclopediaCodexController extends Controller
{
    public const AUTOSAVE_BUFFER_TTL_HOURS = 24;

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

        $autoSaveInterval = $this->resolveAutoSaveIntervalMs();

        return view('admin.encyclopedia_codex', compact('systemBook', 'articles', 'autoSaveInterval'));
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
        $validated['article_url'] = $this->generateUniqueArticleUrl($validated['article_title']);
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

        $user = $request->user();

        if ($encyclopediaCodex->isEditLockedByAnother($user)) {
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
        $validated['article_url'] = $this->generateUniqueArticleUrl($validated['article_title'], (int) $encyclopediaCodex->id);
        $validated['is_visible'] = $request->has('is_visible')
            ? $request->boolean('is_visible')
            : (bool) $encyclopediaCodex->is_visible;

        $encyclopediaCodex->update($validated);

        if ($user) {
            $editLockService->release($encyclopediaCodex, $user);
            Cache::forget($this->bufferCacheKey((int) $encyclopediaCodex->id, (int) $user->id));
        }

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_UpdatedSuccess', 'Encyclopedia Codex article updated successfully.'),
            $encyclopediaCodex->fresh()
        );
    }

    public function destroy(Request $request, EncyclopediaCodex $encyclopediaCodex): JsonResponse
    {
        $this->authoriseCodex();

        if ($request->user()) {
            Cache::forget($this->bufferCacheKey((int) $encyclopediaCodex->id, (int) $request->user()->id));
        }

        $encyclopediaCodex->delete();

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_DeletedSuccess', 'Encyclopedia Codex article deleted successfully.')
        );
    }

    /**
     * Debounced AJAX auto-save for Encyclopedia Codex articles.
     *
     * - New or unpublished draft rows (`is_visible = false`) are written directly
     *   to `encyclopedia_codex` while acquiring/refreshing the shared edit lock.
     * - Already-published articles (`is_visible = true`) are buffered in cache
     *   without modifying live canon until an explicit Update / Publish request.
     */
    public function autoSave(
        Request $request,
        EditLockService $editLockService,
        ?EncyclopediaCodex $encyclopediaCodex = null
    ): JsonResponse {
        $this->authoriseCodex();

        $validated = $request->validate([
            'article_id'       => 'nullable|integer|exists:encyclopedia_codex,id',
            'article_title'    => 'nullable|string|max:255',
            'article_category' => 'nullable|string|max:255',
            'article_text'     => 'required|string',
        ]);

        $user = $request->user();
        $cleanHtml = purify_html($validated['article_text']);
        $title = trim((string) ($validated['article_title'] ?? ''));
        $category = trim((string) ($validated['article_category'] ?? 'General')) ?: 'General';

        $target = $encyclopediaCodex;
        if (! $target && ! empty($validated['article_id'])) {
            $target = EncyclopediaCodex::find((int) $validated['article_id']);
        }

        // Case 1: Updating an existing Encyclopedia Codex article
        if ($target) {
            $heartbeat = $editLockService->heartbeat($target, $user);

            if (! $heartbeat['refreshed']) {
                return $this->jsonError(
                    lexicon('msg_EncyclopediaCodex_Locked', 'This article is currently locked by another editor.'),
                    423,
                    $heartbeat['lock']
                );
            }

            // Already-published canon: buffer changes without touching the live record
            if ($target->is_visible) {
                $bufferPayload = [
                    'article_id'       => (int) $target->id,
                    'article_title'    => $title !== '' ? $title : (string) $target->article_title,
                    'article_category' => $category,
                    'article_text'     => $cleanHtml,
                    'buffered_at'      => now()->toIso8601String(),
                ];

                Cache::put(
                    $this->bufferCacheKey((int) $target->id, (int) $user->id),
                    $bufferPayload,
                    now()->addHours(self::AUTOSAVE_BUFFER_TTL_HOURS)
                );

                return $this->jsonSuccess(
                    lexicon(
                        'msg_EncyclopediaCodex_AutoSaveBuffered',
                        'Changes auto-saved to your draft buffer. Live published canon remains unchanged until you click Update.'
                    ),
                    [
                        'id'        => (int) $target->id,
                        'mode'      => 'buffered',
                        'article'   => $target,
                        'buffer'    => $bufferPayload,
                        'edit_lock' => $heartbeat['lock'],
                    ]
                );
            }

            // Unpublished draft row: persist directly whilst keeping is_visible = false
            $resolvedTitle = $title !== '' ? $title : (string) $target->article_title;

            $target->update([
                'article_title'    => $resolvedTitle,
                'article_url'      => $this->generateUniqueArticleUrl($resolvedTitle, (int) $target->id),
                'article_category' => $category,
                'article_text'     => $cleanHtml,
                'is_visible'       => false,
            ]);

            return $this->jsonSuccess(
                lexicon('msg_EncyclopediaCodex_DraftAutoSaved', 'Draft article auto-saved successfully.'),
                [
                    'id'        => (int) $target->id,
                    'mode'      => 'draft_saved',
                    'article'   => $target->fresh(),
                    'buffer'    => null,
                    'edit_lock' => $heartbeat['lock'],
                ]
            );
        }

        // Case 2: Brand-new article draft — wait until a title is entered
        if ($title === '') {
            return $this->jsonSuccess(
                lexicon('msg_EncyclopediaCodex_WaitingForTitle', 'Waiting for an article title before creating a draft.'),
                [
                    'id'        => null,
                    'mode'      => 'waiting_for_title',
                    'article'   => null,
                    'buffer'    => null,
                    'edit_lock' => null,
                ]
            );
        }

        $draft = EncyclopediaCodex::create([
            'article_title'      => $title,
            'article_url'        => $this->generateUniqueArticleUrl($title),
            'article_category'   => $category,
            'article_text'       => $cleanHtml,
            'is_visible'         => false,
            'created_by_user_id' => $user?->id,
        ]);

        $lockResult = $user
            ? $editLockService->acquire($draft, $user)
            : ['lock' => $draft->editLockPayload()];

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_DraftAutoSaved', 'Draft article auto-saved successfully.'),
            [
                'id'        => (int) $draft->id,
                'mode'      => 'draft_saved',
                'article'   => $draft->fresh(),
                'buffer'    => null,
                'edit_lock' => $lockResult['lock'],
            ]
        );
    }

    /**
     * Retrieve any buffered auto-save snapshot for the current user on an article,
     * alongside its live edit-lock status payload.
     */
    public function getAutoSaveBuffer(Request $request, EncyclopediaCodex $encyclopediaCodex): JsonResponse
    {
        $this->authoriseCodex();

        $buffer = $request->user()
            ? Cache::get($this->bufferCacheKey((int) $encyclopediaCodex->id, (int) $request->user()->id))
            : null;

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_BufferLoaded', 'Auto-save buffer status retrieved.'),
            [
                'has_buffer' => is_array($buffer),
                'buffer'     => is_array($buffer) ? $buffer : null,
                'edit_lock'  => $encyclopediaCodex->editLockPayload(),
            ]
        );
    }

    /**
     * Discard the current user's cached auto-save buffer for an article.
     */
    public function discardAutoSaveBuffer(Request $request, EncyclopediaCodex $encyclopediaCodex): JsonResponse
    {
        $this->authoriseCodex();

        if ($request->user()) {
            Cache::forget($this->bufferCacheKey((int) $encyclopediaCodex->id, (int) $request->user()->id));
        }

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_BufferDiscarded', 'Buffered auto-save draft discarded.'),
            [
                'article_id' => (int) $encyclopediaCodex->id,
                'has_buffer' => false,
            ]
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

    /**
     * Build the brand-agnostic cache key for a user's published-article auto-save buffer.
     */
    protected function bufferCacheKey(int $articleId, int $userId): string
    {
        return "codex_autosave_buffer_{$articleId}_user_{$userId}";
    }

    /**
     * Generate a collision-free URL slug for an Encyclopedia Codex article.
     */
    protected function generateUniqueArticleUrl(string $title, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($title) ?: 'codex-article';
        $candidate = $baseSlug;
        $suffix = 2;

        while (
            EncyclopediaCodex::query()
                ->where('article_url', $candidate)
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $candidate = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Resolve the configured auto-save interval in milliseconds from cached Global Configurations.
     */
    protected function resolveAutoSaveIntervalMs(): int
    {
        try {
            $settings = Cache::rememberForever('configurations_global', static function (): array {
                return Configuration::whereNot('configuration_token', 'like', 'theme_%')
                    ->pluck('configuration_payload', 'configuration_token')
                    ->toArray();
            });
        } catch (Throwable) {
            $settings = [];
        }

        $raw = (int) ($settings['draft_autosave_interval'] ?? 30000);

        return max(5000, min(300000, $raw));
    }
}