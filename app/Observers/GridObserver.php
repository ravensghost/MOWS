<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Grid;
use App\Models\GridModule;
use Illuminate\Support\Facades\Cache;

/**
 * Handles cache invalidation for Grids and touches the parent Grid timestamp
 * whenever a child GridModule cell is modified or deleted.
 */
final class GridObserver
{
    public function saved(Grid|GridModule $model): void
    {
        $this->flushGridCaches($model);
    }

    public function deleted(Grid|GridModule $model): void
    {
        $this->flushGridCaches($model);
    }

    private function flushGridCaches(Grid|GridModule $model): void
    {
        Cache::forget('grids_layout_index');

        if ($model instanceof GridModule && $model->grid_id) {
            Grid::whereKey($model->grid_id)->update(['updated_at' => now()]);
        }
    }
}
