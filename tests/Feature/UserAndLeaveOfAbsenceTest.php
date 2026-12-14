<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Consolidated feature tests for admin user role assignment, Leave of Absence (LOA)
 * status management, persona LOA cascading, and access clearance guards.
 */
class UserAndLeaveOfAbsenceTest extends TestCase
{
    use DatabaseTransactions;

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
    public function standard_user_cannot_update_user_roles_or_loa_status(): void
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
    }

    #[Test]
    public function guest_cannot_update_user_roles_or_loa_status(): void
    {
        $targetUser = User::factory()->member()->create();

        $this->putJson("/admin/users/{$targetUser->id}/role", [
            'role' => 'senior user',
        ])->assertUnauthorized();

        $this->putJson("/admin/users/{$targetUser->id}/loa", [
            'is_on_loa' => true,
            'loa_return_date' => now()->addDays(7)->toDateString(),
        ])->assertUnauthorized();
    }
}