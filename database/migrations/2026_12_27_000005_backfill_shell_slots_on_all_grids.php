<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ensure every existing Grid has the 6 universal shell chrome slots
     * (header, nav, page_header, page_action, footer, code) so
     * <x-grid-wrapper> renders the site header, navigation, and footer
     * across custom public and sidebar grids (e.g. Home Page, Side-by-Side,
     * Reverse Sidebar) as well as standard grids.
     */
    public function up(): void
    {
        if (! Schema::hasTable('grids') || ! Schema::hasTable('grid_modules')) {
            return;
        }

        $shellSlots = [
            'header' => ['column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 0],
            'nav' => ['column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 1],
            'page_header' => ['column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 2],
            'page_action' => ['column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 3],
            'footer' => ['column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 990],
            'code' => ['column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 999],
        ];

        $now = now();
        $gridIds = DB::table('grids')->pluck('id');

        foreach ($gridIds as $gridId) {
            $existingSlots = DB::table('grid_modules')
                ->where('grid_id', $gridId)
                ->pluck('grid_module_title')
                ->map(static fn ($title): string => strtolower(trim((string) $title)))
                ->all();

            foreach ($shellSlots as $slotTitle => $defaults) {
                if (in_array($slotTitle, $existingSlots, true)) {
                    continue;
                }

                DB::table('grid_modules')->insert([
                    'grid_id' => $gridId,
                    'grid_module_title' => $slotTitle,
                    'column_span' => $defaults['column_span'],
                    'row_span' => $defaults['row_span'],
                    'grid_module_sort_order' => $defaults['grid_module_sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Non-destructive: do not strip live shell slots on rollback.
    }
};
