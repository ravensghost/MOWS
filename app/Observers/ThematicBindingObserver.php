<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\ThematicBinding;
use Illuminate\Support\Facades\Cache;

/**
 * Flushes the cached global default skin payload whenever a ThematicBinding
 * record is saved or deleted.
 */
final class ThematicBindingObserver
{
    public function saved(ThematicBinding $thematicBinding): void
    {
        $this->flushSkinCache();
    }

    public function deleted(ThematicBinding $thematicBinding): void
    {
        $this->flushSkinCache();
    }

    private function flushSkinCache(): void
    {
        Cache::forget('skin_default');

        if (defined(ThematicBinding::class.'::CACHE_KEY')) {
            Cache::forget(ThematicBinding::CACHE_KEY);
        }
    }
}
