<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\DemoModeRestrictedException;
use App\Exceptions\UnsafeAssetException;
use App\Models\ThematicBinding;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Orchestrates Blank Core Thematic Bindings (Skins): active skin resolution,
 * engine-built theme.css compilation with protected Custom Skin CSS preservation,
 * per-skin header visibility toggles, skin activation, SVG-sanitised ZIP import,
 * and forward-slash normalised ZIP export.
 */
class ThematicBindingService
{
    public function __construct(
        private readonly ThematicBindingCssParser $cssParser,
        private readonly SvgSanitisationService $svgSanitiser
    ) {}

    /**
     * Retrieve the cached global default skin as a plain object (Laravel 13 array-cache safe),
     * always including typed per-skin header visibility booleans.
     */
    public function getDefaultSkin(): ?object
    {
        $activeSkinArray = Cache::rememberForever(ThematicBinding::CACHE_KEY, static function (): ?array {
            $skin = ThematicBinding::where('is_global_default', 1)->first();

            if (! $skin) {
                return null;
            }

            $payload = $skin->toArray();
            $payload['header_show_banner'] = (bool) ($skin->header_show_banner ?? true);
            $payload['header_show_logo'] = (bool) ($skin->header_show_logo ?? true);
            $payload['header_show_title'] = (bool) ($skin->header_show_title ?? true);

            return $payload;
        });

        return $activeSkinArray ? (object) $activeSkinArray : null;
    }

    /**
     * Build the full variable, usage, and structural-option payload for the Admin editor.
     *
     * @return array{
     *     themeVariables: array<string, string>,
     *     themeUsage: array<string, array<string, array<int, string>>>,
     *     groupedVars: array<string, array<string, array<string, mixed>>>,
     *     structuralOptions: array<string, array<string, string>>
     * }
     */
    public function buildEditorPayload(?object $defaultSkin): array
    {
        [$themeUsage, $discoveredDefaults] = $this->cssParser->scanThemeVariableUsage();

        $savedVariables = $defaultSkin
            ? $this->cssParser->parseSavedVariables($this->skinCssPath((string) $defaultSkin->directory_name))
            : [];

        $themeVariables = [];
        foreach ($discoveredDefaults as $varName => $defaultFallback) {
            $themeVariables[$varName] = $savedVariables[$varName] ?? $defaultFallback;
        }

        return [
            'themeVariables' => $themeVariables,
            'themeUsage' => $themeUsage,
            'groupedVars' => $this->cssParser->buildGroupedVariables($themeVariables, $themeUsage),
            'structuralOptions' => $this->cssParser->getStructuralOptions(),
        ];
    }

    /**
     * Save custom head injection, optional per-skin header visibility toggles,
     * and recompile the engine-built theme.css file, preserving any protected
     * Custom Skin CSS marker block inside `@layer skin`.
     *
     * @param  array<string, mixed>  $themeVars
     * @param  array<string, bool>|null  $headerToggles
     */
    public function saveActiveSkinCss(
        ThematicBinding $defaultSkin,
        array $themeVars,
        ?string $customHeadInjection,
        ?string $customSkinCss = null,
        ?array $headerToggles = null
    ): ThematicBinding {
        if ($this->isDemoMode()) {
            throw new DemoModeRestrictedException();
        }

        $updatePayload = [
            'custom_head_injection' => $customHeadInjection,
        ];

        if ($headerToggles !== null) {
            if (array_key_exists('header_show_banner', $headerToggles)) {
                $updatePayload['header_show_banner'] = (bool) $headerToggles['header_show_banner'];
            }
            if (array_key_exists('header_show_logo', $headerToggles)) {
                $updatePayload['header_show_logo'] = (bool) $headerToggles['header_show_logo'];
            }
            if (array_key_exists('header_show_title', $headerToggles)) {
                $updatePayload['header_show_title'] = (bool) $headerToggles['header_show_title'];
            }
        }

        $defaultSkin->update($updatePayload);

        $cssPath = $this->skinCssPath((string) $defaultSkin->directory_name);
        $dir = dirname($cssPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $preservedCustomCss = $customSkinCss ?? $this->cssParser->extractCustomSkinCss($cssPath);
        [$usageMap] = $this->cssParser->scanThemeVariableUsage();

        $cssContent = $this->cssParser->compileRootCss(
            $themeVars,
            $usageMap,
            $preservedCustomCss,
            (string) $defaultSkin->directory_name
        );

        file_put_contents($cssPath, $cssContent);

        // Advance updated_at so concurrent theme.css edits are detected even if DB columns are unchanged.
        $defaultSkin->touch();

        return $defaultSkin->fresh();
    }

    /**
     * Set the given skin as the site-wide global default.
     */
    public function activateSkin(ThematicBinding $thematicBinding): ThematicBinding
    {
        if ($this->isDemoMode()) {
            throw new DemoModeRestrictedException();
        }

        // Bulk query()->update() bypasses model events; updating the target model triggers ThematicBindingObserver.
        ThematicBinding::query()->update(['is_global_default' => 0]);
        $thematicBinding->update(['is_global_default' => 1]);

        return $thematicBinding->fresh();
    }

    /**
     * Extract, SVG-sanitise, wrap imported theme.css in `@layer skin`, read optional
     * skin.json metadata/header toggles, and register a Skin ZIP package.
     *
     * @throws DemoModeRestrictedException|UnsafeAssetException|RuntimeException
     */
    public function uploadSkinPackage(UploadedFile $file): ThematicBinding
    {
        if ($this->isDemoMode()) {
            throw new DemoModeRestrictedException();
        }

        $zip = new ZipArchive();
        if ($zip->open((string) $file->getRealPath()) !== true) {
            throw new RuntimeException(
                lexicon('msg_ThematicBindings_ZipExtractError', 'Failed to extract the zip archive.')
            );
        }

        $directoryName = 'skin_'.time();
        $extractPath = public_path('skins/'.$directoryName);

        $zip->extractTo($extractPath);
        $zip->close();

        try {
            $this->svgSanitiser->sanitiseDirectory($extractPath, 'skin_package');
        } catch (ValidationException $e) {
            File::deleteDirectory($extractPath);

            throw new UnsafeAssetException(
                message: $e->getMessage() ?: 'Skin package contains unsafe SVG markup.',
                reason: 'svg_sanitisation_failed',
                previous: $e,
            );
        }

        // Re-wrap imported unlayered theme.css inside @layer skin so cascade order is preserved
        $importedCssPath = $this->skinCssPath($directoryName);
        if (is_file($importedCssPath)) {
            $savedVars = $this->cssParser->parseSavedVariables($importedCssPath);
            $customCss = $this->cssParser->extractCustomSkinCss($importedCssPath);
            if (! empty($savedVars) || $customCss !== '') {
                $wrapped = $this->cssParser->compileRootCss($savedVars, [], $customCss, $directoryName);
                file_put_contents($importedCssPath, $wrapped);
            }
        }

        // Read optional skin.json manifest for title, version, and header visibility defaults
        $manifest = $this->readSkinManifest($extractPath);

        Cache::forget('fonts_manifest');

        return ThematicBinding::create([
            'binding_title' => (string) ($manifest['binding_title'] ?? ('Imported Skin ('.date('M d, Y').')')),
            'directory_name' => $directoryName,
            'package_version' => (string) ($manifest['package_version'] ?? '1.0'),
            'is_active' => 1,
            'is_global_default' => 0,
            'header_show_banner' => (bool) ($manifest['header_show_banner'] ?? true),
            'header_show_logo' => (bool) ($manifest['header_show_logo'] ?? true),
            'header_show_title' => (bool) ($manifest['header_show_title'] ?? true),
        ]);
    }

    /**
     * Package a skin directory (including a fresh skin.json manifest with header
     * visibility toggles) into a temporary ZIP archive with forward-slash paths.
     */
    public function exportSkinPackage(ThematicBinding $thematicBinding): ?string
    {
        $folderPath = public_path('skins/'.$thematicBinding->directory_name);

        if (! is_dir($folderPath)) {
            return null;
        }

        $zipFileName = $thematicBinding->directory_name.'_export.zip';
        $zipFilePath = storage_path('app/public/'.$zipFileName);

        $zip = new ZipArchive();
        if ($zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return null;
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($folderPath, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($files as $file) {
            if (! $file->isDir()) {
                $filePath = (string) $file->getRealPath();
                $relativePath = substr($filePath, strlen($folderPath) + 1);
                $normalisedPath = str_replace('\\', '/', $relativePath);
                if (strtolower($normalisedPath) === 'skin.json') {
                    continue;
                }
                $zip->addFile($filePath, $normalisedPath);
            }
        }

        $skinJson = json_encode([
            'binding_title' => $thematicBinding->binding_title,
            'directory_name' => $thematicBinding->directory_name,
            'package_version' => $thematicBinding->package_version,
            'header_show_banner' => (bool) ($thematicBinding->header_show_banner ?? true),
            'header_show_logo' => (bool) ($thematicBinding->header_show_logo ?? true),
            'header_show_title' => (bool) ($thematicBinding->header_show_title ?? true),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (is_string($skinJson)) {
            $zip->addFromString('skin.json', $skinJson);
        }

        $zip->close();

        return $zipFilePath;
    }

    /**
     * Resolve the absolute path to a skin's engine-compiled theme.css file.
     */
    public function skinCssPath(string $directoryName): string
    {
        return public_path('skins/'.$directoryName.'/css/theme.css');
    }

    /**
     * Read optional skin.json metadata from an extracted skin directory.
     *
     * @return array<string, mixed>
     */
    private function readSkinManifest(string $extractPath): array
    {
        $manifestPath = $extractPath.DIRECTORY_SEPARATOR.'skin.json';
        if (! is_file($manifestPath)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($manifestPath), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function isDemoMode(): bool
    {
        return filter_var(config('app.demo_mode', false), FILTER_VALIDATE_BOOLEAN);
    }
}