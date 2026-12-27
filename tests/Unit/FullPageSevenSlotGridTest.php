<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Book;
use App\Models\Grid;
use App\Models\GridModule;
use App\Services\PackBridgeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests verifying Stage 4C Full-Page 7-Slot Grid shell decoupling:
 * Strict No-Fallback Rule in layouts/app.blade.php & grid-wrapper.blade.php,
 * Side Dock mode, dual mobile modes, non-visual code slot, PackBridgeService
 * sockets, and componentised header/footer/table_of_contents partials.
 */
class FullPageSevenSlotGridTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        app(PackBridgeService::class)->flush();
        parent::tearDown();
    }

    private function createSevenSlotBook(string $url, array $flagOverrides = []): Book
    {
        $grid = Grid::create(['grid_title' => '7-Slot Test Grid '.uniqid()]);

        $slots = [
            ['header', 12, 1, 0],
            ['nav', 12, 1, 1],
            ['page_header', 12, 1, 2],
            ['page_action', 12, 1, 3],
            ['content', 12, 1, 10],
            ['footer', 12, 1, 990],
            ['code', 12, 1, 999],
        ];

        foreach ($slots as [$title, $col, $row, $order]) {
            GridModule::create([
                'grid_id' => $grid->id,
                'grid_module_title' => $title,
                'column_span' => $col,
                'row_span' => $row,
                'grid_module_sort_order' => $order,
            ]);
        }

        $book = Book::create([
            'book_title' => '7-Slot Book',
            'book_url' => $url,
            'is_published' => true,
            'grid_id' => $grid->id,
        ]);

        $book->setAttrs(array_merge(
            Book::defaultLayoutAttributesForUrl($url),
            $flagOverrides
        ));

        return Book::forUrl($url)->publishedWithLayout()->firstOrFail();
    }

    #[Test]
    public function layouts_app_has_zero_hardcoded_shell_includes_and_wires_pack_bridge_sockets(): void
    {
        $appBlade = (string) File::get(resource_path('views/layouts/app.blade.php'));

        $this->assertStringNotContainsString("@includeIf('layouts.partials.header')", $appBlade);
        $this->assertStringNotContainsString('layouts.partials.table_of_contents', $appBlade);
        $this->assertStringNotContainsString("@includeIf('layouts.partials.footer')", $appBlade);

        $this->assertStringContainsString('$htmlAttributes', $appBlade);
        $this->assertStringContainsString('$headAssets', $appBlade);
        $this->assertStringContainsString('$globalOverlays', $appBlade);
    }

    #[Test]
    public function grid_wrapper_enforces_strict_no_fallback_rule_on_missing_grid_or_flags(): void
    {
        $missingBookThrown = false;
        try {
            Blade::render('<x-grid-wrapper :book="null" />');
        } catch (\Throwable $e) {
            $missingBookThrown = str_contains($e->getMessage(), 'requires a Book instance');
        }
        $this->assertTrue($missingBookThrown, 'Expected RuntimeException when book is null.');

        $unseededBook = Book::create([
            'book_title' => 'Unseeded Flags Book',
            'book_url' => '/unseeded-flags-'.uniqid(),
            'is_published' => true,
        ]);

        $missingGridThrown = false;
        try {
            Blade::render('<x-grid-wrapper :book="$book" />', ['book' => $unseededBook]);
        } catch (\Throwable $e) {
            $missingGridThrown = str_contains($e->getMessage(), 'no configured Grid layout');
        }
        $this->assertTrue($missingGridThrown, 'Expected RuntimeException when Book has no Grid.');
    }

    #[Test]
    public function grid_wrapper_renders_seven_slots_side_dock_and_outside_code_slot(): void
    {
        $book = $this->createSevenSlotBook('/dock-test-'.uniqid(), [
            'container_width' => 'w-full',
            'nav_orientation' => 'dock',
            'dock_edge' => 'right',
            'mobile_nav_mode' => 'bottom_bar',
            'drawer_button_pos' => 'start',
            'drawer_open_edge' => 'left',
        ]);

        app(PackBridgeService::class)->registerNavActions(static fn (): array => [[
            'id' => 'alerts',
            'label' => 'Alerts',
            'icon' => 'bi-bell',
            'href' => '/alerts',
            'badge_top_left' => 42,
            'badge_bottom_right' => 'y',
        ]]);

        app(PackBridgeService::class)->registerFooterSegments(static fn (): array => [[
            'label' => 'System Status',
            'href' => '/status',
        ]]);

        $html = Blade::render(
            '<x-grid-wrapper :book="$book">
                <x-slot:page_header><h1>Dock Title</h1></x-slot:page_header>
                <x-slot:content><p>Main Canvas Body</p></x-slot:content>
                <x-slot:code><div id="outside-grid-modal">Modal Marker</div></x-slot:code>
            </x-grid-wrapper>',
            ['book' => $book]
        );

        $this->assertStringContainsString('layout-container-full', $html);
        $this->assertStringContainsString('layout-shell-dock', $html);
        $this->assertStringContainsString('layout-shell-dock-right', $html);
        $this->assertStringContainsString('layout-dock-track', $html);
        $this->assertStringContainsString('layout-has-bottom-bar', $html);
        $this->assertStringContainsString('nav-axis-dock', $html);
        $this->assertStringContainsString('drawer-edge-left', $html);
        $this->assertStringContainsString('mobile-nav-bottom_bar', $html);
        $this->assertStringContainsString('nav-badge-tl', $html);
        $this->assertStringContainsString('>42<', $html);
        $this->assertStringContainsString('nav-badge-br', $html);
        $this->assertStringContainsString('>Y<', $html);
        $this->assertStringContainsString('System Status', $html);
        $this->assertStringContainsString('data-global-sync="header"', $html);
        $this->assertStringContainsString('data-global-sync="footer"', $html);

        // Verify non-visual code slot renders outside the grid wrapper and never creates a grid cell
        $this->assertStringContainsString('id="outside-grid-modal"', $html);
        $this->assertStringNotContainsString('data-grid-slot="code"', $html);
        // Empty page_action cell is omitted cleanly
        $this->assertStringNotContainsString('data-grid-slot="pageaction"', $html);
    }
}
