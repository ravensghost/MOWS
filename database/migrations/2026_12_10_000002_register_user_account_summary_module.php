<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Register the user_account_summary module and attach it to /bio's sidebar slot
     * (sort order 1, between persona_portrait and the user chronological register).
     */
    public function up(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $now = now();

        DB::transaction(function () use ($now): void {
            $existingModule = DB::table('modules')
                ->where('module_token', 'user_account_summary')
                ->first();

            $defaults = json_encode([
                'title' => 'Account & Status',
            ]);

            if ($existingModule) {
                $moduleId = $existingModule->id;
                DB::table('modules')
                    ->where('id', $moduleId)
                    ->update([
                        'module_title' => 'User Account & Status',
                        'module_default_settings' => $defaults,
                        'updated_at' => $now,
                    ]);
            } else {
                $moduleId = DB::table('modules')->insertGetId([
                    'module_title' => 'User Account & Status',
                    'module_token' => 'user_account_summary',
                    'module_default_settings' => $defaults,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (! Schema::hasTable('books') || ! Schema::hasTable('book_modules') || ! Schema::hasTable('grid_modules')) {
                return;
            }

            $bioBook = DB::table('books')->where('book_url', '/bio')->first();
            if (! $bioBook || ! $bioBook->grid_id) {
                return;
            }

            $alreadyAttached = DB::table('book_modules')
                ->where('book_id', $bioBook->id)
                ->where('module_id', $moduleId)
                ->exists();

            if ($alreadyAttached) {
                return;
            }

            $sidebarCell = DB::table('grid_modules')
                ->where('grid_id', $bioBook->grid_id)
                ->whereRaw('LOWER(grid_module_title) = ?', ['sidebar'])
                ->first();

            $targetCellId = $sidebarCell?->id
                ?? DB::table('grid_modules')
                    ->where('grid_id', $bioBook->grid_id)
                    ->orderBy('grid_module_sort_order')
                    ->value('id');

            if ($targetCellId) {
                DB::table('book_modules')->insert([
                    'book_id' => $bioBook->id,
                    'module_id' => $moduleId,
                    'grid_module_id' => $targetCellId,
                    'module_sort_order' => 1,
                    'book_config' => $defaults,
                    'access_clearance' => null,
                    'is_visible' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        Cache::forget('module_manifest');
        Cache::forget('mows_widget_manifest');
    }

    /**
     * Detach and remove the user_account_summary module.
     */
    public function down(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $moduleId = DB::table('modules')
            ->where('module_token', 'user_account_summary')
            ->value('id');

        if ($moduleId) {
            if (Schema::hasTable('book_modules')) {
                DB::table('book_modules')->where('module_id', $moduleId)->delete();
            }
            DB::table('modules')->where('id', $moduleId)->delete();
        }

        Cache::forget('module_manifest');
    }
};