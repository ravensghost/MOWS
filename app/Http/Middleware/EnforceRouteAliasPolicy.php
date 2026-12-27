<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\RouteAlias;
use App\Models\User;
use App\Services\EmergencyAccessService;
use App\Services\RouteAliasService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stage 2 (Post-StartSession) Route Alias policy middleware.
 *
 * Enforces two behaviours on direct hits to masked canonical URLs:
 * 1. Admin obscurity + Webmaster anti-lockout: returns HTTP 404 to guests and
 *    non-Webmasters probing a masked `/admin/*` URL, whilst keeping canonical
 *    `/admin/*` accessible to authenticated Webmasters (and active emergency sessions).
 * 2. Public SEO hygiene: redirects safe `GET`/`HEAD` requests to masked public
 *    canonical URLs with HTTP 301 when `is_redirect_canonical` is enabled.
 */
class EnforceRouteAliasPolicy
{
    public function __construct(
        protected RouteAliasService $routeAliasService,
        protected EmergencyAccessService $emergencyAccessService
    ) {}

    /**
     * Enforce admin obscurity and public 301 canonical redirects after session auth resolves.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Requests that arrived via their active alias pass straight through
        if ($request->attributes->get(RewriteAliasedRoute::ATTR_REWRITTEN, false) === true) {
            return $next($request);
        }

        $currentPath = RouteAlias::normalisePath($request->getPathInfo());
        if ($currentPath === '/' || $this->routeAliasService->isReservedPath($currentPath)) {
            return $next($request);
        }

        $match = $this->routeAliasService->findActiveAliasForCanonical($currentPath);
        if ($match === null) {
            return $next($request);
        }

        $isAdminPath = strcasecmp($currentPath, '/admin') === 0
            || stripos($currentPath, '/admin/') === 0;

        if ($isAdminPath) {
            $user = $request->user();
            $isWebmaster = $user instanceof User && (
                $user->role === 'webmaster'
                || $user->hasRole('webmaster')
                || $this->emergencyAccessService->hasActiveSession($request, $user)
            );

            if (! $isWebmaster) {
                abort(404);
            }

            return $next($request);
        }

        if (! empty($match['alias']['is_redirect_canonical']) && $request->isMethodSafe()) {
            $queryString = $request->getQueryString();
            $target = $match['alias_path'].($queryString !== null && $queryString !== '' ? '?'.$queryString : '');

            return redirect()->to($target, 301);
        }

        return $next($request);
    }
}
