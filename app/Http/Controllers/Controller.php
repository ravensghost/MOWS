<?php

namespace App\Http\Controllers;

use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

abstract class Controller
{
    /**
     * Verify that the authenticated user holds at least one of the required Spatie permissions.
     */
    protected function authoriseAccess(
        string|array $permissions,
        string $lexiconKey = 'msg_common_Unauthorised',
        string $fallbackMessage = 'Unauthorised action.'
    ): void {
        $user = auth()->user();

        $isAuthorised = $user && collect((array)$permissions)->contains(
            fn (string $permission): bool => $user->can($permission)
        );

        abort_unless($isAuthorised, 403, lexicon($lexiconKey,$fallbackMessage));
    }

    /**
     * Return a standardised 4-key MOWS AJAX JSON success response.
     */
    protected function jsonSuccess(
        string $message,
        mixed $data = null,
        ?string $redirect = null,
        int $statusCode = 200
    ): JsonResponse {
        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => $data,
            'redirect' => $redirect,
        ], $statusCode);
    }

    /**
     * Return a standardised 4-key MOWS AJAX JSON error response.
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
     */
    protected function loadSystemBook(string|array $urls): Book
    {
        return Book::forUrl($urls)
            ->publishedWithLayout()
            ->firstOrFail();
    }

    /**
     * Flush one or more application cache keys.
     */
    protected function forgetCaches(string|array $keys): void
    {
        foreach ((array) $keys as$key) {
            Cache::forget($key);
        }
    }
}<?php

namespace App\Http\Controllers;

use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

abstract class Controller
{
    /**
     * Verify that the authenticated user holds at least one of the required Spatie permissions.
     */
    protected function authoriseAccess(
        string|array $permissions,
        string $lexiconKey = 'msg_common_Unauthorised',
        string $fallbackMessage = 'Unauthorised action.'
    ): void {
        $user = auth()->user();

        $isAuthorised = $user && collect((array)$permissions)->contains(
            fn (string $permission): bool => $user->can($permission)
        );

        abort_unless($isAuthorised, 403, lexicon($lexiconKey,$fallbackMessage));
    }

    /**
     * Return a standardised 4-key MOWS AJAX JSON success response.
     */
    protected function jsonSuccess(
        string $message,
        mixed $data = null,
        ?string $redirect = null,
        int $statusCode = 200
    ): JsonResponse {
        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => $data,
            'redirect' => $redirect,
        ], $statusCode);
    }

    /**
     * Return a standardised 4-key MOWS AJAX JSON error response.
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
     */
    protected function loadSystemBook(string|array $urls): Book
    {
        return Book::forUrl($urls)
            ->publishedWithLayout()
            ->firstOrFail();
    }

    /**
     * Flush one or more application cache keys.
     */
    protected function forgetCaches(string|array $keys): void
    {
        foreach ((array) $keys as$key) {
            Cache::forget($key);
        }
    }
}