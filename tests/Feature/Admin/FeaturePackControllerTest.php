<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\InstalledPack;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for /admin/feature-packs (FeaturePackController):
 * clearance gating, JSON listing, toggle, and password-confirmed Purge Data.
 */
class FeaturePackControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['app.demo_mode' => false, 'app.safe_mode' => false]);
    }

    #[Test]
    public function webmaster_can_list_toggle_and_purge_feature_packs(): void
    {
        $admin = User::factory()->webmaster()->create();

        InstalledPack::create([
            'pack_slug' => 'sample_pack',
            'pack_title' => 'Sample Pack',
            'version' => '1.0.0',
            'is_enabled' => true,
            'manifest_json' => (string) json_encode(['slug' => 'sample_pack']),
        ]);

        $this->actingAs($admin)
            ->getJson('/admin/feature-packs')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->actingAs($admin)
            ->postJson('/admin/feature-packs/sample_pack/toggle', ['is_enabled' => 0])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.pack.is_enabled', false);

        // Wrong password must fail 422
        $this->actingAs($admin)
            ->postJson('/admin/feature-packs/sample_pack/purge', ['password' => 'wrong-password'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // Correct password purges cleanly
        $this->actingAs($admin)
            ->postJson('/admin/feature-packs/sample_pack/purge', ['password' => 'password'])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('installed_packs', ['pack_slug' => 'sample_pack']);
    }

    #[Test]
    public function standard_member_and_guest_cannot_access_feature_packs_hub(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->getJson('/admin/feature-packs')->assertForbidden();

        auth()->logout();
        $this->getJson('/admin/feature-packs')->assertUnauthorized();
    }
}
