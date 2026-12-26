<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Normalise the legacy Core Spatie permission `content_shield` onto `bypass_content_shield`,
     * transferring any existing role or direct model assignments without creating duplicates.
     */
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $legacy = DB::table('permissions')
            ->where('name', 'content_shield')
            ->where('guard_name', 'web')
            ->first();

        $canonical = DB::table('permissions')
            ->where('name', 'bypass_content_shield')
            ->where('guard_name', 'web')
            ->first();

        if (! $canonical) {
            $canonicalId = DB::table('permissions')->insertGetId([
                'name' => 'bypass_content_shield',
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $canonicalId = (int) $canonical->id;
        }

        if ($legacy) {
            $legacyId = (int) $legacy->id;

            if (Schema::hasTable('role_has_permissions')) {
                $roleIds = DB::table('role_has_permissions')
                    ->where('permission_id', $legacyId)
                    ->pluck('role_id');

                foreach ($roleIds as $roleId) {
                    $alreadyLinked = DB::table('role_has_permissions')
                        ->where('permission_id', $canonicalId)
                        ->where('role_id', $roleId)
                        ->exists();

                    if (! $alreadyLinked) {
                        DB::table('role_has_permissions')->insert([
                            'permission_id' => $canonicalId,
                            'role_id' => $roleId,
                        ]);
                    }
                }

                DB::table('role_has_permissions')
                    ->where('permission_id', $legacyId)
                    ->delete();
            }

            if (Schema::hasTable('model_has_permissions')) {
                $modelLinks = DB::table('model_has_permissions')
                    ->where('permission_id', $legacyId)
                    ->get();

                foreach ($modelLinks as $link) {
                    $alreadyLinked = DB::table('model_has_permissions')
                        ->where('permission_id', $canonicalId)
                        ->where('model_type', $link->model_type)
                        ->where('model_id', $link->model_id)
                        ->exists();

                    if (! $alreadyLinked) {
                        DB::table('model_has_permissions')->insert([
                            'permission_id' => $canonicalId,
                            'model_type' => $link->model_type,
                            'model_id' => $link->model_id,
                        ]);
                    }
                }

                DB::table('model_has_permissions')
                    ->where('permission_id', $legacyId)
                    ->delete();
            }

            DB::table('permissions')->where('id', $legacyId)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * No destructive rollback: `bypass_content_shield` is the canonical v1 permission name.
     */
    public function down(): void
    {
        //
    }
};
