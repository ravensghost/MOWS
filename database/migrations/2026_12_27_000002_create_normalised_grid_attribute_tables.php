<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('book_attributes')) {
            Schema::create('book_attributes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
                $table->string('attribute_key', 255);
                $table->text('attribute_value')->nullable();
                $table->timestamps();

                $table->unique(['book_id', 'attribute_key'], 'book_attributes_book_id_attribute_key_unique');
            });
        }

        if (! Schema::hasTable('book_module_attributes')) {
            Schema::create('book_module_attributes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('book_module_id')->constrained('book_modules')->cascadeOnDelete();
                $table->string('attribute_key', 255);
                $table->text('attribute_value')->nullable();
                $table->timestamps();

                $table->unique(['book_module_id', 'attribute_key'], 'book_module_attributes_pivot_key_unique');
            });
        }

        if (! Schema::hasTable('module_attributes')) {
            Schema::create('module_attributes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('module_id')->constrained('modules')->cascadeOnDelete();
                $table->string('attribute_key', 255);
                $table->text('attribute_value')->nullable();
                $table->timestamps();

                $table->unique(['module_id', 'attribute_key'], 'module_attributes_module_id_attribute_key_unique');
            });
        }

        $now = now();

        // 1. Backfill modules.module_default_settings -> module_attributes
        if (Schema::hasTable('modules') && Schema::hasColumn('modules', 'module_default_settings')) {
            $modules = DB::table('modules')->select('id', 'module_default_settings')->get();

            foreach ($modules as $module) {
                $decoded = $this->decodeJsonArray($module->module_default_settings);
                foreach ($decoded as $key => $value) {
                    DB::table('module_attributes')->updateOrInsert(
                        [
                            'module_id' => $module->id,
                            'attribute_key' => (string) $key,
                        ],
                        [
                            'attribute_value' => $this->normaliseValue($value),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]
                    );
                }
            }
        }

        // 2. Backfill book_modules.book_config & book_modules.access_clearance -> book_module_attributes
        if (Schema::hasTable('book_modules')) {
            $hasBookConfig = Schema::hasColumn('book_modules', 'book_config');
            $hasClearance = Schema::hasColumn('book_modules', 'access_clearance');

            if ($hasBookConfig || $hasClearance) {
                $selectCols = ['id'];
                if ($hasBookConfig) {
                    $selectCols[] = 'book_config';
                }
                if ($hasClearance) {
                    $selectCols[] = 'access_clearance';
                }

                $rows = DB::table('book_modules')->select($selectCols)->get();

                foreach ($rows as $row) {
                    if ($hasBookConfig) {
                        $decoded = $this->decodeJsonArray($row->book_config ?? null);
                        foreach ($decoded as $key => $value) {
                            $attrKey = (string) $key;
                            if ($attrKey === '' || in_array($attrKey, ['access_clearance', 'required_permission'], true)) {
                                continue;
                            }

                            DB::table('book_module_attributes')->updateOrInsert(
                                [
                                    'book_module_id' => $row->id,
                                    'attribute_key' => $attrKey,
                                ],
                                [
                                    'attribute_value' => $this->normaliseValue($value),
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ]
                            );
                        }
                    }

                    if ($hasClearance) {
                        $rawClearance = trim((string) ($row->access_clearance ?? ''));
                        $lowerClearance = strtolower($rawClearance);

                        if ($rawClearance === '') {
                            $audience = 'public';
                            $requiredPermission = null;
                        } elseif (in_array($lowerClearance, ['public', 'guest', 'auth'], true)) {
                            $audience = $lowerClearance;
                            $requiredPermission = null;
                        } else {
                            // Legacy Spatie permission string -> auth audience + required_permission
                            $audience = 'auth';
                            $requiredPermission = $rawClearance;
                        }

                        DB::table('book_module_attributes')->updateOrInsert(
                            [
                                'book_module_id' => $row->id,
                                'attribute_key' => 'access_clearance',
                            ],
                            [
                                'attribute_value' => $audience,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]
                        );

                        if ($requiredPermission !== null) {
                            DB::table('book_module_attributes')->updateOrInsert(
                                [
                                    'book_module_id' => $row->id,
                                    'attribute_key' => 'required_permission',
                                ],
                                [
                                    'attribute_value' => $requiredPermission,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ]
                            );
                        }
                    }
                }
            }
        }

        // 3. Drop legacy JSON and flat clearance columns once backfilled
        if (Schema::hasTable('modules') && Schema::hasColumn('modules', 'module_default_settings')) {
            Schema::table('modules', function (Blueprint $table): void {
                $table->dropColumn('module_default_settings');
            });
        }

        if (Schema::hasTable('book_modules')) {
            $dropCols = [];
            if (Schema::hasColumn('book_modules', 'book_config')) {
                $dropCols[] = 'book_config';
            }
            if (Schema::hasColumn('book_modules', 'access_clearance')) {
                $dropCols[] = 'access_clearance';
            }

            if ($dropCols !== []) {
                Schema::table('book_modules', function (Blueprint $table) use ($dropCols): void {
                    $table->dropColumn($dropCols);
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('modules') && ! Schema::hasColumn('modules', 'module_default_settings')) {
            Schema::table('modules', function (Blueprint $table): void {
                $table->json('module_default_settings')->nullable()->after('module_token');
            });
        }

        if (Schema::hasTable('book_modules')) {
            Schema::table('book_modules', function (Blueprint $table): void {
                if (! Schema::hasColumn('book_modules', 'book_config')) {
                    $table->json('book_config')->nullable()->after('module_sort_order');
                }
                if (! Schema::hasColumn('book_modules', 'access_clearance')) {
                    $table->string('access_clearance', 255)->nullable()->after('book_config');
                }
            });
        }

        Schema::dropIfExists('module_attributes');
        Schema::dropIfExists('book_module_attributes');
        Schema::dropIfExists('book_attributes');
    }

    /**
     * Unwrap single- or double-encoded JSON into an associative array safely.
     *
     * @return array<string, mixed>
     */
    private function decodeJsonArray(mixed $raw): array
    {
        $value = $raw;

        while (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return [];
            }

            $decoded = json_decode($trimmed, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return [];
            }

            $value = $decoded;
        }

        return is_array($value) ? $value : [];
    }

    /**
     * Normalise scalar/array values to nullable strings for `attribute_value`.
     */
    private function normaliseValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_array($value)) {
            return (string) json_encode($value);
        }

        return (string) $value;
    }
};
