<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the Master Site compendium_presets table for managing starter-pack universe presets.
     */
    public function up(): void
    {
        if (! Schema::hasTable('compendium_presets')) {
            Schema::create('compendium_presets', function (Blueprint $table) {
                $table->id();
                $table->string('preset_slug', 100)->unique();
                $table->string('display_name', 255);
                $table->string('genre_family', 100)->nullable();
                $table->string('faction_era_tag', 150)->nullable();
                $table->string('target_skin', 100)->default('default');
                $table->json('bundled_fonts_json')->nullable();
                $table->json('asset_folders_json')->nullable();
                $table->json('scope_rules_json')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['is_active', 'sort_order'], 'compendium_presets_active_sort_index');
            });
        }
    }

    /**
     * Reverse the migration.
     */
    public function down(): void
    {
        Schema::dropIfExists('compendium_presets');
    }
};