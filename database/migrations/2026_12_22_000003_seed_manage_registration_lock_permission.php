<?php

declare(strict_types=1);

use App\Models\Configuration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seed the canonical `manage_registration_lock` Spatie permission and default
 * `registration_locked` configuration token for Permission-Gated Registration Lock.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('permissions')) {
            $permission = Permission::firstOrCreate([
                'name' => 'manage_registration_lock',
                'guard_name' => 'web',
            ]);

            if (Schema::hasTable('roles')) {
                $webmasterRole = Role::where('name', 'webmaster')
                    ->where('guard_name', 'web')
                    ->first();

                if ($webmasterRole) {
                    $webmasterRole->givePermissionTo($permission);
                }
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        if (Schema::hasTable('configurations')) {
            Configuration::firstOrCreate(
                ['configuration_token' => 'registration_locked'],
                ['configuration_payload' => '0']
            );

            Cache::forget('global_settings');
            Cache::forget('configurations_global');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            Permission::where('name', 'manage_registration_lock')
                ->where('guard_name', 'web')
                ->delete();

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        if (Schema::hasTable('configurations')) {
            Configuration::where('configuration_token', 'registration_locked')->delete();

            Cache::forget('global_settings');
            Cache::forget('configurations_global');
        }
    }
};
