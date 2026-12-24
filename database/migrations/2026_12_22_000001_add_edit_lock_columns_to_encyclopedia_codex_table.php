<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds shared edit-lock tracking columns to the encyclopedia_codex table
 * so Encyclopedia Codex articles reuse the Blank Core HasEditLock / EditLockService system.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('encyclopedia_codex', function (Blueprint $table): void {
            if (! Schema::hasColumn('encyclopedia_codex', 'locked_by_user_id')) {
                $table->foreignId('locked_by_user_id')
                    ->nullable()
                    ->after('created_by_user_id')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('encyclopedia_codex', 'locked_at')) {
                $table->timestamp('locked_at')
                    ->nullable()
                    ->after('locked_by_user_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('encyclopedia_codex', function (Blueprint $table): void {
            if (Schema::hasColumn('encyclopedia_codex', 'locked_by_user_id')) {
                $table->dropConstrainedForeignId('locked_by_user_id');
            }

            if (Schema::hasColumn('encyclopedia_codex', 'locked_at')) {
                $table->dropColumn('locked_at');
            }
        });
    }
};
