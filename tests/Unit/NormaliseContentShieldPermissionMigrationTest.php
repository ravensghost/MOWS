<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Verifies that the content_shield -> bypass_content_shield data migration
 * cleanly transfers role and direct-user permission links and removes the legacy row.
 */
class NormaliseContentShieldPermissionMigrationTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function migration_transfers_legacy_content_shield_links_to_bypass_content_shield(): void
    {
        $legacyPermission = Permission::firstOrCreate([
            'name' => 'content_shield',
            'guard_name' => 'web',
        ]);

        $role = Role::firstOrCreate([
            'name' => 'legacy_shield_tester',
            'guard_name' => 'web',
        ]);
        $role->givePermissionTo($legacyPermission);

        $user = User::factory()->create();
        $user->givePermissionTo($legacyPermission);

        $migration = require database_path('migrations/2026_12_26_000001_normalise_content_shield_permission.php');
        $migration->up();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertFalse(
            DB::table('permissions')
                ->where('name', 'content_shield')
                ->where('guard_name', 'web')
                ->exists()
        );

        $this->assertTrue(
            DB::table('permissions')
                ->where('name', 'bypass_content_shield')
                ->where('guard_name', 'web')
                ->exists()
        );

        $role->refresh();
        $user->refresh();

        $this->assertTrue($role->hasPermissionTo('bypass_content_shield'));
        $this->assertTrue($user->hasPermissionTo('bypass_content_shield'));
    }
}
