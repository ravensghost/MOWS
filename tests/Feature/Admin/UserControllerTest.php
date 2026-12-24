<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\UserController <-> resources/views/admin/users.blade.php,
 * covering role assignment, Leave of Absence (LOA) status & persona cascading,
 * temporary password issuance & forced rotation, one-time reset links,
 * demo-mode guards, and 401/403/422 clearance boundaries.
 */
class UserControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function admin_can_update_user_role(): void
    {
        $admin = User::factory()->webmaster()->create();
        $targetUser = User::factory()->member()->create();

        Role::firstOrCreate([
            'name' => 'senior user',
            'guard_name' => 'web',
        ]);

        $response = $this->actingAs($admin)->putJson("/admin/users/{$targetUser->id}/role", [
            'role' => 'senior user',
        ]);

        $response->assertOk();

        $this->assertTrue($targetUser->fresh()->hasRole('senior user'));
    }

    #[Test]
    public function admin_can_set_short_term_loa_and_cascade_to_active_persona(): void
    {
        $admin = User::factory()->webmaster()->create();
        $user = User::factory()->member()->create();

        $persona = Persona::create([
            'user_id' => $user->id,
            'persona_name' => 'LOA Test Persona',
            'persona_status' => 'active',
        ]);

        $returnDate = now()->addDays(10)->toDateString();

        $response = $this->actingAs($admin)->putJson("/admin/users/{$user->id}/loa", [
            'is_on_loa' => true,
            'loa_return_date' => $returnDate,
        ]);

        $response->assertOk();

        $freshUser = $user->fresh();
        $this->assertTrue((bool) $freshUser->is_on_loa);
        $this->assertSame($returnDate, $freshUser->loa_return_date->toDateString());
        $this->assertSame('loa', $persona->fresh()->persona_status);
    }

    #[Test]
    public function standard_user_and_guest_cannot_update_user_roles_or_loa_status(): void
    {
        $member = User::factory()->member()->create();
        $targetUser = User::factory()->member()->create();

        Role::firstOrCreate([
            'name' => 'senior user',
            'guard_name' => 'web',
        ]);

        $this->actingAs($member)->putJson("/admin/users/{$targetUser->id}/role", [
            'role' => 'senior user',
        ])->assertForbidden();

        $this->actingAs($member)->putJson("/admin/users/{$targetUser->id}/loa", [
            'is_on_loa' => true,
            'loa_return_date' => now()->addDays(7)->toDateString(),
        ])->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->putJson("/admin/users/{$targetUser->id}/role", [
            'role' => 'senior user',
        ])->assertUnauthorized();

        $this->putJson("/admin/users/{$targetUser->id}/loa", [
            'is_on_loa' => true,
            'loa_return_date' => now()->addDays(7)->toDateString(),
        ])->assertUnauthorized();
    }

    #[Test]
    public function staff_with_manage_users_can_issue_temporary_password_and_enforce_rotation(): void
    {
        $webmaster = User::factory()->webmaster()->create();
        $member = User::factory()->member()->create([
            'password' => Hash::make('OldPassword123!'),
        ]);

        $response = $this->actingAs($webmaster)->postJson("/admin/users/{$member->id}/temporary-password");

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.force_password_change', true);

        $tempPassword = (string) $response->json('data.temporary_password');
        $this->assertNotEmpty($tempPassword);
        $this->assertTrue(Hash::check($tempPassword, $member->fresh()->password));
        $this->assertTrue($member->fresh()->requiresPasswordChange());

        // Audit log recorded without leaking plaintext password
        $audit = AuditLog::where('action', 'user.temporary_password_issued')
            ->where('target_id', $member->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($tempPassword, (string) $audit->summary);

        // Flagged user is redirected to /dashboard when visiting another page
        $this->actingAs($member->fresh())
            ->get('/')
            ->assertRedirect('/dashboard');

        // Updating password clears force_password_change
        $this->actingAs($member->fresh())
            ->putJson('/password', [
                'current_password' => $tempPassword,
                'password' => 'NewSecurePassword456!',
                'password_confirmation' => 'NewSecurePassword456!',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertFalse($member->fresh()->requiresPasswordChange());
    }

    #[Test]
    public function staff_with_manage_users_can_generate_one_time_password_reset_link(): void
    {
        $webmaster = User::factory()->webmaster()->create();
        $member = User::factory()->member()->create();

        $response = $this->actingAs($webmaster)->postJson("/admin/users/{$member->id}/reset-link");

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.user_id', $member->id);

        $resetUrl = (string) $response->json('data.reset_url');
        $this->assertStringContainsString('/reset-password/', $resetUrl);
        $this->assertStringContainsString(urlencode($member->email), $resetUrl);

        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => $member->email,
        ]);

        $audit = AuditLog::where('action', 'user.reset_link_generated')
            ->where('target_id', $member->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($resetUrl, (string) $audit->summary);
    }

    #[Test]
    public function non_webmaster_staff_cannot_recover_webmaster_accounts_and_self_recovery_is_blocked(): void
    {
        $staff = User::factory()->create();
        $staff->givePermissionTo(['access_admin', 'manage_users']);
        $webmaster = User::factory()->webmaster()->create();

        $this->actingAs($staff)
            ->postJson("/admin/users/{$webmaster->id}/temporary-password")
            ->assertForbidden();

        $this->actingAs($staff)
            ->postJson("/admin/users/{$webmaster->id}/reset-link")
            ->assertForbidden();

        $this->actingAs($webmaster)
            ->postJson("/admin/users/{$webmaster->id}/temporary-password")
            ->assertStatus(422);

        $this->actingAs($webmaster)
            ->postJson("/admin/users/{$webmaster->id}/reset-link")
            ->assertStatus(422);
    }

    #[Test]
    public function recovery_actions_are_blocked_in_demo_mode_and_for_unauthorised_callers(): void
    {
        $webmaster = User::factory()->webmaster()->create();
        $member = User::factory()->member()->create();

        config(['app.demo_mode' => true]);

        $this->actingAs($webmaster)
            ->postJson("/admin/users/{$member->id}/temporary-password")
            ->assertForbidden();

        $this->actingAs($webmaster)
            ->postJson("/admin/users/{$member->id}/reset-link")
            ->assertForbidden();

        config(['app.demo_mode' => false]);
        $this->actingAs($member)
            ->postJson("/admin/users/{$webmaster->id}/temporary-password")
            ->assertForbidden();

        // Clear the authenticated test guard so the next requests run as an unauthenticated guest
        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->postJson("/admin/users/{$member->id}/temporary-password")
            ->assertUnauthorized();

        $this->postJson("/admin/users/{$member->id}/reset-link")
            ->assertUnauthorized();
    }
}
