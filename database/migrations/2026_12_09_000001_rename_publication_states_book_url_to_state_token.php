<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rename the legacy publication_states.book_url column to state_token.
     */
    public function up(): void
    {
        if (
            Schema::hasTable('publication_states')
            && Schema::hasColumn('publication_states', 'book_url')
            && ! Schema::hasColumn('publication_states', 'state_token')
        ) {
            Schema::table('publication_states', function (Blueprint $table): void {
                $table->renameColumn('book_url', 'state_token');
            });
        }
    }

    /**
     * Reverse the migration.
     */
    public function down(): void
    {
        if (
            Schema::hasTable('publication_states')
            && Schema::hasColumn('publication_states', 'state_token')
            && ! Schema::hasColumn('publication_states', 'book_url')
        ) {
            Schema::table('publication_states', function (Blueprint $table): void {
                $table->renameColumn('state_token', 'book_url');
            });
        }
    }
};