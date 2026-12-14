<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\ThematicBindingController;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Unit tests for ThematicBindingController's CSS variable scanner,
 * 8-digit hex (#RRGGBBAA) colour detection, variable categorisation,
 * and inline usage comment formatting.
 */
class ThematicBindingCssParserTest extends TestCase
{
    /**
     * Invoke a private helper on ThematicBindingController via reflection.
     *
     * @param  array<int, mixed>  $args
     */
    private function invokePrivate(string $method, array $args = []): mixed
    {
        $controller = new ThematicBindingController();
        $reflection = new ReflectionMethod($controller, $method);

        return $reflection->invokeArgs($controller, $args);
    }

    #[Test]
    public function scan_theme_variable_usage_discovers_theme_variables_and_excludes_bootstrap_icons(): void
    {
        [$usage, $defaults] = $this->invokePrivate('scanThemeVariableUsage');

        $this->assertIsArray($usage);
        $this->assertIsArray($defaults);
        $this->assertNotEmpty($usage, 'Expected resources/css/ to contain at least one --theme-* variable.');
        $this->assertNotEmpty($defaults);

        foreach ($usage as $varName => $fileMap) {
            $this->assertStringStartsWith('--theme-', $varName);
            $this->assertArrayNotHasKey('bootstrap-icons.min.css', $fileMap);
        }
    }

    #[Test]
    public function build_grouped_variables_validates_eight_digit_hex_and_non_hex_values(): void
    {
        $variables = [
            '--theme-bg-primary'     => '#0F172AFF', // Valid 8-digit hex (#RRGGBBAA)
            '--theme-text-primary'   => '#E2E8F0',   // Valid 6-digit hex
            '--theme-border-accent'  => '#FFF',      // Valid 3-digit hex
            '--theme-radius-card'    => '0.5rem',    // Non-hex dimension
            '--theme-bg-overlay'     => 'rgba(0, 0, 0, 0.5)', // Non-hex CSS function
            '--theme-accent-invalid' => '#123456789', // 9-digit invalid hex
        ];

        $usage = [
            '--theme-bg-primary' => [
                'visual.css' => ['.card', '.panel', '.modal', '.drawer'],
            ],
        ];

        $grouped = $this->invokePrivate('buildGroupedVariables', [$variables, $usage]);

        // Flatten grouped variables by variable key for targeted assertions
        $flat = [];
        foreach ($grouped as $groupName => $items) {
            foreach ($items as $key => $meta) {
                $flat[$key] = array_merge($meta, ['group' => $groupName]);
            }
        }

        // Hex detection assertions
        $this->assertTrue($flat['--theme-bg-primary']['isHex']);
        $this->assertTrue($flat['--theme-text-primary']['isHex']);
        $this->assertTrue($flat['--theme-border-accent']['isHex']);
        $this->assertFalse($flat['--theme-radius-card']['isHex']);
        $this->assertFalse($flat['--theme-bg-overlay']['isHex']);
        $this->assertFalse($flat['--theme-accent-invalid']['isHex']);

        // Usage & truncation assertions (4 selectors -> shows first 2 + "+2")
        $this->assertTrue($flat['--theme-bg-primary']['isUsed']);
        $this->assertStringContainsString('visual.css (.card, .panel +2)', $flat['--theme-bg-primary']['shortUsageText']);
        $this->assertStringContainsString('.drawer', $flat['--theme-bg-primary']['fullUsageTooltip']);

        // Unused variable fallback assertions
        $this->assertFalse($flat['--theme-radius-card']['isUsed']);
        $this->assertSame('Theme Bg Primary', $flat['--theme-bg-primary']['label']);
    }

    #[Test]
    public function build_grouped_variables_assigns_expected_categories_by_prefix(): void
    {
        $variables = [
            '--theme-font-body'      => 'Inter, sans-serif',
            '--theme-panel-surface'  => '#1E293BFF',
            '--theme-banner-height'  => '180px',
            '--theme-sidebar-width'  => '250px',
            '--theme-button-bg'      => '#2563EBFF',
            '--theme-shadow-card'    => '0 4px 6px #00000040',
            '--theme-custom-glow'    => '#38BDF8FF',
        ];

        $grouped = $this->invokePrivate('buildGroupedVariables', [$variables, []]);

        $this->assertArrayHasKey('--theme-font-body', $grouped['Typography & Fonts']);
        $this->assertArrayHasKey('--theme-panel-surface', $grouped['Backgrounds & Panels']);
        $this->assertArrayHasKey('--theme-banner-height', $grouped['Branding & Header']);
        $this->assertArrayHasKey('--theme-sidebar-width', $grouped['Layout & Dimensions']);
        $this->assertArrayHasKey('--theme-button-bg', $grouped['Forms & Inputs']);
        $this->assertArrayHasKey('--theme-shadow-card', $grouped['Borders & Styling']);
        $this->assertArrayHasKey('--theme-custom-glow', $grouped['Colours & Misc Variables']);
    }

    #[Test]
    public function format_usage_comment_handles_empty_deduplicated_and_truncated_selectors(): void
    {
        $unused = $this->invokePrivate('formatUsageComment', [[]]);
        $this->assertSame('UNUSED in resources/css', $unused);

        $formatted = $this->invokePrivate('formatUsageComment', [[
            'visual.css' => ['.btn', '.btn', '.card', '.modal', '.alert', '.badge'],
            'layout.css' => ['.grid-shell'],
        ]]);

        // Files are sorted alphabetically (layout.css before visual.css) and selectors truncate after 3
        $this->assertSame(
            'Used in: layout.css (.grid-shell) | visual.css (.btn, .card, .modal +2 more)',
            $formatted
        );
    }

    #[Test]
    public function get_structural_options_exposes_all_core_layout_dimension_presets(): void
    {
        $options = $this->invokePrivate('getStructuralOptions');

        $this->assertArrayHasKey('--theme-radius', $options);
        $this->assertArrayHasKey('--theme-sidebar-width', $options);
        $this->assertArrayHasKey('--theme-drawer-width', $options);
        $this->assertArrayHasKey('--theme-container-max-width', $options);
        $this->assertArrayHasKey('--theme-button-padding', $options);
        $this->assertArrayHasKey('--theme-input-height', $options);

        $this->assertArrayHasKey('9999px', $options['--theme-radius']);
        $this->assertArrayHasKey('100%', $options['--theme-container-max-width']);
    }
}