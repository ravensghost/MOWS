<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('installed_packs')) {
            Schema::create('installed_packs', function (Blueprint $table): void {
                $table->id();
                $table->string('pack_slug', 100)->unique();
                $table->string('pack_title', 255);
                $table->string('version', 50)->default('1.0.0');
                $table->boolean('is_enabled')->default(true);
                $table->string('namespace', 255)->nullable();
                $table->string('provider_class', 255)->nullable();
                $table->string('manifest_hash', 64)->nullable();
                $table->text('manifest_json')->nullable();
                $table->text('boot_error')->nullable();
                $table->timestamp('installed_at')->nullable();
                $table->timestamps();

                $table->index(['is_enabled', 'pack_slug']);
            });
        }

        if (Schema::hasTable('permissions')) {
            $permission = Permission::firstOrCreate([
                'name' => 'manage_feature_packs',
                'guard_name' => 'web',
            ]);

            if (Schema::hasTable('roles')) {
                $webmaster = Role::where('name', 'webmaster')->where('guard_name', 'web')->first();
                if ($webmaster !== null) {
                    $webmaster->givePermissionTo($permission);
                }
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('installed_packs');
    }
};
