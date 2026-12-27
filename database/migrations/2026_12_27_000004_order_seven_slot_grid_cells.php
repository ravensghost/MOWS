<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('grids') || ! Schema::hasTable('grid_modules')) {
            return;
        }

        $slotOrderMap = [
            'header' => 0,
            'nav' => 1,
            'page_header' => 2,
            'page_action' => 3,
            'footer' => 990,
            'code' => 999,
        ];

        $gridIds = DB::table('grids')->pluck('id');

        foreach ($gridIds as $gridId) {
            $cells = DB::table('grid_modules')
                ->where('grid_id', $gridId)
                ->orderBy('grid_module_sort_order')
                ->orderBy('id')
                ->get();

            $contentCursor = 10;

            foreach ($cells as $cell) {
                $key = strtolower(trim((string) $cell->grid_module_title));

                if (array_key_exists($key, $slotOrderMap)) {
                    $targetOrder = $slotOrderMap[$key];
                } else {
                    $targetOrder = $contentCursor;
                    $contentCursor += 10;
                }

                if ((int) $cell->grid_module_sort_order !== $targetOrder) {
                    DB::table('grid_modules')
                        ->where('id', $cell->id)
                        ->update(['grid_module_sort_order' => $targetOrder]);
                }
            }
        }
    }

    public function down(): void
    {
        // Ordering normalisation — intentionally non-destructive on rollback.
    }
};
