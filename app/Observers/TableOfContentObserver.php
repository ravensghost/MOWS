<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use Illuminate\Support\Facades\Cache;

/**
 * Flushes cached Table of Contents navigation and group-label arrays
 * whenever navigation links or parameters are saved or deleted.
 */
final class TableOfContentObserver
{
    public function saved(TableOfContent|TableOfContentParameter $model): void
    {
        $this->flushNavigationCaches();
    }

    public function deleted(TableOfContent|TableOfContentParameter $model): void
    {
        $this->flushNavigationCaches();
    }

    private function flushNavigationCaches(): void
    {
        if (defined(TableOfContent::class.'::CACHE_KEY')) {
            Cache::forget(TableOfContent::CACHE_KEY);
        }

        if (defined(TableOfContentParameter::class.'::CACHE_KEY')) {
            Cache::forget(TableOfContentParameter::CACHE_KEY);
        }

        Cache::forget('table_of_contents_all_array');
    }
}
