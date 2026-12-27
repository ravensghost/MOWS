<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add nullable accessible alt_text column to the canonical media_credit ledger.
     */
    public function up(): void
    {
        if (! Schema::hasTable('media_credit') || Schema::hasColumn('media_credit', 'alt_text')) {
            return;
        }

        Schema::table('media_credit', static function (Blueprint $table): void {
            $table->string('alt_text', 255)->nullable()->after('credit_notes');
        });
    }

    /**
     * Remove alt_text column on rollback.
     */
    public function down(): void
    {
        if (! Schema::hasTable('media_credit') || ! Schema::hasColumn('media_credit', 'alt_text')) {
            return;
        }

        Schema::table('media_credit', static function (Blueprint $table): void {
            $table->dropColumn('alt_text');
        });
    }
};
