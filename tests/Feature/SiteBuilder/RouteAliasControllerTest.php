<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\RouteAlias;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for Admin\RouteAliasController CRUD, reserved-prefix validation,
 * optimistic concurrency (HTTP 409), and Spatie clearance enforcement.
 */
class RouteAliasControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function webmaster_can_list_create_update_and_delete_route_aliases(): void
    {
        $webmaster = User::factory()->webmaster()->create();

        // Create
        $createResponse = $this->actingAs($webmaster)->postJson('/admin/route-aliases', [
            'canonical_path' => '/volumes',
            'alias_path' => '/missions',
            'is_redirect_canonical' => true,
            'is_active' => true,
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.canonical_path', '/volumes')
            ->assertJsonPath('data.alias_path', '/missions');

        $aliasId = (int) $createResponse->json('data.id');

        // Index
        $this->actingAs($webmaster)
            ->getJson('/admin/route-aliases')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        // Update
        $alias = RouteAlias::findOrFail($aliasId);
        $this->actingAs($webmaster)->putJson("/admin/route-aliases/{$aliasId}", [
            'canonical_path' => '/volumes',
            'alias_path' => '/campaigns',
            'is_redirect_canonical' => false,
            'is_active' => true,
            'expected_updated_at' => $alias->updated_at?->toIso8601String(),
        ])->assertOk()
            ->assertJsonPath('data.alias_path', '/campaigns');

        // Stale optimistic concurrency returns 409 Conflict
        $this->actingAs($webmaster)->putJson("/admin/route-aliases/{$aliasId}", [
            'canonical_path' => '/volumes',
            'alias_path' => '/stories',
            'is_redirect_canonical' => false,
            'is_active' => true,
            'expected_updated_at' => now()->subMinutes(10)->toIso8601String(),
        ])->assertStatus(409)
            ->assertJsonPath('data.conflict', true);

        // Delete
        $this->actingAs($webmaster)
            ->deleteJson("/admin/route-aliases/{$aliasId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('route_aliases', ['id' => $aliasId]);
    }

    #[Test]
    public function reserved_prefixes_and_self_aliasing_are_rejected_with_422(): void
    {
        $webmaster = User::factory()->webmaster()->create();

        $this->actingAs($webmaster)->postJson('/admin/route-aliases', [
            'canonical_path' => '/volumes',
            'alias_path' => '/login/custom',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['alias_path']);

        $this->actingAs($webmaster)->postJson('/admin/route-aliases', [
            'canonical_path' => '/verify-email',
            'alias_path' => '/confirm-me',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['canonical_path']);

        $this->actingAs($webmaster)->postJson('/admin/route-aliases', [
            'canonical_path' => '/volumes',
            'alias_path' => '/volumes',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['alias_path']);
    }

    #[Test]
    public function unauthorised_member_cannot_manage_route_aliases(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)
            ->getJson('/admin/route-aliases')
            ->assertForbidden();
    }
}
