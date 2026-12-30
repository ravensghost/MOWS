<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\PackBridgeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-level Feature Pack & sub-pillar gate (`middleware('feature:{pack_slug}')`
 * or `middleware('feature:{pack_slug}.{sub_pillar}')`).
 *
 * Returns a clean HTTP 404 whenever the requested pack or sub-pillar is disabled
 * or uninstalled, without scattering toggle checks inside controllers.
 */
class EnsureFeatureEnabled
{
    public function __construct(
        protected PackBridgeService $packBridge
    ) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $trimmed = strtolower(trim($feature));
        if ($trimmed === '') {
            abort(404);
        }

        $packSlug = $trimmed;
        $subPillar = null;

        if (str_contains($trimmed, '.')) {
            [$packSlug, $subPillar] = explode('.', $trimmed, 2);
        }

        if (! $this->packBridge->isFeatureEnabled($packSlug, $subPillar)) {
            abort(404);
        }

        return $next($request);
    }
}
