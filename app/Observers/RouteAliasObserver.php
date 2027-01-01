<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\RouteAlias;
use Illuminate\Support\Facades\Cache;

/**
 * Flushes the compiled plain-array route_aliases cache whenever a RouteAlias
 * is saved or deleted.
 */
final class RouteAliasObserver
{
    public function saved(RouteAlias $routeAlias): void
    {
        $this->flushRouteAliasCache();
    }

    public function deleted(RouteAlias $routeAlias): void
    {
        $this->flushRouteAliasCache();
    }

    private function flushRouteAliasCache(): void
    {
        Cache::forget('route_aliases');

        if (defined(RouteAlias::class.'::CACHE_KEY')) {
            Cache::forget(RouteAlias::CACHE_KEY);
        }
    }
}
