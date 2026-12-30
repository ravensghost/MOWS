<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\PackBridgeService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Isolated Blade component rendering tests for Batch 2 polymorphic expansions,
 * PackBridgeService @default ComponentViewProvider seams, and helpSlug links.
 */
class SharedComponentExpansionsTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    protected function tearDown(): void
    {
        app(PackBridgeService::class)->flush();
        parent::tearDown();
    }

    #[Test]
    public function renders_new_display_sub_components(): void
    {
        $progress = Blade::render('<x-display type="progress" :value="60" :max="100" label="Completion" />');
        $this->assertStringContainsString('role="progressbar"', $progress);
        $this->assertStringContainsString('60%', $progress);

        $timeline = Blade::render('<x-display type="timeline" :items="$items" />', [
            'items' => [['title' => 'First Contact', 'date' => '2371', 'body' => 'Arrival at sector.']],
        ]);
        $this->assertStringContainsString('First Contact', $timeline);

        $cert = Blade::render('<x-display type="certificate" title="Command Qualification" recipient="Jane Doe" verification-code="CERT-123" />');
        $this->assertStringContainsString('Command Qualification', $cert);
        $this->assertStringContainsString('CERT-123', $cert);

        $style = Blade::render('<x-display type="style" title="LCARS" :swatches="$swatches" font-family="Antonio" />', [
            'swatches' => ['Primary' => '#3B82F6FF'],
        ]);
        $this->assertStringContainsString('LCARS', $style);
        $this->assertStringContainsString('#3B82F6FF', $style);
    }

    #[Test]
    public function renders_new_metadata_modal_drawer_and_pagination_components(): void
    {
        $tags = Blade::render('<x-metadata type="tags" name="story_tags" value="sci-fi, drama" />');
        $this->assertStringContainsString('data-metadata-tags="true"', $tags);

        $range = Blade::render('<x-metadata type="range" name="opacity" :value="75" :min="0" :max="100" />');
        $this->assertStringContainsString('type="range"', $range);

        $drawer = Blade::render('<x-modal type="drawer" show="modals.drawer.isOpen">Drawer Body</x-modal>');
        $this->assertStringContainsString('Drawer Body', $drawer);
        $this->assertStringContainsString('role="dialog"', $drawer);

        $paginator = new LengthAwarePaginator(['a', 'b'], 20, 2, 2, ['path' => '/items']);
        $pagination = Blade::render('<x-page-action type="pagination" :paginator="$paginator" />', compact('paginator'));
        $this->assertStringContainsString('Page 2 / 10', $pagination);
    }

    #[Test]
    public function renders_contextual_help_slug_link_on_page_header_and_action_bar(): void
    {
        $header = Blade::render('<x-page-header title="Books" help-slug="grid-builder" :show-back="false" />');
        $this->assertStringContainsString('/manual/grid-builder', $header);
        $this->assertStringContainsString('target="_blank"', $header);

        $bar = Blade::render('<x-page-action type="bar" help-slug="media-backup" />');
        $this->assertStringContainsString('/manual/media-backup', $bar);
    }

    #[Test]
    public function default_pack_bridge_seam_resolves_custom_component_views(): void
    {
        app(PackBridgeService::class)->registerProvider('ComponentViewProvider', new class
        {
            public function resolveComponentView(string $component, string $type): ?string
            {
                if ($component === 'badge' && $type === 'custom_pack_badge') {
                    return 'components.badge.pill';
                }

                return null;
            }
        }, 'test_pack');

        $html = Blade::render('<x-badge type="custom_pack_badge">Pack Badge</x-badge>');
        $this->assertStringContainsString('Pack Badge', $html);
    }
}
