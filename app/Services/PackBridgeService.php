<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\GdprExportProvider;
use App\Contracts\MediaGovernanceProvider;
use App\Models\InstalledPack;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Central Blank Core layout-shell integration socket registry.
 *
 * Exposes six null-safe sockets for Track 2 Packages to extend the Core shell
 * without modifying Core Blade templates or controllers:
 * 1. htmlAttributes — safe `data-*` attributes projected onto `<html>`
 * 2. headAssets — stylesheet / script / meta tags injected into `<head>`
 * 3. navActions — navigation / Side Dock action icons with optional dual-corner badges
 * 4. globalOverlays — position-fixed overlay/modal Blade partials rendered at end of `<body>`
 * 5. moduleHydrators — per-module data hydration callbacks invoked by ModuleService
 * 6. footerSegments — Blade views or structured link groups rendered in `layouts.partials.footer`
 */
class PackBridgeService
{
    /**
     * @var array<int, callable(?User): array<string, scalar|null>>
     */
    protected array $htmlAttributeResolvers = [];

    /**
     * @var array<int, callable(?User): array<int, array<string, mixed>>>
     */
    protected array $headAssetResolvers = [];

    /**
     * @var array<int, callable(?User): array<int, array<string, mixed>>>
     */
    protected array $navActionResolvers = [];

    /**
     * @var array<int, callable(?User): array<int, array{view: string, data?: array<string, mixed>, priority?: int}>>
     */
    protected array $globalOverlayResolvers = [];

    /**
     * @var array<string, array<int, callable(array<string, mixed>, object): array<string, mixed>>>
     */
    protected array $moduleHydrators = [];

    /**
     * @var array<int, callable(?User): array<int, array<string, mixed>>>
     */
    protected array $footerSegmentResolvers = [];

    /**
     * @var array<int|string, MediaGovernanceProvider>
     */
    protected array $mediaGovernanceProviders = [];

    /**
     * Generic cross-pack contract registry keyed by contract name (interface or token).
     * Allows Track 2/3/4 packages to register and resolve providers with zero Core edits.
     *
     * @var array<string, array<int|string, object>>
     */
    protected array $providers = [];

    /**
     * Package-registered web middleware classes or callables executed by RunPackMiddleware.
     *
     * @var list<string|callable>
     */
    protected array $webMiddleware = [];

    /**
     * Runtime boot failures recorded by FeaturePackServiceProvider for /admin/feature-packs.
     *
     * @var array<string, string>
     */
    protected array $bootFailures = [];

    /**
     * Register a resolver projecting `data-*` attributes onto the root `<html>` tag.
     *
     * @param  callable(?User): array<string, scalar|null>  $resolver
     */
    public function registerHtmlAttributes(callable $resolver): void
    {
        $this->htmlAttributeResolvers[] = $resolver;
    }

    /**
     * Resolve all safe `data-*` attributes for the root `<html>` element.
     *
     * @return array<string, string>
     */
    public function resolveHtmlAttributes(?User $user = null): array
    {
        $attributes = [];

        foreach ($this->htmlAttributeResolvers as $resolver) {
            $result = $resolver($user);
            if (! is_array($result)) {
                continue;
            }

            foreach ($result as $key => $value) {
                $attrName = strtolower(trim((string) $key));
                if (! preg_match('/^data-[a-z0-9-]+$/', $attrName)) {
                    continue;
                }

                if ($value === null || $value === false) {
                    continue;
                }

                $attributes[$attrName] = $value === true ? '1' : trim((string) $value);
            }
        }

        return $attributes;
    }

    /**
     * Register a `<head>` asset resolver (stylesheet, script, or meta descriptors).
     *
     * @param  callable(?User): array<int, array<string, mixed>>  $resolver
     */
    public function registerHeadAssets(callable $resolver): void
    {
        $this->headAssetResolvers[] = $resolver;
    }

    /**
     * Resolve deduplicated `<head>` asset descriptors ordered by priority.
     *
     * @return array<int, array{type: string, href: ?string, src: ?string, priority: int, pack: ?string}>
     */
    public function resolveHeadAssets(?User $user = null): array
    {
        $assets = [];
        $seen = [];

        foreach ($this->headAssetResolvers as $resolver) {
            $items = $resolver($user);
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $type = strtolower(trim((string) ($item['type'] ?? 'stylesheet')));
                if (! in_array($type, ['stylesheet', 'script'], true)) {
                    continue;
                }

                $href = isset($item['href']) ? trim((string) $item['href']) : null;
                $src = isset($item['src']) ? trim((string) $item['src']) : null;
                $dedupeKey = $type.':'.($href ?? $src ?? '');

                if (($href === null || $href === '') && ($src === null || $src === '')) {
                    continue;
                }

                if (isset($seen[$dedupeKey])) {
                    continue;
                }

                $seen[$dedupeKey] = true;
                $assets[] = [
                    'type' => $type,
                    'href' => $href !== '' ? $href : null,
                    'src' => $src !== '' ? $src : null,
                    'priority' => (int) ($item['priority'] ?? 100),
                    'pack' => isset($item['pack']) ? (string) $item['pack'] : null,
                ];
            }
        }

        usort($assets, static fn (array $a, array $b): int => $a['priority'] <=> $b['priority']);

        return $assets;
    }

    /**
     * Register navigation / Side Dock action items with optional generic dual-corner badges.
     *
     * @param  callable(?User): array<int, array<string, mixed>>  $resolver
     */
    public function registerNavActions(callable $resolver): void
    {
        $this->navActionResolvers[] = $resolver;
    }

    /**
     * Resolve and normalise `navActions` items filtered by clearance and Spatie permissions.
     *
     * Badge contract:
     * - `badge_top_left`: uncapped numeric count (hidden when <= 0 or empty)
     * - `badge_bottom_right`: single-character status pill such as `Y` / `N` (hidden when empty)
     *
     * @return array<int, array{
     *     id: string,
     *     label: string,
     *     icon: string,
     *     href: ?string,
     *     click: ?string,
     *     tooltip: string,
     *     badge_top_left: ?string,
     *     badge_top_left_variant: string,
     *     badge_bottom_right: ?string,
     *     badge_bottom_right_variant: string,
     *     priority: int
     * }>
     */
    public function resolveNavActions(?User $user = null): array
    {
        $actions = [];

        foreach ($this->navActionResolvers as $resolver) {
            $items = $resolver($user);
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item) || ! $this->passesClearance($item, $user)) {
                    continue;
                }

                $rawTopLeft = $item['badge_top_left'] ?? $item['top_left'] ?? null;
                $badgeTopLeft = null;
                if ($rawTopLeft !== null && $rawTopLeft !== '') {
                    if (is_numeric($rawTopLeft)) {
                        $numericCount = (int) $rawTopLeft;
                        if ($numericCount > 0) {
                            $badgeTopLeft = (string) $numericCount;
                        }
                    } else {
                        $trimmed = trim((string) $rawTopLeft);
                        if ($trimmed !== '' && $trimmed !== '0') {
                            $badgeTopLeft = $trimmed;
                        }
                    }
                }

                $rawBottomRight = trim((string) ($item['badge_bottom_right'] ?? $item['bottom_right'] ?? ''));
                $badgeBottomRight = $rawBottomRight !== '' ? mb_strtoupper(mb_substr($rawBottomRight, 0, 1)) : null;

                $label = trim((string) ($item['label'] ?? ''));
                $tooltip = trim((string) ($item['tooltip'] ?? $label));

                $actions[] = [
                    'id' => trim((string) ($item['id'] ?? 'nav_action_'.count($actions))),
                    'label' => $label,
                    'icon' => trim((string) ($item['icon'] ?? 'bi-app')) ?: 'bi-app',
                    'href' => isset($item['href']) && trim((string) $item['href']) !== '' ? trim((string) $item['href']) : null,
                    'click' => isset($item['click']) && trim((string) $item['click']) !== '' ? trim((string) $item['click']) : null,
                    'tooltip' => $tooltip,
                    'badge_top_left' => $badgeTopLeft,
                    'badge_top_left_variant' => $this->normaliseBadgeVariant((string) ($item['badge_top_left_variant'] ?? 'primary')),
                    'badge_bottom_right' => $badgeBottomRight,
                    'badge_bottom_right_variant' => $this->normaliseBadgeVariant((string) ($item['badge_bottom_right_variant'] ?? 'info')),
                    'priority' => (int) ($item['priority'] ?? 100),
                ];
            }
        }

        usort($actions, static fn (array $a, array $b): int => $a['priority'] <=> $b['priority']);

        return $actions;
    }

    /**
     * Register a position-fixed global overlay Blade partial mounted inside `layouts/app.blade.php`.
     *
     * @param  callable(?User): array<int, array{view: string, data?: array<string, mixed>, priority?: int}>  $resolver
     */
    public function registerGlobalOverlays(callable $resolver): void
    {
        $this->globalOverlayResolvers[] = $resolver;
    }

    /**
     * Resolve global overlay Blade views that currently exist on disk, ordered by priority.
     *
     * @return array<int, array{view: string, data: array<string, mixed>, priority: int}>
     */
    public function resolveGlobalOverlays(?User $user = null): array
    {
        $overlays = [];

        foreach ($this->globalOverlayResolvers as $resolver) {
            $items = $resolver($user);
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item) || ! $this->passesClearance($item, $user)) {
                    continue;
                }

                $viewName = trim((string) ($item['view'] ?? ''));
                if ($viewName === '' || ! view()->exists($viewName)) {
                    continue;
                }

                $overlays[] = [
                    'view' => $viewName,
                    'data' => is_array($item['data'] ?? null) ? $item['data'] : [],
                    'priority' => (int) ($item['priority'] ?? 100),
                ];
            }
        }

        usort($overlays, static fn (array $a, array $b): int => $a['priority'] <=> $b['priority']);

        return $overlays;
    }

    /**
     * Register a module hydrator callback for a canonical module token (e.g. `bulletins`, `folio`).
     *
     * @param  callable(array<string, mixed>, object): array<string, mixed>  $hydrator
     */
    public function registerModuleHydrator(string $moduleToken, callable $hydrator): void
    {
        $normalised = strtolower(trim($moduleToken));
        if ($normalised === '') {
            return;
        }

        $this->moduleHydrators[$normalised][] = $hydrator;
    }

    /**
     * Execute all registered hydrators for the given module token and merge their data payloads.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function hydrateModule(string $moduleToken, array $settings, object $module): array
    {
        $normalised = strtolower(trim($moduleToken));
        $hydrated = [];

        foreach ($this->moduleHydrators[$normalised] ?? [] as $hydrator) {
            $data = $hydrator($settings, $module);
            if (is_array($data)) {
                $hydrated = array_merge($hydrated, $data);
            }
        }

        return $hydrated;
    }

    /**
     * Register a footer segment resolver for `layouts/partials/footer.blade.php`.
     *
     * @param  callable(?User): array<int, array<string, mixed>>  $resolver
     */
    public function registerFooterSegments(callable $resolver): void
    {
        $this->footerSegmentResolvers[] = $resolver;
    }

    /**
     * Resolve footer segments (Blade partial views or structured links) ordered by priority.
     *
     * @return array<int, array{view: ?string, data: array<string, mixed>, label: ?string, href: ?string, tooltip: ?string, external: bool, priority: int}>
     */
    public function resolveFooterSegments(?User $user = null): array
    {
        $segments = [];

        foreach ($this->footerSegmentResolvers as $resolver) {
            $items = $resolver($user);
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item) || ! $this->passesClearance($item, $user)) {
                    continue;
                }

                $viewName = isset($item['view']) ? trim((string) $item['view']) : null;
                if ($viewName !== null && $viewName !== '' && ! view()->exists($viewName)) {
                    continue;
                }

                $segments[] = [
                    'view' => ($viewName !== null && $viewName !== '') ? $viewName : null,
                    'data' => is_array($item['data'] ?? null) ? $item['data'] : [],
                    'label' => isset($item['label']) ? trim((string) $item['label']) : null,
                    'href' => isset($item['href']) ? trim((string) $item['href']) : null,
                    'tooltip' => isset($item['tooltip']) ? trim((string) $item['tooltip']) : null,
                    'external' => (bool) ($item['external'] ?? false),
                    'priority' => (int) ($item['priority'] ?? 100),
                ];
            }
        }

        usort($segments, static fn (array $a, array $b): int => $a['priority'] <=> $b['priority']);

        return $segments;
    }

    /**
     * Resolve package-injected preference accordions for the Core `user_configurations`
     * Grid module via `UserSettingsSectionProvider`, ordered by priority.
     *
     * @return array<int, array{
     *     id: string,
     *     title: string,
     *     icon: string,
     *     view: string,
     *     data: array<string, mixed>,
     *     open: bool,
     *     priority: int,
     *     pack: ?string
     * }>
     */
    public function resolveUserSettingsSections(?User $user = null): array
    {
        if (! $user instanceof User) {
            return [];
        }

        $sections = [];

        foreach ($this->getProviders('UserSettingsSectionProvider') as $provider) {
            if (! method_exists($provider, 'getUserSettingsSections')) {
                continue;
            }

            $items = $provider->getUserSettingsSections($user);
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item) || ! $this->passesClearance($item, $user)) {
                    continue;
                }

                $viewName = trim((string) ($item['view'] ?? ''));
                if ($viewName === '' || ! view()->exists($viewName)) {
                    continue;
                }

                $title = trim((string) ($item['title'] ?? ''));
                if ($title === '') {
                    continue;
                }

                $sections[] = [
                    'id' => trim((string) ($item['id'] ?? 'pack_settings_'.count($sections))),
                    'title' => $title,
                    'icon' => trim((string) ($item['icon'] ?? 'bi-sliders')) ?: 'bi-sliders',
                    'view' => $viewName,
                    'data' => is_array($item['data'] ?? null) ? $item['data'] : [],
                    'open' => (bool) ($item['open'] ?? false),
                    'priority' => (int) ($item['priority'] ?? 100),
                    'pack' => isset($item['pack']) ? (string) $item['pack'] : null,
                ];
            }
        }

        usort($sections, static fn (array $a, array $b): int => $a['priority'] <=> $b['priority']);

        return $sections;
    }

    /**
     * Collect user-owned structured data and optional readable archive files
     * contributed by active Track 2 / Track 4 packages via `GdprExportProvider`.
     *
     * Each provider's payload is namespaced by its sanitised `section_key`,
     * wrapped in exception isolation so a degraded package never breaks statutory
     * GDPR exports, and strictly path-validated against Zip Slip traversal.
     *
     * @return array<string, array{
     *     data: array<string, mixed>,
     *     files: array<string, string>
     * }>
     */
    public function resolveGdprExportData(User $user): array
    {
        $resolved = [];
        $seenObjectIds = [];

        $candidates = array_merge(
            $this->getProviders('GdprExportProvider'),
            $this->getProviders(GdprExportProvider::class)
        );

        foreach ($candidates as $index => $provider) {
            $objectId = spl_object_id($provider);
            if (isset($seenObjectIds[$objectId])) {
                continue;
            }
            $seenObjectIds[$objectId] = true;

            if (! $provider instanceof GdprExportProvider && ! method_exists($provider, 'exportForUser')) {
                continue;
            }

            $rawSectionKey = method_exists($provider, 'exportSectionKey')
                ? (string) $provider->exportSectionKey()
                : 'package_'.$index;

            $sectionKey = trim(
                (string) preg_replace('/[^a-z0-9_-]+/', '_', strtolower(trim($rawSectionKey))),
                '_-'
            );

            if ($sectionKey === '') {
                $sectionKey = 'package_'.$index;
            }

            try {
                $payload = $provider->exportForUser($user);
            } catch (Throwable $e) {
                Log::warning('GdprExportProvider failed during GDPR self-service export.', [
                    'section' => $sectionKey,
                    'provider' => $provider::class,
                    'error' => $e->getMessage(),
                ]);

                continue;
            }

            if (! is_array($payload)) {
                continue;
            }

            $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
            $files = [];

            if (is_array($payload['files'] ?? null)) {
                foreach ($payload['files'] as $rawPath => $content) {
                    if (! is_string($content)) {
                        continue;
                    }

                    $safeRelativePath = $this->sanitiseGdprRelativePath((string) $rawPath);
                    if ($safeRelativePath === null) {
                        continue;
                    }

                    $files[$safeRelativePath] = $content;
                }
            }

            if ($data === [] && $files === []) {
                continue;
            }

            if (! isset($resolved[$sectionKey])) {
                $resolved[$sectionKey] = [
                    'data' => $data,
                    'files' => $files,
                ];
            } else {
                $resolved[$sectionKey]['data'] = array_merge($resolved[$sectionKey]['data'], $data);
                $resolved[$sectionKey]['files'] = array_merge($resolved[$sectionKey]['files'], $files);
            }
        }

        ksort($resolved);

        return $resolved;
    }

    /**
     * Normalise and validate a provider-supplied relative file path for GDPR ZIP exports,
     * rejecting null bytes, absolute paths, Windows drive prefixes, and traversal segments.
     */
    protected function sanitiseGdprRelativePath(string $rawPath): ?string
    {
        if ($rawPath === '' || str_contains($rawPath, "\0")) {
            return null;
        }

        $normalised = str_replace('\\', '/', trim($rawPath));

        if (
            str_starts_with($normalised, '/')
            || str_ends_with($normalised, '/')
            || preg_match('/^[a-zA-Z]:/', $normalised) === 1
        ) {
            return null;
        }

        $segments = explode('/', $normalised);
        $cleanSegments = [];

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
            $cleanSegments[] = $segment;
        }

        return $cleanSegments !== [] ? implode('/', $cleanSegments) : null;
    }

    /**
     * Register a Track 2 MediaGovernanceProvider for private-path clearance,
     * orphan-pruner protection, WebP path rewrites, and optional focal-point cropping.
     */
    public function registerMediaGovernanceProvider(
        MediaGovernanceProvider $provider,
        ?string $packSlug = null
    ): void {
        $key = $packSlug !== null ? strtolower(trim($packSlug)) : '';

        if ($key !== '') {
            $this->mediaGovernanceProviders[$key] = $provider;

            return;
        }

        $this->mediaGovernanceProviders[] = $provider;
    }

    /**
     * Return all registered MediaGovernanceProvider instances.
     *
     * @return list<MediaGovernanceProvider>
     */
    public function mediaGovernanceProviders(): array
    {
        return array_values($this->mediaGovernanceProviders);
    }

    /**
     * Evaluate private Dual-Zone media access across all registered providers.
     *
     * An explicit false from any provider denies access immediately. Otherwise,
     * returns true if at least one provider grants access, or null if all abstain.
     */
    public function canAccessPrivateMedia(?User $user, string $relativePath): ?bool
    {
        $normalised = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        $granted = false;

        foreach ($this->mediaGovernanceProviders as $provider) {
            $decision = $provider->canAccessPrivatePath($user, $normalised);

            if ($decision === false) {
                return false;
            }

            if ($decision === true) {
                $granted = true;
            }
        }

        return $granted ? true : null;
    }

    /**
     * Collect and deduplicate all relative media paths protected by active packages
     * so Core's Orphaned Media Pruner skips them safely.
     *
     * @return list<string>
     */
    public function protectedMediaPaths(): array
    {
        $paths = [];

        foreach ($this->mediaGovernanceProviders as $provider) {
            foreach ($provider->protectedMediaPaths() as $path) {
                $normalised = ltrim(str_replace('\\', '/', trim((string) $path)), '/');
                if ($normalised !== '') {
                    $paths[$normalised] = true;
                }
            }
        }

        return array_keys($paths);
    }

    /**
     * Notify all registered providers to rewrite references after a legacy image
     * is converted to .webp, returning the total number of updated records.
     */
    public function rewriteMediaPathReferences(string $oldPath, string $newPath): int
    {
        $normalisedOld = ltrim(str_replace('\\', '/', trim($oldPath)), '/');
        $normalisedNew = ltrim(str_replace('\\', '/', trim($newPath)), '/');

        if ($normalisedOld === '' || $normalisedNew === '' || $normalisedOld === $normalisedNew) {
            return 0;
        }

        $updated = 0;

        foreach ($this->mediaGovernanceProviders as $provider) {
            $updated += max(0, $provider->rewriteMediaPathReferences($normalisedOld, $normalisedNew));
        }

        return $updated;
    }

    /**
     * Resolve the first valid focal-point / smart-crop bounding box from active providers,
     * or null when no provider supplies focal-point coordinates.
     *
     * @param  array<string, mixed>  $context
     * @return array{x: int, y: int, width?: int, height?: int}|null
     */
    public function resolveMediaFocalPoint(string $absolutePath, array $context = []): ?array
    {
        foreach ($this->mediaGovernanceProviders as $provider) {
            $focal = $provider->resolveFocalPoint($absolutePath, $context);

            if (! is_array($focal) || ! isset($focal['x'], $focal['y'])) {
                continue;
            }

            $normalised = [
                'x' => (int) $focal['x'],
                'y' => (int) $focal['y'],
            ];

            if (isset($focal['width'])) {
                $normalised['width'] = max(1, (int) $focal['width']);
            }

            if (isset($focal['height'])) {
                $normalised['height'] = max(1, (int) $focal['height']);
            }

            return $normalised;
        }

        return null;
    }

    /**
     * Register a provider object under any canonical contract name or interface
     * (e.g. 'LaunchChecklistProvider', 'MaintenanceTaskProvider', 'ModuleDataSourceProvider',
     * 'UserSettingsSectionProvider', 'RuntimeOverrideProvider', or any Track 2 cross-pack interface).
     */
    public function registerProvider(string $contract, object $provider, ?string $packSlug = null): void
    {
        $normalised = trim($contract);
        if ($normalised === '') {
            return;
        }

        $key = $packSlug !== null ? strtolower(trim($packSlug)) : '';

        if ($key !== '') {
            $this->providers[$normalised][$key] = $provider;

            return;
        }

        $this->providers[$normalised][] = $provider;
    }

    /**
     * Return all provider objects registered for a given contract name.
     *
     * @return list<object>
     */
    public function getProviders(string $contract): array
    {
        $normalised = trim($contract);

        return array_values($this->providers[$normalised] ?? []);
    }

    /**
     * Register a web-group middleware class name or closure executed by RunPackMiddleware.
     */
    public function registerWebMiddleware(string|callable $middleware): void
    {
        if (is_string($middleware) && in_array($middleware, $this->webMiddleware, true)) {
            return;
        }

        $this->webMiddleware[] = $middleware;
    }

    /**
     * Return all package-registered web middleware entries.
     *
     * @return list<string|callable>
     */
    public function webMiddleware(): array
    {
        return $this->webMiddleware;
    }

    /**
     * Record a non-fatal pack boot error caught by FeaturePackServiceProvider.
     */
    public function recordBootFailure(string $packSlug, string $message): void
    {
        $this->bootFailures[strtolower(trim($packSlug))] = $message;
    }

    /**
     * Return all degraded pack boot failures captured during this request.
     *
     * @return array<string, string>
     */
    public function bootFailures(): array
    {
        return $this->bootFailures;
    }

    /**
     * Return all installed packs cached as plain PHP arrays (Laravel 13 & Redis cache-safe).
     *
     * @return list<array<string, mixed>>
     */
    public function cachedInstalledPacks(): array
    {
        try {
            $cached = Cache::rememberForever(InstalledPack::CACHE_KEY, static function (): array {
                if (! Schema::hasTable('installed_packs')) {
                    return [];
                }

                return InstalledPack::query()
                    ->orderBy('pack_slug')
                    ->get()
                    ->toArray();
            });

            return is_array($cached) ? array_values($cached) : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Determine whether a Feature Pack (and optional declared sub-pillar) is enabled.
     * Honours MOWS_SAFE_MODE, optional RuntimeOverrideProvider (Track 3 demo_sandbox),
     * the cached installed_packs registry, and pack.json sub_pillars config toggles.
     */
    public function isFeatureEnabled(string $packSlug, ?string $subPillar = null): bool
    {
        $slug = strtolower(trim($packSlug));
        if ($slug === '' || filter_var(config('app.safe_mode', false), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        // Optional session-scoped override seam (e.g. Track 3 DemoModeService Demo Slices)
        foreach ($this->getProviders('RuntimeOverrideProvider') as $overrideProvider) {
            if (method_exists($overrideProvider, 'overrideFeatureEnabled')) {
                $override = $overrideProvider->overrideFeatureEnabled($slug, $subPillar);
                if (is_bool($override)) {
                    return $override;
                }
            }
        }

        $matchedPack = null;
        foreach ($this->cachedInstalledPacks() as $pack) {
            if (strtolower((string) ($pack['pack_slug'] ?? '')) === $slug) {
                $matchedPack = $pack;
                break;
            }
        }

        if ($matchedPack === null || empty($matchedPack['is_enabled'])) {
            return false;
        }

        if ($subPillar === null || trim($subPillar) === '') {
            return true;
        }

        $manifest = is_string($matchedPack['manifest_json'] ?? null)
            ? (json_decode($matchedPack['manifest_json'], true) ?: [])
            : [];
        $subPillars = is_array($manifest['sub_pillars'] ?? null) ? $manifest['sub_pillars'] : [];
        $normalisedSub = strtolower(trim($subPillar));
        $configKey = (string) ($subPillars[$normalisedSub] ?? '');

        if ($configKey === '') {
            return false;
        }

        return app(ConfigurationService::class)->isEnabled($configKey, true);
    }

    /**
     * Collect all protected_user_attributes declared across active installed packs.
     *
     * @return list<string>
     */
    public function protectedUserAttributes(): array
    {
        $keys = [];

        foreach ($this->cachedInstalledPacks() as $pack) {
            if (empty($pack['is_enabled'])) {
                continue;
            }

            $manifest = is_string($pack['manifest_json'] ?? null)
                ? (json_decode($pack['manifest_json'], true) ?: [])
                : [];

            foreach ($manifest['protected_user_attributes'] ?? [] as $attrKey) {
                $clean = strtolower(trim((string) $attrKey));
                if ($clean !== '') {
                    $keys[$clean] = true;
                }
            }
        }

        return array_keys($keys);
    }

    /**
     * Collect all ephemeral_tables declared across active installed packs
     * so DatabaseBackupService exports them as structure-only.
     *
     * @return list<string>
     */
    public function ephemeralTables(): array
    {
        $tables = [];

        foreach ($this->cachedInstalledPacks() as $pack) {
            $manifest = is_string($pack['manifest_json'] ?? null)
                ? (json_decode($pack['manifest_json'], true) ?: [])
                : [];

            foreach ($manifest['ephemeral_tables'] ?? [] as $tableName) {
                $clean = strtolower(trim((string) $tableName));
                if ($clean !== '' && preg_match('/^[a-z0-9_]+$/', $clean) === 1) {
                    $tables[$clean] = true;
                }
            }
        }

        return array_keys($tables);
    }

    /**
     * Clear all registered hooks (primarily for isolated automated test teardown).
     */
    public function flush(): void
    {
        $this->htmlAttributeResolvers = [];
        $this->headAssetResolvers = [];
        $this->navActionResolvers = [];
        $this->globalOverlayResolvers = [];
        $this->moduleHydrators = [];
        $this->footerSegmentResolvers = [];
        $this->mediaGovernanceProviders = [];
        $this->providers = [];
        $this->webMiddleware = [];
        $this->bootFailures = [];
    }

    /**
     * Evaluate optional two-part clearance (`access_clearance` + `required_permission`) on a socket item.
     *
     * @param  array<string, mixed>  $item
     */
    protected function passesClearance(array $item, ?User $user): bool
    {
        $audience = strtolower(trim((string) ($item['access_clearance'] ?? 'public')));
        $permission = trim((string) ($item['required_permission'] ?? ''));

        if ($audience === 'guest') {
            return $user === null;
        }

        if ($audience === 'auth' || $permission !== '') {
            if (! $user instanceof User) {
                return false;
            }

            return $permission === '' || $user->can($permission);
        }

        return true;
    }

    /**
     * Normalise dual-corner badge variant tokens to canonical MOWS visual utility classes.
     */
    protected function normaliseBadgeVariant(string $variant): string
    {
        return match (strtolower(trim($variant))) {
            'success' => 'bg-success text-h',
            'warning' => 'bg-warning text-h',
            'danger' => 'bg-danger text-danger-light',
            'info' => 'bg-secondary text-accent',
            default => 'bg-primary text-h',
        };
    }
}
