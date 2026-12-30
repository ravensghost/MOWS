<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\RouteAlias;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for RewriteAliasedRoute (pre-dispatch) and
 * EnforceRouteAliasPolicy (post-StartSession admin anti-lockout & 301 redirects).
 */
class RouteAliasMiddlewareTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function aliased_admin_prefix_rewrites_inbound_and_obscures_canonical_admin_for_guests(): void
    {
        RouteAlias::create([
            'canonical_path' => '/admin',
            'alias_path' => '/command',
            'is_active' => true,
        ]);

        // Guest probing canonical /admin/books receives a plain 404 (obscurity)
        $this->get('/admin/books')->assertNotFound();

        // Standard member probing canonical /admin/books also receives a plain 404
        $member = User::factory()->create();
        $this->actingAs($member)->get('/admin/books')->assertNotFound();

        // Authenticated Webmaster retains canonical /admin/books anti-lockout access
        $webmaster = User::factory()->webmaster()->create();
        $this->actingAs($webmaster)->get('/admin/books')->assertOk();

        // Authenticated Webmaster can also access via the active /command/books alias
        $this->actingAs($webmaster)->get('/command/books')->assertOk();
    }

    #[Test]
    public function masked_public_canonical_url_returns_301_redirect_when_enabled(): void
    {
        RouteAlias::create([
            'canonical_path' => '/roster',
            'alias_path' => '/crew-manifest',
            'is_redirect_canonical' => true,
            'is_active' => true,
        ]);

        $response = $this->get('/roster?division=command');

        $response->assertStatus(301);
        $response->assertRedirect('/crew-manifest?division=command');
    }

    #[Test]
    public function reserved_and_signed_auth_routes_bypass_alias_rewriting(): void
    {
        // Reserved routes like /login continue to resolve normally
        $this->get('/login')->assertRedirect('/');
    }
}
