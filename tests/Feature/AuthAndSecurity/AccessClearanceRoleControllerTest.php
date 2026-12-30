<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\AccessClearanceRoleController
 * <-> resources/views/admin/access_clearance_roles.blade.php,
 * covering role listing, creation/update with permission sync,
 * core webmaster rename/delete protection, audit logging, and 401/403/422 guards.
 */
class AccessClearanceRoleControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function admin_can_view_access_clearance_roles_page(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->get('/admin/access-clearance-roles')
            ->assertOk();
    }

    #[Test]
    public function admin_can_create_update_and_delete_a_custom_access_clearance_role_with_audit_logs(): void
    {
        $admin = User::factory()->webmaster()->create();

        $permA = Permission::firstOrCreate(['name' => 'view_audit_logs', 'guard_name' => 'web']);
        $permB = Permission::firstOrCreate(['name' => 'manage_content_reports', 'guard_name' => 'web']);

        // 1. Create role (name is normalised to lowercase)
        $createResponse = $this->actingAs($admin)->postJson(route('admin.access_clearance_roles.store'), [
            'name' => 'Fleet Overseer',
            'permissions' => [$permA->id],
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.name', 'fleet overseer');

        $roleId = (int) $createResponse->json('data.id');
        $role = Role::findOrFail($roleId);

        $this->assertTrue($role->hasPermissionTo('view_audit_logs'));
        $this->assertFalse($role->hasPermissionTo('manage_content_reports'));
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'role.created',
            'target_id' => $roleId,
        ]);

        // 2. Update role name & sync permissions
        $updateResponse = $this->actingAs($admin)->postJson(route('admin.access_clearance_roles.store'), [
            'role_id' => $roleId,
            'name' => 'Senior Fleet Overseer',
            'permissions' => [$permB->id],
        ]);

        $updateResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.name', 'senior fleet overseer');

        $role->refresh();
        $this->assertFalse($role->hasPermissionTo('view_audit_logs'));
        $this->assertTrue($role->hasPermissionTo('manage_content_reports'));
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'role.updated',
            'target_id' => $roleId,
        ]);

        // 3. Delete custom role
        $this->actingAs($admin)
            ->deleteJson(route('admin.access_clearance_roles.destroy', $roleId))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('roles', ['id' => $roleId]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'role.deleted',
            'target_id' => $roleId,
        ]);
    }

    #[Test]
    public function core_webmaster_role_cannot_be_renamed_or_deleted(): void
    {
        $admin = User::factory()->webmaster()->create();
        $webmasterRole = Role::where('name', 'webmaster')->where('guard_name', 'web')->firstOrFail();

        // Attempting to rename webmaster preserves 'webmaster'
        $this->actingAs($admin)->postJson(route('admin.access_clearance_roles.store'), [
            'role_id' => $webmasterRole->id,
            'name' => 'renamed_webmaster',
            'permissions' => $webmasterRole->permissions->pluck('id')->all(),
        ])->assertOk()
            ->assertJsonPath('data.name', 'webmaster');

        $this->assertSame('webmaster', $webmasterRole->fresh()->name);

        // Attempting to delete webmaster returns 403
        $this->actingAs($admin)
            ->deleteJson(route('admin.access_clearance_roles.destroy', $webmasterRole->id))
            ->assertForbidden()
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('roles', ['id' => $webmasterRole->id, 'name' => 'webmaster']);
    }

    #[Test]
    public function store_rejects_blank_or_duplicate_role_names_with_422(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)->postJson(route('admin.access_clearance_roles.store'), [
            'name' => '',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['name']);

        $this->actingAs($admin)->postJson(route('admin.access_clearance_roles.store'), [
            'name' => 'webmaster',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['name']);
    }

    #[Test]
    public function standard_user_and_guest_cannot_manage_access_clearance_roles(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)
            ->get('/admin/access-clearance-roles')
            ->assertForbidden();

        $this->actingAs($member)->postJson(route('admin.access_clearance_roles.store'), [
            'name' => 'Unauthorised Role',
        ])->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->get('/admin/access-clearance-roles')
            ->assertRedirect('/login');

        $this->postJson(route('admin.access_clearance_roles.store'), [
            'name' => 'Guest Role',
        ])->assertUnauthorized();
    }
}
