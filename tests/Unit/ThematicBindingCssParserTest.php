<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ThematicBindingCssParser;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for App\Services\ThematicBindingCssParser covering live CSS scanning,
 * 8-digit hex (#RRGGBBAA) validation, variable categorisation, and @layer skin :root compilation.
 */
class ThematicBindingCssParserTest extends TestCase
{
    private ThematicBindingCssParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new ThematicBindingCssParser;
    }

    #[Test]
    public function scan_theme_variable_usage_discovers_theme_variables_and_excludes_bootstrap_icons(): void
    {
        [$usage, $defaults] = $this->parser->scanThemeVariableUsage();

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
    public function is_valid_hex_colour_validates_three_to_eight_digit_hex_values(): void
    {
        $this->assertTrue($this->parser->isValidHexColour('#0F172AFF'));
        $this->assertTrue($this->parser->isValidHexColour('#E2E8F0'));
        $this->assertTrue($this->parser->isValidHexColour('#FFF'));

        $this->assertFalse($this->parser->isValidHexColour('0.5rem'));
        $this->assertFalse($this->parser->isValidHexColour('rgba(0, 0, 0, 0.5)'));
        $this->assertFalse($this->parser->isValidHexColour('#123456789'));
        $this->assertFalse($this->parser->isValidHexColour('#GGGGGG'));
    }

    #[Test]
    public function build_grouped_variables_assigns_categories_hex_flags_and_usage_tooltips(): void
    {
        $variables = [
            '--theme-font-body' => 'Inter, sans-serif',
            '--theme-bg-primary' => '#0F172AFF',
            '--theme-banner-height' => '180px',
            '--theme-sidebar-width' => '250px',
            '--theme-button-bg' => '#2563EBFF',
            '--theme-shadow-card' => '0 4px 6px #00000040',
            '--theme-custom-glow' => '#38BDF8FF',
        ];

        $usage = [
            '--theme-bg-primary' => [
                'visual.css' => ['.card', '.panel', '.modal', '.drawer'],
            ],
        ];

        $grouped = $this->parser->buildGroupedVariables($variables, $usage);

        $this->assertArrayHasKey('--theme-font-body', $grouped['Typography & Fonts']);
        $this->assertArrayHasKey('--theme-bg-primary', $grouped['Backgrounds & Panels']);
        $this->assertArrayHasKey('--theme-banner-height', $grouped['Branding & Header']);
        $this->assertArrayHasKey('--theme-sidebar-width', $grouped['Layout & Dimensions']);
        $this->assertArrayHasKey('--theme-button-bg', $grouped['Forms & Inputs']);
        $this->assertArrayHasKey('--theme-shadow-card', $grouped['Borders & Styling']);
        $this->assertArrayHasKey('--theme-custom-glow', $grouped['Colours & Misc Variables']);

        $bgMeta = $grouped['Backgrounds & Panels']['--theme-bg-primary'];
        $this->assertTrue($bgMeta['isHex']);
        $this->assertTrue($bgMeta['isUsed']);
        $this->assertSame('Theme Bg Primary', $bgMeta['label']);
        $this->assertStringContainsString('visual.css (.card, .panel +2)', $bgMeta['shortUsageText']);
        $this->assertStringContainsString('.drawer', $bgMeta['fullUsageTooltip']);

        $fontMeta = $grouped['Typography & Fonts']['--theme-font-body'];
        $this->assertFalse($fontMeta['isHex']);
        $this->assertFalse($fontMeta['isUsed']);
    }

    #[Test]
    public function format_usage_comment_handles_empty_deduplicated_and_truncated_selectors(): void
    {
        $this->assertSame('UNUSED in resources/css', $this->parser->formatUsageComment([]));

        $formatted = $this->parser->formatUsageComment([
            'visual.css' => ['.btn', '.btn', '.card', '.modal', '.alert', '.badge'],
            'layout.css' => ['.grid-shell'],
        ]);

        $this->assertSame(
            'Used in: layout.css (.grid-shell) | visual.css (.btn, .card, .modal +2 more)',
            $formatted
        );
    }

    #[Test]
    public function compile_root_css_wraps_output_in_layer_skin_formats_variables_and_round_trips(): void
    {
        $usageMap = [
            '--theme-bg-primary' => ['visual.css' => ['.card']],
            '--theme-bg-image' => ['visual.css' => ['.hero']],
        ];

        $css = $this->parser->compileRootCss([
            '--theme-bg-primary' => '#0F172AFF',
            '--theme-bg-image' => '/images/general/starfield.webp',
            '--not-a-theme-var' => '#000000FF',
            '--theme-legacy-var' => '#111111FF',
        ], $usageMap);

        $this->assertStringStartsWith('@layer skin {', $css);
        $this->assertStringContainsString('--theme-bg-primary: #0F172AFF; /* Used in: visual.css (.card) */', $css);
        $this->assertStringContainsString("--theme-bg-image: url('/images/general/starfield.webp'); /* Used in: visual.css (.hero) */", $css);
        $this->assertStringNotContainsString('--not-a-theme-var', $css);
        $this->assertStringNotContainsString('--theme-legacy-var', $css);

        // Verify parseSavedVariables() cleanly reads back @layer skin wrapped tokens
        $tempCss = storage_path('framework/testing_layer_skin_'.uniqid().'.css');
        file_put_contents($tempCss, $css);

        try {
            $parsed = $this->parser->parseSavedVariables($tempCss);
            $this->assertSame('#0F172AFF', $parsed['--theme-bg-primary'] ?? null);
            $this->assertSame('/images/general/starfield.webp', $parsed['--theme-bg-image'] ?? null);
        } finally {
            @unlink($tempCss);
        }
    }

    #[Test]
    public function get_structural_options_exposes_all_core_layout_dimension_presets(): void
    {
        $options = $this->parser->getStructuralOptions();

        $this->assertArrayHasKey('--theme-radius', $options);
        $this->assertArrayHasKey('--theme-sidebar-width', $options);
        $this->assertArrayHasKey('--theme-drawer-width', $options);
        $this->assertArrayHasKey('--theme-container-max-width', $options);
        $this->assertArrayHasKey('--theme-button-padding', $options);
        $this->assertArrayHasKey('--theme-input-height', $options);
    }
}
