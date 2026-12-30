<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MediaCredit;
use App\Models\User;
use App\Services\MediaStorageService;
use App\Services\PackBridgeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Permission-gated delivery controller for Dual-Zone Private Storage assets
 * served via GET /media/secure/{path}.
 *
 * Enforces deterministic ownership resolution:
 * - Rejects path traversal, null bytes, and malformed paths with 404.
 * - Resolves `core/*` paths directly in Blank Core.
 * - Dispatches all non-core scopes to PackBridgeService::canAccessPrivateMedia(),
 *   failing closed with HTTP 403 whenever denied or unclaimed.
 */
class SecureMediaController extends Controller
{
    public function __construct(
        protected MediaStorageService $mediaStorage,
        protected PackBridgeService $packBridge
    ) {}

    /**
     * Stream a local private media asset or 302-redirect to a signed S3 temporary URL.
     */
    public function show(Request $request, string $path): StreamedResponse|RedirectResponse
    {
        if (
            $path === ''
            || str_contains($path, "\0")
            || str_contains($path, '\\')
            || str_starts_with($path, '/')
        ) {
            abort(404);
        }

        $segments = explode('/', $path);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                abort(404);
            }
        }

        // Enforce deterministic {owner_scope}/{record_id}/{filename} convention
        if (count($segments) < 3) {
            abort(404);
        }

        $normalisedRelative = implode('/', $segments);
        $ownerScope = strtolower($segments[0]);
        $user = $request->user();

        if (! $this->isAuthorisedForScope($user, $ownerScope, $normalisedRelative)) {
            abort(403, lexicon('msg_Media_PrivateAccessDenied', 'You do not have clearance to view this private media asset.'));
        }

        $response = $this->mediaStorage->buildPrivateResponse($normalisedRelative);

        if ($response === null) {
            abort(404);
        }

        return $response;
    }

    /**
     * Resolve clearance for Blank Core (`core/*`) directly, or fail closed via PackBridgeService.
     */
    protected function isAuthorisedForScope(?User $user, string $ownerScope, string $normalisedRelative): bool
    {
        if ($ownerScope === 'core') {
            if (! $user instanceof User) {
                return false;
            }

            if (
                $user->can('manage_assets')
                || $user->can('access_admin')
                || $user->can('manage_configurations')
            ) {
                return true;
            }

            // Allow the original uploader to access their own Core private import
            $canonicalUri = 'private/media/'.$normalisedRelative;

            return MediaCredit::where('media_uri', $canonicalUri)
                ->where('uploaded_by_user_id', $user->id)
                ->exists();
        }

        // All non-Core scopes delegate to active Track 2 providers; fail closed on false or null (unclaimed)
        return $this->packBridge->canAccessPrivateMedia($user, $normalisedRelative) === true;
    }
}
