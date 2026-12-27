<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\RouteAliasService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stage 1 (Pre-Dispatch) Route Alias middleware.
 *
 * Prepended globally before Laravel's router matches routes so incoming alias
 * URLs (static, prefix, or parameterised) are rewritten to their canonical
 * internal path whilst bypassing reserved and cryptographically signed URLs.
 */
class RewriteAliasedRoute
{
    public const ATTR_REWRITTEN = '_route_alias_rewritten';

    public const ATTR_ORIGINAL_PATH = '_route_alias_original_path';

    public function __construct(
        protected RouteAliasService $routeAliasService
    ) {}

    /**
     * Rewrite matched inbound alias paths before route dispatch.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $originalPath = $request->getPathInfo();

        if ($originalPath === '/' || $this->routeAliasService->isReservedPath($originalPath)) {
            return $next($request);
        }

        $match = $this->routeAliasService->resolveInbound($originalPath);
        if ($match === null) {
            return $next($request);
        }

        $canonicalPath = $match['canonical_path'];
        $queryString = $request->getQueryString();
        $rewrittenUri = $canonicalPath.($queryString !== null && $queryString !== '' ? '?'.$queryString : '');

        $request->server->set('REQUEST_URI', $rewrittenUri);
        $request->attributes->set(self::ATTR_REWRITTEN, true);
        $request->attributes->set(self::ATTR_ORIGINAL_PATH, $originalPath);

        // Reset Symfony's memoised pathInfo/requestUri while preserving the same Request instance
        $request->initialize(
            $request->query->all(),
            $request->request->all(),
            $request->attributes->all(),
            $request->cookies->all(),
            $request->files->all(),
            $request->server->all(),
            $request->getContent()
        );

        return $next($request);
    }
}
