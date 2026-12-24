<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Align user-ownership foreign keys on co-written and shared content tables
 * to nullable ON DELETE SET NULL for GDPR-safe member account erasure.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('author_ledgers') && Schema::hasColumn('author_ledgers', 'user_id')) {
            Schema::table('author_ledgers', function (Blueprint $table): void {
                $table->dropForeign('author_ledgers_user_id_foreign');
            });

            Schema::table('author_ledgers', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable()->change();
                $table->foreign('user_id', 'author_ledgers_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('correspondence_entries') && Schema::hasColumn('correspondence_entries', 'user_id')) {
            Schema::table('correspondence_entries', function (Blueprint $table): void {
                $table->dropForeign('correspondence_entries_user_id_foreign');
            });

            Schema::table('correspondence_entries', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable()->change();
                $table->foreign('user_id', 'correspondence_entries_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('bulletins') && Schema::hasColumn('bulletins', 'user_id')) {
            Schema::table('bulletins', function (Blueprint $table): void {
                $table->dropForeign('bulletins_user_id_foreign');
            });

            Schema::table('bulletins', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable()->default(null)->change();
                $table->foreign('user_id', 'bulletins_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bulletins') && Schema::hasColumn('bulletins', 'user_id')) {
            Schema::table('bulletins', function (Blueprint $table): void {
                $table->dropForeign('bulletins_user_id_foreign');
            });

            Schema::table('bulletins', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable()->default(1)->change();
                $table->foreign('user_id', 'bulletins_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('correspondence_entries') && Schema::hasColumn('correspondence_entries', 'user_id')) {
            Schema::table('correspondence_entries', function (Blueprint $table): void {
                $table->dropForeign('correspondence_entries_user_id_foreign');
            });

            Schema::table('correspondence_entries', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable(false)->change();
                $table->foreign('user_id', 'correspondence_entries_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('author_ledgers') && Schema::hasColumn('author_ledgers', 'user_id')) {
            Schema::table('author_ledgers', function (Blueprint $table): void {
                $table->dropForeign('author_ledgers_user_id_foreign');
            });

            Schema::table('author_ledgers', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable(false)->change();
                $table->foreign('user_id', 'author_ledgers_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();
            });
        }
    }
};
