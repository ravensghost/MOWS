<?php

declare(strict_types=1);

namespace App\Services;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Parses, scans, categorises, and compiles custom `--theme-*` CSS variables
 * for the Thematic Bindings skin customiser.
 */
class ThematicBindingCssParser
{
    public const CUSTOM_CSS_BEGIN = '/* === BEGIN CUSTOM SKIN CSS === */';

    public const CUSTOM_CSS_END = '/* === END CUSTOM SKIN CSS === */';

    /**
     * Validate whether a CSS value is a 3-to-8 digit hex colour (#RGB, #RRGGBB, #RRGGBBAA).
     */
    public function isValidHexColour(string $value): bool
    {
        return (bool) preg_match('/^#[a-fA-F0-9]{3,8}$/', trim($value));
    }

    /**
     * Parse saved custom --theme-* variables from a compiled theme.css file
     * (supports both legacy unlayered :root blocks and @layer skin wrapped blocks).
     *
     * @return array<string, string>
     */
    public function parseSavedVariables(string $cssPath): array
    {
        $savedVariables = [];

        if (! file_exists($cssPath)) {
            return $savedVariables;
        }

        $content = (string) file_get_contents($cssPath);
        $cleanContent = (string) preg_replace('/\/\*.*?\*\//s', '', $content);

        if (preg_match_all('/(--[a-zA-Z0-9\-]+)\s*:\s*([^;]+);/', $cleanContent, $matches)) {
            foreach ($matches[1] as $index => $key) {
                $rawVal = trim($matches[2][$index]);
                if (preg_match('/^url\([\'" ]?(.*?)[\'" ]?\)$/i', $rawVal, $urlMatches)) {
                    $savedVariables[trim($key)] = $urlMatches[1];
                } else {
                    $savedVariables[trim($key)] = $rawVal;
                }
            }
        }

        return $savedVariables;
    }

    /**
     * Scan resources/css/ (local dev) or compiled public/build/assets/*.css (production)
     * to find where each --theme-* variable is called and extract its default fallback value.
     *
     * @return array{0: array<string, array<string, array<int, string>>>, 1: array<string, string>}
     */
    public function scanThemeVariableUsage(?string $sourceDir = null, ?string $buildAssetsDir = null): array
    {
        $cssFiles = [];

        $resolvedSourceDir = $sourceDir ?? resource_path('css');
        if (is_dir($resolvedSourceDir)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($resolvedSourceDir, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if ($file->getExtension() !== 'css' || $file->getFilename() === 'bootstrap-icons.min.css') {
                    continue;
                }
                $cssFiles[$file->getFilename()] = (string) $file->getRealPath();
            }
        }

        // Production / shared-hosting fallback: scan compiled Vite CSS in public/build/assets/
        if (empty($cssFiles)) {
            $resolvedBuildDir = $buildAssetsDir ?? public_path('build/assets');
            if (is_dir($resolvedBuildDir)) {
                foreach (glob($resolvedBuildDir.DIRECTORY_SEPARATOR.'*.css') ?: [] as $compiledPath) {
                    $cssFiles[basename($compiledPath)] = $compiledPath;
                }
            }
        }

        if (empty($cssFiles)) {
            return [[], []];
        }

        $usage = [];
        $defaults = [];

        foreach ($cssFiles as $fileName => $realPath) {
            $content = @file_get_contents($realPath);
            if ($content === false || $content === '') {
                continue;
            }

            $cleanContent = (string) preg_replace('/\/\*.*?\*\//s', '', $content);

            if (preg_match_all('/([^{}]+)\{([^{}]+)\}/s', $cleanContent, $blocks, PREG_SET_ORDER)) {
                foreach ($blocks as $block) {
                    $selector = trim((string) preg_replace('/\s+/', ' ', $block[1]));
                    $body = $block[2];

                    if (preg_match_all('/var\(\s*(--theme-[a-zA-Z0-9\-]+)\s*(?:,\s*((?:[^()]+|\([^()]*\))*))?\)/', $body, $varMatches, PREG_SET_ORDER)) {
                        foreach ($varMatches as $match) {
                            $varName = trim($match[1]);
                            $fallback = isset($match[2]) ? trim($match[2]) : '';

                            $usage[$varName][$fileName][] = $selector;

                            if (! isset($defaults[$varName]) && $fallback !== '' && ! str_starts_with($fallback, 'var(')) {
                                if (preg_match('/^url\([\'" ]?(.*?)[\'" ]?\)$/i', $fallback, $urlMatches)) {
                                    $defaults[$varName] = $urlMatches[1];
                                } else {
                                    $defaults[$varName] = $fallback;
                                }
                            } elseif (! isset($defaults[$varName])) {
                                $defaults[$varName] = '';
                            }
                        }
                    }
                }
            }
        }

        return [$usage, $defaults];
    }

    /**
     * Build the categorised and pre-formatted array of theme variables for the Blade view.
     *
     * @param  array<string, string>  $themeVariables
     * @param  array<string, array<string, array<int, string>>>  $themeUsage
     * @return array<string, array<string, array{
     *     value: string,
     *     label: string,
     *     isHex: bool,
     *     isUsed: bool,
     *     shortUsageText: string,
     *     fullUsageTooltip: string
     * }>>
     */
    public function buildGroupedVariables(array $themeVariables, array $themeUsage): array
    {
        $categoryMap = [
            'font' => lexicon('label_ThematicBindings_GroupTypography', 'Typography & Fonts'),
            'text' => lexicon('label_ThematicBindings_GroupTypography', 'Typography & Fonts'),
            'h' => lexicon('label_ThematicBindings_GroupTypography', 'Typography & Fonts'),
            'p' => lexicon('label_ThematicBindings_GroupTypography', 'Typography & Fonts'),
            'bg' => lexicon('label_ThematicBindings_GroupBackgrounds', 'Backgrounds & Panels'),
            'base' => lexicon('label_ThematicBindings_GroupBackgrounds', 'Backgrounds & Panels'),
            'panel' => lexicon('label_ThematicBindings_GroupBackgrounds', 'Backgrounds & Panels'),
            'backdrop' => lexicon('label_ThematicBindings_GroupBackgrounds', 'Backgrounds & Panels'),
            'banner' => lexicon('label_ThematicBindings_GroupBranding', 'Branding & Header'),
            'logo' => lexicon('label_ThematicBindings_GroupBranding', 'Branding & Header'),
            'title' => lexicon('label_ThematicBindings_GroupBranding', 'Branding & Header'),
            'sidebar' => lexicon('label_ThematicBindings_GroupLayout', 'Layout & Dimensions'),
            'drawer' => lexicon('label_ThematicBindings_GroupLayout', 'Layout & Dimensions'),
            'container' => lexicon('label_ThematicBindings_GroupLayout', 'Layout & Dimensions'),
            'width' => lexicon('label_ThematicBindings_GroupLayout', 'Layout & Dimensions'),
            'height' => lexicon('label_ThematicBindings_GroupLayout', 'Layout & Dimensions'),
            'padding' => lexicon('label_ThematicBindings_GroupLayout', 'Layout & Dimensions'),
            'margin' => lexicon('label_ThematicBindings_GroupLayout', 'Layout & Dimensions'),
            'gap' => lexicon('label_ThematicBindings_GroupLayout', 'Layout & Dimensions'),
            'input' => lexicon('label_ThematicBindings_GroupForms', 'Forms & Inputs'),
            'button' => lexicon('label_ThematicBindings_GroupForms', 'Forms & Inputs'),
            'radius' => lexicon('label_ThematicBindings_GroupBorders', 'Borders & Styling'),
            'border' => lexicon('label_ThematicBindings_GroupBorders', 'Borders & Styling'),
            'shadow' => lexicon('label_ThematicBindings_GroupBorders', 'Borders & Styling'),
            'transition' => lexicon('label_ThematicBindings_GroupBorders', 'Borders & Styling'),
        ];

        $defaultGroup = lexicon('label_ThematicBindings_GroupMisc', 'Colours & Misc Variables');
        $groupedVars = [];

        foreach ($themeVariables as $key => $value) {
            $stripped = str_replace('--theme-', '', (string) $key);
            $prefix = explode('-', $stripped)[0];
            $groupName = $categoryMap[$prefix] ?? $defaultGroup;

            $label = ucwords(str_replace(['--', '-'], ['', ' '], (string) $key));
            $isHex = $this->isValidHexColour((string) $value);

            $varUsage = $themeUsage[$key] ?? [];
            $shortParts = [];
            $fullParts = [];

            foreach ($varUsage as $cssFile => $selectors) {
                $uniqueSel = array_unique($selectors);
                $fullParts[] = $cssFile.': '.implode(', ', $uniqueSel);

                $shownSel = array_slice($uniqueSel, 0, 2);
                $moreCount = count($uniqueSel) - count($shownSel);
                $shortParts[] = $cssFile.' ('.implode(', ', $shownSel).($moreCount > 0 ? " +{$moreCount}" : '').')';
            }

            $shortUsageText = ! empty($shortParts)
                ? implode(' | ', $shortParts)
                : lexicon('msg_ThematicBindings_VarUnused', 'Unused in resources/css');

            $fullUsageTooltip = ! empty($fullParts)
                ? implode(' • ', $fullParts)
                : lexicon('tooltip_ThematicBindings_VarUnused', 'Not currently referenced in any resources/css stylesheet.');

            $groupedVars[$groupName][$key] = [
                'value' => $value,
                'label' => $label,
                'isHex' => $isHex,
                'isUsed' => ! empty($varUsage),
                'shortUsageText' => $shortUsageText,
                'fullUsageTooltip' => $fullUsageTooltip,
            ];
        }

        ksort($groupedVars);

        return $groupedVars;
    }

    /**
     * Return preset structural dimension dropdown options mapped to Lexicon keys.
     *
     * @return array<string, array<string, string>>
     */
    public function getStructuralOptions(): array
    {
        return [
            '--theme-radius' => [
                '0px' => lexicon('label_ThematicBindings_OptRadiusSharp', 'Sharp (0px)'),
                '0.25rem' => lexicon('label_ThematicBindings_OptRadiusSmall', 'Small (4px)'),
                '0.375rem' => lexicon('label_ThematicBindings_OptRadiusStandard', 'Standard (6px)'),
                '0.5rem' => lexicon('label_ThematicBindings_OptRadiusLarge', 'Large (8px)'),
                '1rem' => lexicon('label_ThematicBindings_OptRadiusXl', 'Extra Large (16px)'),
                '9999px' => lexicon('label_ThematicBindings_OptRadiusPill', 'Pill / Round'),
            ],
            '--theme-sidebar-width' => [
                '200px' => lexicon('label_ThematicBindings_OptSidebarNarrow', 'Narrow (200px)'),
                '250px' => lexicon('label_ThematicBindings_OptSidebarStandard', 'Standard (250px)'),
                '300px' => lexicon('label_ThematicBindings_OptSidebarWide', 'Wide (300px)'),
            ],
            '--theme-drawer-width' => [
                '14rem' => lexicon('label_ThematicBindings_OptDrawerNarrow', 'Narrow (14rem)'),
                '16rem' => lexicon('label_ThematicBindings_OptDrawerStandard', 'Standard (16rem)'),
                '20rem' => lexicon('label_ThematicBindings_OptDrawerWide', 'Wide (20rem)'),
            ],
            '--theme-container-max-width' => [
                '1000px' => lexicon('label_ThematicBindings_OptContainerCompact', 'Compact (1000px)'),
                '1200px' => lexicon('label_ThematicBindings_OptContainerStandard', 'Standard (1200px)'),
                '1400px' => lexicon('label_ThematicBindings_OptContainerWide', 'Wide (1400px)'),
                '100%' => lexicon('label_ThematicBindings_OptContainerFull', 'Full Width'),
            ],
            '--theme-button-padding' => [
                '0.25rem 0.5rem' => lexicon('label_ThematicBindings_OptBtnCompact', 'Compact'),
                '0.5rem 1rem' => lexicon('label_ThematicBindings_OptBtnStandard', 'Standard'),
                '0.75rem 1.5rem' => lexicon('label_ThematicBindings_OptBtnSpacious', 'Spacious'),
            ],
            '--theme-input-height' => [
                '2rem' => lexicon('label_ThematicBindings_OptInputCompact', 'Compact (32px)'),
                '2.25rem' => lexicon('label_ThematicBindings_OptInputStandard', 'Standard (36px)'),
                '2.75rem' => lexicon('label_ThematicBindings_OptInputTall', 'Tall (44px)'),
            ],
        ];
    }

    /**
     * Format the usage array into a clean inline CSS comment.
     *
     * @param  array<string, array<int, string>>  $fileMap
     */
    public function formatUsageComment(array $fileMap): string
    {
        if (empty($fileMap)) {
            return 'UNUSED in resources/css';
        }

        ksort($fileMap);
        $parts = [];

        foreach ($fileMap as $file => $selectors) {
            $uniqueSelectors = array_unique($selectors);
            $shown = array_slice($uniqueSelectors, 0, 3);
            $extraCount = count($uniqueSelectors) - count($shown);

            $selectorList = implode(', ', $shown);
            if ($extraCount > 0) {
                $selectorList .= " +{$extraCount} more";
            }

            $parts[] = "{$file} ({$selectorList})";
        }

        return 'Used in: '.implode(' | ', $parts);
    }

    /**
     * Compile a sanitised :root CSS block wrapped inside `@layer skin` for theme.css
     * from submitted variables.
     *
     * [FUTURE: Track 1 | ThematicBindingService] Preserve protected Custom Skin CSS marker blocks inside `@layer skin` here.
     *
     * @param  array<string, mixed>  $themeVars
     * @param  array<string, array<string, array<int, string>>>  $usageMap
     */
    public function compileRootCss(array $themeVars, array $usageMap): string
    {
        $cssContent = "@layer skin {\n    :root {\n        /* Auto-generated by Theme Engine */\n";

        foreach ($themeVars as $key => $value) {
            $safeKey = (string) preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $key);
            if ($safeKey === '' || ! str_starts_with($safeKey, '--theme-')) {
                continue;
            }

            // Skip legacy variables only when a live CSS usage map was discovered
            if (! empty($usageMap) && ! isset($usageMap[$safeKey])) {
                continue;
            }

            $safeValue = trim(strip_tags((string) $value));

            if (str_contains(strtolower($safeKey), 'image') && $safeValue !== 'none') {
                // Strip any partial or existing url(...) wrapper and quotes, then re-wrap cleanly
                $cleanUrl = preg_replace('/^url\(/i', '', $safeValue);
                $cleanUrl = trim((string) $cleanUrl, " \t\n\r\0\x0B)\"'");
                $safeValue = "url('{$cleanUrl}')";
            }

            $comment = $this->formatUsageComment($usageMap[$safeKey] ?? []);

            $cssContent .= "        {$safeKey}: {$safeValue}; /* {$comment} */\n";
        }

        $cssContent .= "    }\n}\n";

        return $cssContent;
    }

    /**
     * Extract any protected Custom Skin CSS block from an existing theme.css file.
     */
    public function extractCustomSkinCss(string $cssPath): string
    {
        if (! is_file($cssPath)) {
            return '';
        }

        $content = (string) file_get_contents($cssPath);
        $pattern = '/'.preg_quote(self::CUSTOM_CSS_BEGIN, '/').'(.*?)'.preg_quote(self::CUSTOM_CSS_END, '/').'/s';

        if (preg_match($pattern, $content, $matches)) {
            return trim($matches[1]);
        }

        return '';
    }

    /**
     * Sanitise Custom Skin CSS rules, restricting url(...) references strictly
     * to relative `/skins/{slug}/...` paths to block external tracking pixels
     * and unsafe data:/javascript: URIs.
     */
    public function sanitiseCustomSkinCss(string $rawCss, string $skinSlug): string
    {
        $clean = trim(strip_tags($rawCss));
        if ($clean === '') {
            return '';
        }

        // Strip @import directives to prevent external stylesheet loading
        $clean = (string) preg_replace('/@import\s+[^;]+;/i', '', $clean);

        $safeSlug = preg_replace('/[^a-zA-Z0-9_-]/', '', $skinSlug) ?: 'default';
        $allowedPrefix = '/skins/'.$safeSlug.'/';

        // Enforce relative /skins/{slug}/... on every url(...) call
        $clean = (string) preg_replace_callback(
            '/url\(\s*[\'"]?([^\'")]+)[\'"]?\s*\)/i',
            static function (array $matches) use ($allowedPrefix): string {
                $url = trim($matches[1]);
                if (
                    str_starts_with($url, $allowedPrefix)
                    && ! str_contains($url, '..')
                    && ! preg_match('/^(?:https?:|\/\/|data:|javascript:)/i', $url)
                ) {
                    return "url('{$url}')";
                }

                return 'none';
            },
            $clean
        );

        return trim($clean);
    }

    /**
     * Compile a sanitised :root CSS block (and optional protected Custom Skin CSS
     * marker block) wrapped inside `@layer skin` for engine-generated theme.css.
     *
     * Preserves signed negative/positive CSS offsets (e.g. -50px, +12px) on
     * header positioning tokens and restricts image url(...) tokens to safe relative paths.
     *
     * @param  array<string, mixed>  $themeVars
     * @param  array<string, array<string, array<int, string>>>  $usageMap
     */
    public function compileRootCss(
        array $themeVars,
        array $usageMap,
        string $customSkinCss = '',
        ?string $skinSlug = null
    ): string {
        $cssContent = "@layer skin {\n    :root {\n        /* Auto-generated by Theme Engine */\n";

        foreach ($themeVars as $key => $value) {
            $safeKey = (string) preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $key);
            if ($safeKey === '' || ! str_starts_with($safeKey, '--theme-')) {
                continue;
            }

            // Skip legacy variables only when a live CSS usage map was discovered
            if (! empty($usageMap) && ! isset($usageMap[$safeKey])) {
                continue;
            }

            $safeValue = trim(strip_tags((string) $value));

            if (str_contains(strtolower($safeKey), 'image') && $safeValue !== 'none') {
                $cleanUrl = preg_replace('/^url\(/i', '', $safeValue);
                $cleanUrl = trim((string) $cleanUrl, " \t\n\r\0\x0B)\"'");

                if (
                    $cleanUrl === ''
                    || str_contains($cleanUrl, '..')
                    || preg_match('/^(?:https?:|\/\/|data:|javascript:)/i', $cleanUrl)
                    || (! str_starts_with($cleanUrl, '/skins/') && ! str_starts_with($cleanUrl, '/images/'))
                ) {
                    $safeValue = 'none';
                } else {
                    $safeValue = "url('{$cleanUrl}')";
                }
            }

            $comment = $this->formatUsageComment($usageMap[$safeKey] ?? []);

            $cssContent .= "        {$safeKey}: {$safeValue}; /* {$comment} */\n";
        }

        $cssContent .= "    }\n";

        $sanitisedCustomCss = $skinSlug !== null
            ? $this->sanitiseCustomSkinCss($customSkinCss, $skinSlug)
            : trim($customSkinCss);

        if ($sanitisedCustomCss !== '') {
            $cssContent .= "\n    ".self::CUSTOM_CSS_BEGIN."\n";
            $cssContent .= $sanitisedCustomCss."\n";
            $cssContent .= '    '.self::CUSTOM_CSS_END."\n";
        }

        $cssContent .= "}\n";

        return $cssContent;
    }
}
