<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\MediaGovernanceProvider;
use App\Models\MediaCredit;
use App\Models\User;
use App\Services\ModuleService;
use App\Services\PackBridgeService;
use App\Services\TableOfContentsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests verifying all 6 Blank Core PackBridgeService layout-shell sockets
 * (htmlAttributes, headAssets, navActions dual-corner badges, globalOverlays,
 * moduleHydrators, and footerSegments) plus integration with TableOfContentsService & ModuleService.
 */
class PackBridgeServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        app(PackBridgeService::class)->flush();
        parent::tearDown();
    }

    #[Test]
    public function pack_bridge_is_singleton_and_sanitises_html_attributes_and_head_assets(): void
    {
        $bridge = app(PackBridgeService::class);
        $this->assertSame($bridge, app(PackBridgeService::class));

        $bridge->registerHtmlAttributes(static fn (): array => [
            'data-site-alert' => 'red',
            'onclick' => 'alert(1)',
            'data-empty' => null,
        ]);

        $attrs = $bridge->resolveHtmlAttributes();
        $this->assertSame(['data-site-alert' => 'red'], $attrs);

        $bridge->registerHeadAssets(static fn (): array => [
            ['type' => 'stylesheet', 'href' => '/css/pack-b.css', 'priority' => 20],
            ['type' => 'stylesheet', 'href' => '/css/pack-a.css', 'priority' => 10],
            ['type' => 'stylesheet', 'href' => '/css/pack-a.css', 'priority' => 50], // Duplicate ignored
            ['type' => 'iframe', 'src' => '/bad'], // Invalid type ignored
        ]);

        $assets = $bridge->resolveHeadAssets();
        $this->assertCount(2, $assets);
        $this->assertSame('/css/pack-a.css', $assets[0]['href']);
        $this->assertSame('/css/pack-b.css', $assets[1]['href']);
    }

    #[Test]
    public function nav_actions_enforces_clearance_and_formats_dual_corner_badges(): void
    {
        $bridge = app(PackBridgeService::class);
        $bridge->registerNavActions(static fn (): array => [
            [
                'id' => 'inbox',
                'label' => 'Inbox',
                'icon' => 'bi-envelope',
                'href' => '/correspondence',
                'access_clearance' => 'auth',
                'badge_top_left' => 124,
                'badge_bottom_right' => 'yes',
                'priority' => 10,
            ],
            [
                'id' => 'zero_badge',
                'label' => 'Alerts',
                'icon' => 'bi-bell',
                'href' => '/alerts',
                'access_clearance' => 'public',
                'badge_top_left' => 0,
                'priority' => 20,
            ],
        ]);

        // Guest only sees public item; 0 count hides top-left pill
        $guestNav = app(TableOfContentsService::class)->buildNavigationForUser(null, [], []);
        $this->assertCount(1, $guestNav['navActions']);
        $this->assertSame('zero_badge', $guestNav['navActions'][0]['id']);
        $this->assertNull($guestNav['navActions'][0]['badge_top_left']);

        // Member sees both; uncapped numeric count preserved, bottom-right truncated to 1 uppercase char
        $member = User::factory()->member()->create();
        $memberNav = app(TableOfContentsService::class)->buildNavigationForUser($member, [], []);
        $this->assertCount(2, $memberNav['navActions']);
        $this->assertSame('124', $memberNav['navActions'][0]['badge_top_left']);
        $this->assertSame('Y', $memberNav['navActions'][0]['badge_bottom_right']);
    }

    #[Test]
    public function module_hydrators_global_overlays_and_footer_segments_resolve_cleanly(): void
    {
        $bridge = app(PackBridgeService::class);

        $bridge->registerModuleHydrator('document', static fn (array $settings): array => [
            'hydrated_banner' => 'Hydrated: '.($settings['title'] ?? 'Default'),
        ]);

        $moduleMock = (object) [
            'module_token' => 'document',
            'module_default_settings' => ['title' => 'Briefing'],
            'pivot' => (object) [
                'is_visible' => true,
                'access_clearance' => 'public',
                'book_config' => [],
            ],
        ];

        $resolved = (new ModuleService)->resolveForRender($moduleMock);
        $this->assertNotNull($resolved);
        $this->assertSame('Hydrated: Briefing', $resolved['hydrated']['hydrated_banner']);

        $bridge->registerGlobalOverlays(static fn (): array => [
            ['view' => 'layouts.partials.alerts', 'priority' => 10],
            ['view' => 'layouts.partials.does_not_exist', 'priority' => 5],
        ]);

        $overlays = $bridge->resolveGlobalOverlays();
        $this->assertCount(1, $overlays);
        $this->assertSame('layouts.partials.alerts', $overlays[0]['view']);

        $bridge->registerFooterSegments(static fn (): array => [
            ['label' => 'Status', 'href' => '/status', 'priority' => 10],
        ]);

        $segments = $bridge->resolveFooterSegments();
        $this->assertCount(1, $segments);
        $this->assertSame('Status', $segments[0]['label']);
    }

    #[Test]
    public function media_governance_provider_socket_degrades_null_safely_and_enforces_explicit_deny(): void
    {
        $bridge = app(PackBridgeService::class);

        // Zero-provider null-safe defaults
        $this->assertNull($bridge->canAccessPrivateMedia(null, 'confidential/secret.webp'));
        $this->assertSame([], $bridge->protectedMediaPaths());
        $this->assertSame(0, $bridge->rewriteMediaPathReferences('images/old.png', 'images/old.webp'));
        $this->assertNull($bridge->resolveMediaFocalPoint('/tmp/sample.webp'));

        $grantingProvider = new class implements MediaGovernanceProvider
        {
            public function canAccessPrivatePath(?User $user, string $relativePath): ?bool
            {
                return str_starts_with($relativePath, 'story/') ? true : null;
            }

            public function protectedMediaPaths(): array
            {
                return ['images/general/keep.webp', '/images/general/shared.webp'];
            }

            public function rewriteMediaPathReferences(string $oldPath, string $newPath): int
            {
                return 2;
            }

            public function resolveFocalPoint(string $absolutePath, array $context = []): ?array
            {
                return ['x' => 120, 'y' => 80, 'width' => 400, 'height' => 400];
            }
        };

        $denyingProvider = new class implements MediaGovernanceProvider
        {
            public function canAccessPrivatePath(?User $user, string $relativePath): ?bool
            {
                return $relativePath === 'story/redacted.webp' ? false : null;
            }

            public function protectedMediaPaths(): array
            {
                return ['images\\general\\shared.webp', 'images/general/other.webp'];
            }

            public function rewriteMediaPathReferences(string $oldPath, string $newPath): int
            {
                return 3;
            }

            public function resolveFocalPoint(string $absolutePath, array $context = []): ?array
            {
                return null;
            }
        };

        $bridge->registerMediaGovernanceProvider($grantingProvider, 'story_library');
        $bridge->registerMediaGovernanceProvider($denyingProvider, 'content_shield');

        // Explicit grant vs explicit deny override vs abstain
        $this->assertTrue($bridge->canAccessPrivateMedia(null, 'story/open.webp'));
        $this->assertFalse($bridge->canAccessPrivateMedia(null, 'story/redacted.webp'));
        $this->assertNull($bridge->canAccessPrivateMedia(null, 'unowned/file.webp'));

        // Deduplicated normalised protected paths
        $this->assertSame(
            ['images/general/keep.webp', 'images/general/shared.webp', 'images/general/other.webp'],
            $bridge->protectedMediaPaths()
        );

        // Aggregated DB rewrite count and focal-point resolution
        $this->assertSame(5, $bridge->rewriteMediaPathReferences('images/a.png', 'images/a.webp'));
        $this->assertSame(
            ['x' => 120, 'y' => 80, 'width' => 400, 'height' => 400],
            $bridge->resolveMediaFocalPoint('/tmp/sample.webp')
        );

        // Flush clears providers cleanly
        $bridge->flush();
        $this->assertSame([], $bridge->mediaGovernanceProviders());
    }

    #[Test]
    public function media_credit_persists_accessible_alt_text(): void
    {
        $credit = MediaCredit::create([
            'media_uri' => 'images/general/bridge_'.uniqid().'.webp',
            'alt_text' => 'Main command bridge overlooking a nebula',
            'credit_status' => MediaCredit::STATUS_USER_PROVIDED,
            'is_private' => false,
        ]);

        $this->assertSame('Main command bridge overlooking a nebula', $credit->fresh()->alt_text);
    }
}
