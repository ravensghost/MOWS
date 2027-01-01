<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\RouteAlias;
use App\Services\RouteAliasService;
use Illuminate\Support\Facades\Cache;

/**
 * Flushes the compiled plain-array route_aliases cache and in-memory
 * RouteAliasService cache whenever a RouteAlias is saved or deleted.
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
        Cache::forget(RouteAlias::CACHE_KEY);

        if (app()->bound(RouteAliasService::class)) {
            app(RouteAliasService::class)->resetMemory();
        }
    }
}
