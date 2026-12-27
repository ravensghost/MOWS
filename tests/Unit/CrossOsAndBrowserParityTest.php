<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Zero-database unit guardrail tests verifying Cross-OS (Windows -> Linux)
 * and Cross-Browser (Safari/WebKit) parity across Git config, Vite/Browserslist,
 * CSS, dates, and lowercase asset filenames.
 */
class CrossOsAndBrowserParityTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function gitattributes_and_browserslist_are_configured(): void
    {
        $gitattributesPath = base_path('.gitattributes');
        $this->assertFileExists($gitattributesPath);
        $gitattributes = (string) file_get_contents($gitattributesPath);
        $this->assertStringContainsString('* text=auto eol=lf', $gitattributes);
        $this->assertStringContainsString('*.woff2 binary', $gitattributes);

        $packageJson = json_decode((string) file_get_contents(base_path('package.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($packageJson['browserslist'] ?? null);
        $browserslist = implode(' ', $packageJson['browserslist']);
        $this->assertStringContainsString('Safari >= 15.4', $browserslist);
        $this->assertStringContainsString('iOS >= 15.4', $browserslist);
    }

    #[Test]
    public function css_files_include_cross_os_and_safari_parity_rules(): void
    {
        $layoutCss = (string) file_get_contents(resource_path('css/layout.css'));
        $this->assertStringContainsString('layout/_cross_os.css', $layoutCss);
        $this->assertStringContainsString('layout/_nav_mode.css', $layoutCss);

        $crossOsCss = (string) file_get_contents(resource_path('css/layout/_cross_os.css'));
        $this->assertStringContainsString('scrollbar-gutter: stable;', $crossOsCss);
        $this->assertStringContainsString('.modal-sheet-mobile', $crossOsCss);
        $this->assertStringContainsString('100dvh', $crossOsCss);
        $this->assertStringContainsString('env(safe-area-inset-bottom', $crossOsCss);
        $this->assertStringContainsString('@media (max-width: 767.98px)', $crossOsCss);

        $spacingCss = (string) file_get_contents(resource_path('css/layout/_spacing.css'));
        $this->assertStringContainsString('100dvh', $spacingCss);
        $this->assertStringContainsString('90dvh', $spacingCss);

        $baseCss = (string) file_get_contents(resource_path('css/visual/_base.css'));
        $this->assertStringContainsString('color-scheme: var(--theme-color-scheme, dark);', $baseCss);

        $hoverCss = (string) file_get_contents(resource_path('css/visual/_hover.css'));
        $this->assertStringContainsString('@media (hover: hover) and (pointer: fine)', $hoverCss);
    }

    #[Test]
    public function fonts_css_enforces_font_display_swap(): void
    {
        $fontsCss = (string) file_get_contents(resource_path('css/fonts.css'));
        $faceCount = preg_match_all('/@font-face\s*\{/i', $fontsCss);
        $swapCount = preg_match_all('/font-display\s*:\s*swap\s*;/i', $fontsCss);

        $this->assertGreaterThan(0, $faceCount);
        $this->assertSame($faceCount, $swapCount);
    }

    #[Test]
    public function date_component_normalises_mysql_timestamps_to_iso_8601(): void
    {
        $html = Blade::render('<x-date type="system" primary="22 Dec 2026" iso="2026-12-22 14:30:00" />');

        $this->assertStringContainsString('datetime="2026-12-22T14:30:00+00:00"', $html);
    }

    #[Test]
    public function asset_and_view_filenames_are_lowercase(): void
    {
        $directories = [
            resource_path('views'),
            public_path('skins'),
            public_path('images'),
            public_path('fonts'),
        ];

        // Third-party package view name required by spatie/laravel-honeypot auto-resolution
        $allowedRelativePaths = [
            'views/vendor/honeypot/honeypotFormFields.blade.php',
        ];

        $resourcesRoot = str_replace('\\', '/', rtrim(resource_path(), '/\\')).'/';
        $violations = [];

        foreach ($directories as $dir) {
            if (! is_dir($dir)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }

                $normalisedPath = str_replace('\\', '/', $file->getPathname());
                $relativeResourcePath = str_starts_with($normalisedPath, $resourcesRoot)
                    ? substr($normalisedPath, strlen($resourcesRoot))
                    : null;

                if ($relativeResourcePath !== null && in_array($relativeResourcePath, $allowedRelativePaths, true)) {
                    continue;
                }

                $filename = $file->getFilename();
                if ($filename !== strtolower($filename)) {
                    $violations[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $violations, 'Non-lowercase filenames found: '.implode(', ', $violations));
    }
}
