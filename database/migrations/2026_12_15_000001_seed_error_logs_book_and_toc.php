<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Seed the /admin/error-logs system Book and Command & Governance drawer link.
     */
    public function up(): void
    {
        if (Schema::hasTable('books')) {
            $referenceGridId = DB::table('books')
                ->where('book_url', '/admin/audit-logs')
                ->value('grid_id')
                ?? DB::table('grids')->orderBy('id')->value('id');

            if ($referenceGridId !== null && ! DB::table('books')->where('book_url', '/admin/error-logs')->exists()) {
                DB::table('books')->insert([
                    'grid_id' => $referenceGridId,
                    'book_title' => 'Error Log Viewer',
                    'book_url' => '/admin/error-logs',
                    'is_published' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        if (Schema::hasTable('table_of_contents') && ! DB::table('table_of_contents')->where('destination_url', '/admin/error-logs')->exists()) {
            DB::table('table_of_contents')->insert([
                'parent_entry_id' => null,
                'translation_code_key' => 'admin_label_ErrorLogs',
                'destination_url' => '/admin/error-logs',
                'display_location' => 'drawer',
                'access_clearance' => 'admin',
                'required_permission' => 'view_audit_logs',
                'window_target' => '_self',
                'group_title' => 'Command & Governance',
                'group_sort_order' => 20,
                'entry_sort_order' => 70,
                'is_visible' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            Cache::forget('table_of_contents_all_array');
        }
    }

    /**
     * Reverse the seeded Error Log Viewer Book and Table of Contents entry.
     */
    public function down(): void
    {
        if (Schema::hasTable('table_of_contents')) {
            DB::table('table_of_contents')
                ->where('destination_url', '/admin/error-logs')
                ->delete();

            Cache::forget('table_of_contents_all_array');
        }

        if (Schema::hasTable('books')) {
            DB::table('books')
                ->where('book_url', '/admin/error-logs')
                ->delete();
        }
    }
};
