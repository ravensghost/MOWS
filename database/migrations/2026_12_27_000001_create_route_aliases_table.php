<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('route_aliases')) {
            return;
        }

        Schema::create('route_aliases', function (Blueprint $table): void {
            $table->id();
            $table->string('canonical_path', 255)->index();
            $table->string('alias_path', 255)->unique();
            $table->boolean('is_redirect_canonical')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->string('pack_slug', 100)->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_aliases');
    }
};
