<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Migrate Core Site Builder tables to native MySQL 8 JSON settings columns
     * and explicit typed layout / header-visibility columns, then drop legacy EAV tables.
     */
    public function up(): void
    {
        // 1. Books: add native JSON settings + 6 typed layout flag columns
        if (Schema::hasTable('books')) {
            Schema::table('books', static function (Blueprint $table): void {
                if (! Schema::hasColumn('books', 'settings')) {
                    $table->json('settings')->nullable();
                }
                if (! Schema::hasColumn('books', 'container_width')) {
                    $table->string('container_width', 32)->default('default');
                }
                if (! Schema::hasColumn('books', 'nav_orientation')) {
                    $table->string('nav_orientation', 32)->default('horizontal');
                }
                if (! Schema::hasColumn('books', 'dock_edge')) {
                    $table->string('dock_edge', 16)->default('left');
                }
                if (! Schema::hasColumn('books', 'mobile_nav_mode')) {
                    $table->string('mobile_nav_mode', 32)->default('drawer');
                }
                if (! Schema::hasColumn('books', 'drawer_button_pos')) {
                    $table->string('drawer_button_pos', 16)->default('start');
                }
                if (! Schema::hasColumn('books', 'drawer_open_edge')) {
                    $table->string('drawer_open_edge', 16)->default('left');
                }
            });
        }

        // 2. Book Modules: add native JSON settings column
        if (Schema::hasTable('book_modules') && ! Schema::hasColumn('book_modules', 'settings')) {
            Schema::table('book_modules', static function (Blueprint $table): void {
                $table->json('settings')->nullable();
            });
        }

        // 3. Modules: add native JSON default_settings column
        if (Schema::hasTable('modules') && ! Schema::hasColumn('modules', 'default_settings')) {
            Schema::table('modules', static function (Blueprint $table): void {
                $table->json('default_settings')->nullable();
            });
        }

        // 4. Thematic Bindings: add native JSON settings + typed per-skin header visibility toggles
        if (Schema::hasTable('thematic_bindings')) {
            Schema::table('thematic_bindings', static function (Blueprint $table): void {
                if (! Schema::hasColumn('thematic_bindings', 'settings')) {
                    $table->json('settings')->nullable();
                }
                if (! Schema::hasColumn('thematic_bindings', 'header_show_banner')) {
                    $table->boolean('header_show_banner')->default(true);
                }
                if (! Schema::hasColumn('thematic_bindings', 'header_show_logo')) {
                    $table->boolean('header_show_logo')->default(true);
                }
                if (! Schema::hasColumn('thematic_bindings', 'header_show_title')) {
                    $table->boolean('header_show_title')->default(true);
                }
            });
        }

        // 5. Migrate legacy EAV book_attributes into typed columns + books.settings JSON
        if (Schema::hasTable('book_attributes') && Schema::hasTable('books')) {
            $typedMap = [
                'container_width' => 'container_width',
                'nav_orientation' => 'nav_orientation',
                'dock_edge' => 'dock_edge',
                'mobile_nav_mode' => 'mobile_nav_mode',
                'drawer_button_pos' => 'drawer_button_pos',
                'drawer_open_edge' => 'drawer_open_edge',
            ];

            $grouped = DB::table('book_attributes')->get()->groupBy('book_id');

            foreach ($grouped as $bookId => $rows) {
                $update = [];
                $settings = [];

                foreach ($rows as $row) {
                    $key = (string) ($row->attribute_key ?? '');
                    $value = $row->attribute_value ?? null;

                    if ($key === '') {
                        continue;
                    }

                    if (isset($typedMap[$key]) && is_string($value) && trim($value) !== '') {
                        $trimmed = trim($value);
                        if ($key === 'container_width') {
                            $trimmed = match ($trimmed) {
                                'w-full' => 'full',
                                'max-w-container' => 'boxed',
                                'default', 'full', 'boxed' => $trimmed,
                                default => 'default',
                            };
                        }
                        $update[$typedMap[$key]] = $trimmed;
                    } else {
                        $settings[$key] = $value;
                    }
                }

                if ($settings !== []) {
                    $update['settings'] = json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }

                if ($update !== []) {
                    DB::table('books')->where('id', $bookId)->update($update);
                }
            }
        }

        // 6. Migrate legacy EAV book_module_attributes into book_modules.settings JSON
        if (Schema::hasTable('book_module_attributes') && Schema::hasTable('book_modules')) {
            $grouped = DB::table('book_module_attributes')->get()->groupBy('book_module_id');

            foreach ($grouped as $bookModuleId => $rows) {
                $settings = [];
                foreach ($rows as $row) {
                    $key = (string) ($row->attribute_key ?? '');
                    if ($key !== '') {
                        $settings[$key] = $row->attribute_value ?? null;
                    }
                }

                if ($settings !== []) {
                    DB::table('book_modules')->where('id', $bookModuleId)->update([
                        'settings' => json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    ]);
                }
            }
        }

        // 7. Migrate legacy EAV module_attributes into modules.default_settings JSON
        if (Schema::hasTable('module_attributes') && Schema::hasTable('modules')) {
            $grouped = DB::table('module_attributes')->get()->groupBy('module_id');

            foreach ($grouped as $moduleId => $rows) {
                $defaults = [];
                foreach ($rows as $row) {
                    $key = (string) ($row->attribute_key ?? '');
                    if ($key !== '') {
                        $defaults[$key] = $row->attribute_value ?? null;
                    }
                }

                if ($defaults !== []) {
                    DB::table('modules')->where('id', $moduleId)->update([
                        'default_settings' => json_encode($defaults, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    ]);
                }
            }
        }

        // 8. Drop retired EAV tables
        Schema::dropIfExists('book_attributes');
        Schema::dropIfExists('book_module_attributes');
        Schema::dropIfExists('module_attributes');
    }

    /**
     * Reverse the migration by removing the newly added JSON and typed columns.
     */
    public function down(): void
    {
        if (Schema::hasTable('books')) {
            Schema::table('books', static function (Blueprint $table): void {
                $columns = array_values(array_filter([
                    'settings',
                    'container_width',
                    'nav_orientation',
                    'dock_edge',
                    'mobile_nav_mode',
                    'drawer_button_pos',
                    'drawer_open_edge',
                ], static fn (string $col): bool => Schema::hasColumn('books', $col)));

                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }

        if (Schema::hasTable('book_modules') && Schema::hasColumn('book_modules', 'settings')) {
            Schema::table('book_modules', static function (Blueprint $table): void {
                $table->dropColumn('settings');
            });
        }

        if (Schema::hasTable('modules') && Schema::hasColumn('modules', 'default_settings')) {
            Schema::table('modules', static function (Blueprint $table): void {
                $table->dropColumn('default_settings');
            });
        }

        if (Schema::hasTable('thematic_bindings')) {
            Schema::table('thematic_bindings', static function (Blueprint $table): void {
                $columns = array_values(array_filter([
                    'settings',
                    'header_show_banner',
                    'header_show_logo',
                    'header_show_title',
                ], static fn (string $col): bool => Schema::hasColumn('thematic_bindings', $col)));

                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }
    }
};
