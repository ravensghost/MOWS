<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Module;
use Illuminate\Support\Facades\Cache;

/**
 * Flushes the cached module manifest whenever a Grid Module is saved or deleted.
 */
final class ModuleObserver
{
    public function saved(Module $module): void
    {
        $this->flushModuleCache();
    }

    public function deleted(Module $module): void
    {
        $this->flushModuleCache();
    }

    private function flushModuleCache(): void
    {
        Cache::forget('modules_manifest');

        if (defined(Module::class.'::CACHE_KEY')) {
            Cache::forget(Module::CACHE_KEY);
        }
    }
}
