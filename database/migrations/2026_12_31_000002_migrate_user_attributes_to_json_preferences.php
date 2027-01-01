<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add native JSON `preferences` and typed security columns (`force_password_change`,
     * `muted_until`) to `users`, migrate existing `user_attributes` EAV rows, and drop
     * the retired `user_attributes` table.
     */
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', static function (Blueprint $table): void {
                if (! Schema::hasColumn('users', 'preferences')) {
                    $table->json('preferences')->nullable();
                }
                if (! Schema::hasColumn('users', 'force_password_change')) {
                    $table->boolean('force_password_change')->default(false)->index();
                }
                if (! Schema::hasColumn('users', 'muted_until')) {
                    $table->timestamp('muted_until')->nullable()->index();
                }
            });
        }

        if (Schema::hasTable('user_attributes') && Schema::hasTable('users')) {
            $grouped = DB::table('user_attributes')->get()->groupBy('user_id');

            foreach ($grouped as $userId => $rows) {
                $preferences = [];
                $forcePasswordChange = false;
                $mutedUntil = null;

                foreach ($rows as $row) {
                    $key = trim((string) ($row->attribute_key ?? ''));
                    if ($key === '') {
                        continue;
                    }

                    $value = $row->attribute_value ?? null;
                    $preferences[$key] = $value;

                    if ($key === 'force_password_change') {
                        $forcePasswordChange = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                    }

                    if ($key === 'muted_until' && is_string($value) && trim($value) !== '') {
                        try {
                            $mutedUntil = Carbon::parse($value)->toDateTimeString();
                        } catch (Throwable) {
                            $mutedUntil = null;
                        }
                    }
                }

                DB::table('users')->where('id', $userId)->update([
                    'preferences' => json_encode($preferences, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'force_password_change' => $forcePasswordChange,
                    'muted_until' => $mutedUntil,
                ]);
            }
        }

        Schema::dropIfExists('user_attributes');
    }

    /**
     * Reverse the migration by removing the JSON and typed columns from `users`.
     */
    public function down(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', static function (Blueprint $table): void {
                $columns = array_values(array_filter([
                    'preferences',
                    'force_password_change',
                    'muted_until',
                ], static fn (string $col): bool => Schema::hasColumn('users', $col)));

                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }
    }
};
