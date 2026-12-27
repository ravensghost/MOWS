<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ThematicBindingCssParser;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Zero-database unit tests verifying Stage 4A pure-router CSS architecture
 * (`layout.css` -> `layout/_nav_mode.css` & `layout/_cross_os.css`)
 * and compatibility with ThematicBindingCssParser variable discovery.
 */
class LayoutStylesheetArchitectureTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function layout_css_is_a_pure_router_importing_all_eight_modular_partials(): void
    {
        $layoutPath = resource_path('css/layout.css');
        $this->assertFileExists($layoutPath);

        $raw = (string) File::get($layoutPath);
        $stripped = trim((string) preg_replace('/\/\*.*?\*\//s', '', $raw));

        // Pure router rule: zero raw CSS blocks (no curly braces)
        $this->assertStringNotContainsString('{', $stripped);
        $this->assertStringNotContainsString('}', $stripped);

        $expectedImports = [
            'layout/_grid.css',
            'layout/_flexbox.css',
            'layout/_spacing.css',
            'layout/_positioning.css',
            'layout/_transitions.css',
            'layout/_primitives.css',
            'layout/_nav_mode.css',
            'layout/_cross_os.css',
        ];

        foreach ($expectedImports as $partial) {
            $this->assertStringContainsString($partial, $stripped);
            $this->assertFileExists(resource_path('css/'.$partial));
        }
    }

    #[Test]
    public function nav_mode_stylesheet_defines_shell_dock_drawer_badge_and_mobile_classes(): void
    {
        $content = (string) File::get(resource_path('css/layout/_nav_mode.css'));

        $requiredSelectors = [
            '.layout-container-full',
            '.layout-container-boxed',
            '.nav-axis-horizontal',
            '.nav-axis-vertical',
            '.layout-shell-dock',
            '.layout-shell-dock-left',
            '.layout-shell-dock-right',
            '.layout-dock-track',
            '.nav-axis-dock',
            '.dock-zone-top',
            '.dock-zone-middle',
            '.dock-zone-bottom',
            '.dock-item',
            '.dock-flyout',
            '.nav-slot-start',
            '.nav-slot-end',
            '.drawer-panel',
            '.drawer-edge-right',
            '.drawer-edge-left',
            '.drawer-edge-top',
            '.drawer-edge-bottom',
            '.nav-action-wrapper',
            '.nav-badge-tl',
            '.nav-badge-br',
            '.mobile-nav-bottom_bar',
            '.mobile-nav-drawer .mobile-drawer-fab',
        ];

        foreach ($requiredSelectors as $selector) {
            $this->assertStringContainsString($selector, $content, "Missing selector [{$selector}] in _nav_mode.css.");
        }
    }

    #[Test]
    public function cross_os_stylesheet_preserves_parity_guardrails_and_theme_parser_scans_cleanly(): void
    {
        $crossOs = (string) File::get(resource_path('css/layout/_cross_os.css'));

        $this->assertStringContainsString('scrollbar-gutter: stable', $crossOs);
        $this->assertStringContainsString('.modal-sheet-mobile', $crossOs);
        $this->assertStringContainsString('100dvh', $crossOs);
        $this->assertStringContainsString('(hover: hover) and (pointer: fine)', $crossOs);
        $this->assertStringContainsString('.ProseMirror', $crossOs);

        [$usage, $defaults] = (new ThematicBindingCssParser)->scanThemeVariableUsage();

        $this->assertArrayHasKey('--theme-width-dock', $defaults);
        $this->assertArrayHasKey('--theme-drawer-width', $defaults);
        $this->assertArrayHasKey('_nav_mode.css', $usage['--theme-width-dock']);
    }
}
