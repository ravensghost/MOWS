<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\RouteAlias;
use App\Services\TableOfContentsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests verifying outbound `helper_url()` resolution and
 * TableOfContentsService `destination_url` rewriting via RouteAliasService.
 */
class RouteAliasOutboundTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function helper_url_resolves_static_prefix_and_parameterised_aliases(): void
    {
        RouteAlias::create([
            'canonical_path' => '/volumes',
            'alias_path' => '/missions',
            'is_active' => true,
        ]);

        RouteAlias::create([
            'canonical_path' => '/admin',
            'alias_path' => '/command',
            'is_active' => true,
        ]);

        RouteAlias::create([
            'canonical_path' => '/bio/{division}/{persona}',
            'alias_path' => '/crew/{division}/{persona}',
            'is_active' => true,
        ]);

        $this->assertSame(url('/missions'), helper_url('/volumes'));
        $this->assertSame(url('/missions?sort=recent#top'), helper_url('/volumes?sort=recent#top'));
        $this->assertSame(url('/command/books'), helper_url('/admin/books'));
        $this->assertSame(url('/crew/science/spock'), helper_url('/bio/science/spock'));
    }

    #[Test]
    public function helper_url_leaves_external_urls_anchors_and_reserved_paths_untouched(): void
    {
        $this->assertSame(url('/'), helper_url('/'));
        $this->assertSame('#section-2', helper_url('#section-2'));
        $this->assertSame('https://mows.download/manual', helper_url('https://mows.download/manual'));
        $this->assertSame(url('/login'), helper_url('/login'));
        $this->assertSame(url('/verify-email/1/hash?signature=abc'), helper_url('/verify-email/1/hash?signature=abc'));
    }

    #[Test]
    public function table_of_contents_service_rewrites_destination_url_and_preserves_canonical_url(): void
    {
        RouteAlias::create([
            'canonical_path' => '/volumes',
            'alias_path' => '/missions',
            'is_active' => true,
        ]);

        $preloadedLinks = [
            [
                'id' => 1,
                'translation_code_key' => 'public_label_StoryLibrary',
                'destination_url' => '/volumes',
                'display_location' => 'primary',
                'access_clearance' => 'public',
                'required_permission' => null,
                'window_target' => '_self',
                'parent_entry_id' => null,
                'group_title' => 'Public',
            ],
            [
                'id' => 2,
                'translation_code_key' => 'public_label_External',
                'destination_url' => 'https://mows.download/manual',
                'display_location' => 'primary',
                'access_clearance' => 'public',
                'required_permission' => null,
                'window_target' => '_blank',
                'parent_entry_id' => null,
                'group_title' => 'Public',
            ],
        ];

        $nav = app(TableOfContentsService::class)->buildNavigationForUser(null, $preloadedLinks, []);

        $aliased = $nav['primaryNav']->firstWhere('id', 1);
        $external = $nav['primaryNav']->firstWhere('id', 2);

        $this->assertNotNull($aliased);
        $this->assertSame('/missions', $aliased->destination_url);
        $this->assertSame('/volumes', $aliased->canonical_url);

        $this->assertNotNull($external);
        $this->assertSame('https://mows.download/manual', $external->destination_url);
    }
}
