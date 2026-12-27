<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\RouteAlias;
use App\Services\RouteAliasService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for App\Models\RouteAlias and App\Services\RouteAliasService
 * covering static, prefix, and parameterised aliasing, reserved-prefix protection,
 * and booted() cache invalidation.
 */
class RouteAliasServiceTest extends TestCase
{
    use DatabaseTransactions;

    private RouteAliasService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->service = app(RouteAliasService::class);
    }

    #[Test]
    public function route_alias_model_normalises_paths_and_flushes_cache_on_save_and_delete(): void
    {
        Cache::forever(RouteAlias::CACHE_KEY, [['alias_path' => '/stale']]);

        $alias = RouteAlias::create([
            'canonical_path' => 'volumes/',
            'alias_path' => 'missions/',
            'is_redirect_canonical' => true,
            'is_active' => true,
        ]);

        $this->assertSame('/volumes', $alias->canonical_path);
        $this->assertSame('/missions', $alias->alias_path);
        $this->assertNull(Cache::get(RouteAlias::CACHE_KEY));

        // Populate cache then verify delete flushes it
        $this->assertNotEmpty($this->service->allActive());
        $this->assertIsArray(Cache::get(RouteAlias::CACHE_KEY));

        $alias->delete();
        $this->assertNull(Cache::get(RouteAlias::CACHE_KEY));
    }

    #[Test]
    public function static_and_prefix_aliases_resolve_inbound_and_outbound_preserving_queries(): void
    {
        RouteAlias::create([
            'canonical_path' => '/admin',
            'alias_path' => '/command',
            'is_active' => true,
        ]);

        RouteAlias::create([
            'canonical_path' => '/volumes',
            'alias_path' => '/missions',
            'is_redirect_canonical' => true,
            'is_active' => true,
        ]);

        // Exact static match
        $inboundExact = $this->service->resolveInbound('/missions');
        $this->assertNotNull($inboundExact);
        $this->assertSame('/volumes', $inboundExact['canonical_path']);
        $this->assertSame('exact', $inboundExact['matched_via']);

        // Prefix match with segment boundary enforcement
        $inboundPrefix = $this->service->resolveInbound('/command/books');
        $this->assertNotNull($inboundPrefix);
        $this->assertSame('/admin/books', $inboundPrefix['canonical_path']);
        $this->assertSame('prefix', $inboundPrefix['matched_via']);
        $this->assertNull($this->service->resolveInbound('/commander/books'));

        // Outbound resolution preserves query strings and fragments
        $this->assertSame('/missions?page=2#latest', $this->service->resolveOutbound('/volumes?page=2#latest'));
        $this->assertSame('/command/books', $this->service->resolveOutbound('/admin/books'));
    }

    #[Test]
    public function parameterised_pattern_aliases_resolve_inbound_and_outbound(): void
    {
        RouteAlias::create([
            'canonical_path' => '/bio/{division}/{persona}',
            'alias_path' => '/crew/{division}/{persona}',
            'is_active' => true,
        ]);

        $inbound = $this->service->resolveInbound('/crew/engineering/la-forge');
        $this->assertNotNull($inbound);
        $this->assertSame('/bio/engineering/la-forge', $inbound['canonical_path']);
        $this->assertSame('pattern', $inbound['matched_via']);

        $outbound = $this->service->resolveOutbound('/bio/engineering/la-forge?tab=service#top');
        $this->assertSame('/crew/engineering/la-forge?tab=service#top', $outbound);
    }

    #[Test]
    public function reserved_and_signed_prefixes_are_never_rewritten(): void
    {
        $this->assertTrue($this->service->isReservedPath('/setup'));
        $this->assertTrue($this->service->isReservedPath('/verify-email/1/abc'));
        $this->assertTrue($this->service->isReservedPath('/reset-password/token123'));
        $this->assertTrue($this->service->isReservedPath('/api/engine/version'));
        $this->assertTrue($this->service->isReservedPath('/media/secure/private.webp'));
        $this->assertFalse($this->service->isReservedPath('/volumes'));

        $this->assertNull($this->service->resolveInbound('/verify-email/1/abc'));
        $this->assertSame('/verify-email/1/abc?signature=xyz', $this->service->resolveOutbound('/verify-email/1/abc?signature=xyz'));
    }
}
