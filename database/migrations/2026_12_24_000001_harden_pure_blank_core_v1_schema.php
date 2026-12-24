<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pure Blank Core v1 schema hardening migration:
 * - Aligns legacy *_label columns onto canonical *_title naming (table_of_content_parameters, content_tiers).
 * - Adds nullable indexed pack_slug columns to books and table_of_contents for zero-Core-edit package gating.
 * - Creates the single canonical media_credit attribution ledger table for Module 8 (MediaStorageService).
 * - Deduplicates user_attributes and upgrades (user_id, attribute_key) to a UNIQUE composite index.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Rename table_of_content_parameters.parameter_label -> parameter_title
        if (
            Schema::hasTable('table_of_content_parameters')
            && Schema::hasColumn('table_of_content_parameters', 'parameter_label')
            && ! Schema::hasColumn('table_of_content_parameters', 'parameter_title')
        ) {
            Schema::table('table_of_content_parameters', function (Blueprint $table): void {
                $table->renameColumn('parameter_label', 'parameter_title');
            });
        }

        // 2. Rename content_tiers.tier_label -> tier_title
        if (
            Schema::hasTable('content_tiers')
            && Schema::hasColumn('content_tiers', 'tier_label')
            && ! Schema::hasColumn('content_tiers', 'tier_title')
        ) {
            Schema::table('content_tiers', function (Blueprint $table): void {
                $table->renameColumn('tier_label', 'tier_title');
            });
        }

        // 3. Add nullable indexed pack_slug to books (NULL = Pure Blank Core)
        if (Schema::hasTable('books') && ! Schema::hasColumn('books', 'pack_slug')) {
            Schema::table('books', function (Blueprint $table): void {
                $table->string('pack_slug', 100)->nullable()->after('grid_id');
                $table->index('pack_slug', 'books_pack_slug_index');
            });
        }

        // 4. Add nullable indexed pack_slug to table_of_contents (NULL = Pure Blank Core)
        if (Schema::hasTable('table_of_contents') && ! Schema::hasColumn('table_of_contents', 'pack_slug')) {
            Schema::table('table_of_contents', function (Blueprint $table): void {
                $table->string('pack_slug', 100)->nullable()->after('is_visible');
                $table->index('pack_slug', 'table_of_contents_pack_slug_index');
            });
        }

        // 5. Create the single canonical media_credit ledger table (Blank Core Module 8)
        if (! Schema::hasTable('media_credit')) {
            Schema::create('media_credit', function (Blueprint $table): void {
                $table->id();
                $table->string('media_uri', 255)->unique();
                $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                // [FUTURE: Track 2 | rpg_simming] Soft link to personae.id without a hard FK so Blank Core stays decoupled.
                $table->unsignedBigInteger('persona_id')->nullable()->index();
                $table->string('persona_name', 255)->nullable();
                $table->string('face', 255)->nullable();
                $table->string('body', 255)->nullable();
                $table->string('background', 255)->nullable();
                $table->string('art_style', 255)->nullable();
                $table->string('source_url', 500)->nullable();
                $table->text('credit_notes')->nullable();
                $table->string('credit_status', 50)->default('user_provided')->index();
                $table->boolean('is_private')->default(false)->index();
                $table->timestamps();
            });
        }

        // 6. Deduplicate user_attributes and upgrade (user_id, attribute_key) to UNIQUE
        if (Schema::hasTable('user_attributes')) {
            $this->deduplicateUserAttributes();

            Schema::table('user_attributes', function (Blueprint $table): void {
                // Add the UNIQUE index BEFORE dropping the old non-unique index so MySQL InnoDB
                // always has an active index backing user_attributes_user_id_foreign.
                if (! Schema::hasIndex('user_attributes', 'user_attributes_user_id_attribute_key_unique')) {
                    $table->unique(['user_id', 'attribute_key'], 'user_attributes_user_id_attribute_key_unique');
                }

                if (Schema::hasIndex('user_attributes', 'user_attributes_user_id_attribute_key_index')) {
                    $table->dropIndex('user_attributes_user_id_attribute_key_index');
                }
            });
        }
    }

    public function down(): void
    {
        // Reverse 6. Restore standard composite index on user_attributes before dropping UNIQUE
        if (Schema::hasTable('user_attributes')) {
            Schema::table('user_attributes', function (Blueprint $table): void {
                if (! Schema::hasIndex('user_attributes', 'user_attributes_user_id_attribute_key_index')) {
                    $table->index(['user_id', 'attribute_key'], 'user_attributes_user_id_attribute_key_index');
                }

                if (Schema::hasIndex('user_attributes', 'user_attributes_user_id_attribute_key_unique')) {
                    $table->dropUnique('user_attributes_user_id_attribute_key_unique');
                }
            });
        }

        // Reverse 5. Drop media_credit
        Schema::dropIfExists('media_credit');

        // Reverse 4. Drop pack_slug from table_of_contents
        if (Schema::hasTable('table_of_contents') && Schema::hasColumn('table_of_contents', 'pack_slug')) {
            Schema::table('table_of_contents', function (Blueprint $table): void {
                if (Schema::hasIndex('table_of_contents', 'table_of_contents_pack_slug_index')) {
                    $table->dropIndex('table_of_contents_pack_slug_index');
                }
                $table->dropColumn('pack_slug');
            });
        }

        // Reverse 3. Drop pack_slug from books
        if (Schema::hasTable('books') && Schema::hasColumn('books', 'pack_slug')) {
            Schema::table('books', function (Blueprint $table): void {
                if (Schema::hasIndex('books', 'books_pack_slug_index')) {
                    $table->dropIndex('books_pack_slug_index');
                }
                $table->dropColumn('pack_slug');
            });
        }

        // Reverse 2. Restore content_tiers.tier_label
        if (
            Schema::hasTable('content_tiers')
            && Schema::hasColumn('content_tiers', 'tier_title')
            && ! Schema::hasColumn('content_tiers', 'tier_label')
        ) {
            Schema::table('content_tiers', function (Blueprint $table): void {
                $table->renameColumn('tier_title', 'tier_label');
            });
        }

        // Reverse 1. Restore table_of_content_parameters.parameter_label
        if (
            Schema::hasTable('table_of_content_parameters')
            && Schema::hasColumn('table_of_content_parameters', 'parameter_title')
            && ! Schema::hasColumn('table_of_content_parameters', 'parameter_label')
        ) {
            Schema::table('table_of_content_parameters', function (Blueprint $table): void {
                $table->renameColumn('parameter_title', 'parameter_label');
            });
        }
    }

    /**
     * Remove any historical duplicate (user_id, attribute_key) rows, keeping the latest id,
     * so adding the UNIQUE composite index never fails on populated databases.
     */
    private function deduplicateUserAttributes(): void
    {
        $duplicates = DB::table('user_attributes')
            ->select('user_id', 'attribute_key', DB::raw('MAX(id) as keep_id'))
            ->groupBy('user_id', 'attribute_key')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $duplicate) {
            DB::table('user_attributes')
                ->where('user_id', $duplicate->user_id)
                ->where('attribute_key', $duplicate->attribute_key)
                ->where('id', '<', $duplicate->keep_id)
                ->delete();
        }
    }
};
