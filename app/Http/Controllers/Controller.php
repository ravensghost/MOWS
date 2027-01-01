<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Grid;
use App\Models\GridModule;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Base application controller providing standardised authorisation,
 * 4-key AJAX JSON responses, optimistic concurrency guards, core recovery
 * allowlists, self-healing system Book loading, and cache invalidation helpers.
 */
abstract class Controller
{
    /**
     * Explicit Blank Core allowlist of recovery Books and navigation links
     * locked against accidental deletion, unpublishing, or hiding via the UI.
     *
     * @var array<int, string>
     */
    public const CORE_RECOVERY_BOOK_URLS = [
        '/',
        '/dashboard',
        '/admin/command-centre',
        '/admin/books',
        '/admin/books-grid-builder',
        '/admin/table-of-contents',
        '/admin/table-of-contents/options',
        '/admin/users',
        '/admin/access-clearance-roles',
        '/admin/configurations',
        '/admin/thematic-bindings',
        '/admin/lexicon-codex',
        '/admin/audit-logs',
        '/admin/error-logs',
        '/admin/content-reports',
    ];

    /**
     * Reserved route prefixes that custom Books must never collide with.
     *
     * @var array<int, string>
     */
    public const RESERVED_BOOK_PREFIXES = [
        '/setup',
        '/login',
        '/register',
        '/logout',
        '/forgot-password',
        '/reset-password',
        '/verify-email',
        '/confirm-password',
        '/email',
        '/password',
        '/emergency-session',
        '/api',
        '/media',
        '/form',
        '/up',
        '/admin',
        '/folios',
        '/correspondence',
        '/reports',
    ];

    /**
     * Determine whether a URL belongs to the locked Blank Core recovery allowlist.
     */
    protected function isCoreRecoveryBookUrl(string $url): bool
    {
        $normalised = strtolower(Book::normaliseUrl($url));

        // [FUTURE: Track 1 | Feature Pack Loader] Query PackBridgeService for active pack-owned /admin/* routes (locked while active, hidden on non-destructive uninstall, removable on Purge Data).
        return in_array($normalised, self::CORE_RECOVERY_BOOK_URLS, true);
    }

    /**
     * Determine whether a URL collides with a reserved system route prefix.
     */
    protected function isReservedBookUrl(string $url): bool
    {
        $normalised = strtolower(Book::normaliseUrl($url));

        foreach (self::RESERVED_BOOK_PREFIXES as $prefix) {
            if ($normalised === $prefix || str_starts_with($normalised, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verify that the authenticated user holds at least one of the required Spatie permissions.
     *
     * @param  string|array<int, string>  $permissions
     */
    protected function authoriseAccess(
        string|array $permissions,
        string $lexiconKey = 'msg_common_Unauthorised',
        string $fallbackMessage = 'Unauthorised action.'
    ): void {
        $user = auth()->user();

        $isAuthorised = $user && collect((array) $permissions)->contains(
            fn (string $permission): bool => $user->can($permission)
        );

        abort_unless($isAuthorised, 403, lexicon($lexiconKey, $fallbackMessage));
    }

    /**
     * Enforce a lightweight `updated_at` optimistic concurrency check on Admin Builder
     * mutations so concurrent staff edits cannot silently overwrite newer changes.
     *
     * Returns an HTTP 409 Conflict JSON response when the submitted timestamp is stale,
     * or `null` when the request may proceed.
     */
    // [FUTURE: Track 1 | Form Requests Extraction] Mirror this timestamp guard inside app/Rules/OptimisticConcurrency.php once dedicated Form Requests are extracted.
    protected function checkOptimisticConcurrency(
        Request $request,
        Model $model,
        string $field = 'expected_updated_at',
        string $lexiconKey = 'msg_common_ConcurrencyConflict',
        string $fallbackMessage = 'This record was modified by another administrator since you opened it. Please refresh the page and try again.'
    ): ?JsonResponse {
        $expectedRaw = trim((string) $request->input($field, ''));
        if ($expectedRaw === '') {
            return null;
        }

        $currentRaw = $model->getAttribute('updated_at');
        if ($currentRaw === null || $currentRaw === '') {
            return null;
        }

        try {
            $current = $currentRaw instanceof DateTimeInterface
                ? Carbon::instance($currentRaw)
                : Carbon::parse((string) $currentRaw);
        } catch (Throwable) {
            return null;
        }

        try {
            $expected = Carbon::parse($expectedRaw);
        } catch (Throwable) {
            return $this->jsonError(
                lexicon($lexiconKey, $fallbackMessage),
                409,
                [
                    'conflict' => true,
                    'current_updated_at' => $current->toIso8601String(),
                ]
            );
        }

        if ($expected->getTimestamp() !== $current->getTimestamp()) {
            return $this->jsonError(
                lexicon($lexiconKey, $fallbackMessage),
                409,
                [
                    'conflict' => true,
                    'current_updated_at' => $current->toIso8601String(),
                ]
            );
        }

        return null;
    }

    /**
     * Return a standardised 4-key AJAX JSON success response, unwrapping
     * JsonResource / ResourceCollection payloads cleanly without double-wrapping.
     */
    protected function jsonSuccess(
        string $message,
        mixed $data = null,
        ?string $redirect = null,
        int $statusCode = 200
    ): JsonResponse {
        $resolvedData = $data;

        if ($data instanceof ResourceCollection || $data instanceof JsonResource) {
            $resolvedData = $data->response()->getData(true);
        }

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => $resolvedData,
            'redirect' => $redirect,
        ], $statusCode);
    }

    /**
     * Return a standardised 4-key AJAX JSON error response.
     */
    protected function jsonError(
        string $message,
        int $statusCode = 422,
        mixed $data = null,
        ?string $redirect = null
    ): JsonResponse {
        return response()->json([
            'status' => 'error',
            'message' => $message,
            'data' => $data,
            'redirect' => $redirect,
        ], $statusCode);
    }

    /**
     * Load the published system Book and its full Grid layout for an administrative view.
     *
     * Self-heals with an in-memory fallback Book, 7-slot Grid, and canonical Zone Layout Profile
     * if the database record or its assigned Grid was accidentally removed or unpublished,
     * preventing Command Centre lockouts.
     *
     * @param  string|array<int, string>  $urls
     */
    protected function loadSystemBook(string|array $urls): Book
    {
        $book = Book::forUrl($urls)
            ->publishedWithLayout()
            ->first();

        if ($book instanceof Book && $book->grid && $book->grid->gridModules->isNotEmpty()) {
            return $book;
        }

        $primaryUrl = is_array($urls)
            ? Book::normaliseUrl((string) ($urls[0] ?? '/admin/command-centre'))
            : Book::normaliseUrl($urls);

        Log::warning("System Book self-healing fallback activated for [{$primaryUrl}].");

        $fallbackGrid = new Grid([
            'grid_title' => 'System Recovery Fallback Grid',
            'grid_synopsis' => 'In-memory fallback grid preventing administrative lockout.',
        ]);

        $fallbackSlots = collect([
            new GridModule(['grid_module_title' => 'header', 'column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 0]),
            new GridModule(['grid_module_title' => 'nav', 'column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 1]),
            new GridModule(['grid_module_title' => 'page_header', 'column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 2]),
            new GridModule(['grid_module_title' => 'page_action', 'column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 3]),
            new GridModule(['grid_module_title' => 'Top', 'column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 4]),
            new GridModule(['grid_module_title' => 'content', 'column_span' => 12, 'row_span' => 12, 'grid_module_sort_order' => 5]),
            new GridModule(['grid_module_title' => 'Middle', 'column_span' => 12, 'row_span' => 4, 'grid_module_sort_order' => 6]),
            new GridModule(['grid_module_title' => 'Bottom', 'column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 7]),
            new GridModule(['grid_module_title' => 'footer', 'column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 8]),
            new GridModule(['grid_module_title' => 'code', 'column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 9]),
        ]);

        $fallbackGrid->setRelation('gridModules', $fallbackSlots);

        if ($book instanceof Book) {
            $book->setRelation('grid', $fallbackGrid);

            return $book;
        }

        $fallbackBook = new Book([
            'book_title' => 'System Recovery',
            'book_url' => $primaryUrl,
            'is_published' => true,
        ]);
        $fallbackBook->setAttrs(Book::defaultLayoutAttributesForUrl($primaryUrl));
        $fallbackBook->setRelation('grid', $fallbackGrid);
        $fallbackBook->setRelation('modules', collect());

        return $fallbackBook;
    }

    /**
     * Flush one or more application cache keys, signalling in-memory lexicon resets when needed.
     *
     * @param  string|array<int, string>  $keys
     */
    protected function forgetCaches(string|array $keys): void
    {
        foreach ((array) $keys as $key) {
            Cache::forget($key);

            if ($key === 'lexicon_codex') {
                app()->instance('_lexicon_cache_invalidated', true);
            }
        }
    }
}
