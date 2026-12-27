<?php

declare(strict_types=1);

use App\Models\Book;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('books') || ! Schema::hasTable('book_attributes')) {
            return;
        }

        $now = now();

        // 1. Seed missing per-page layout flags + default access_clearance on all existing Books
        $books = DB::table('books')->select('id', 'book_url')->get();

        foreach ($books as $book) {
            $defaults = Book::defaultLayoutAttributesForUrl((string) $book->book_url);
            $defaults['access_clearance'] = 'public';

            $existingKeys = DB::table('book_attributes')
                ->where('book_id', $book->id)
                ->pluck('attribute_key')
                ->all();

            foreach ($defaults as $key => $value) {
                if (in_array($key, $existingKeys, true)) {
                    continue;
                }

                DB::table('book_attributes')->insert([
                    'book_id' => $book->id,
                    'attribute_key' => $key,
                    'attribute_value' => $value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 2. Ensure core Grids carry the 7 reserved shell slots without disturbing legacy slots before Stage 4
        if (! Schema::hasTable('grids') || ! Schema::hasTable('grid_modules')) {
            return;
        }

        $coreGridTitles = [
            'Default Blank Core Grid',
            'Full Width',
            '2 Block',
            '3 Block',
            'Dashboard',
        ];

        $coreGridIds = DB::table('grids')
            ->whereIn('grid_title', $coreGridTitles)
            ->pluck('id');

        foreach ($coreGridIds as $gridId) {
            $existingSlots = DB::table('grid_modules')
                ->where('grid_id', $gridId)
                ->pluck('grid_module_title')
                ->map(static fn ($title): string => strtolower(trim((string) $title)))
                ->all();

            $sortOrder = (int) (DB::table('grid_modules')->where('grid_id', $gridId)->max('grid_module_sort_order') ?? -1);

            foreach (Book::RESERVED_SHELL_SLOTS as $slotTitle) {
                if (in_array(strtolower($slotTitle), $existingSlots, true)) {
                    continue;
                }

                $sortOrder++;

                DB::table('grid_modules')->insert([
                    'grid_id' => $gridId,
                    'grid_module_title' => $slotTitle,
                    'column_span' => 12,
                    'row_span' => 1,
                    'grid_module_sort_order' => $sortOrder,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Additive data backfill — intentionally non-destructive on rollback.
    }
};
