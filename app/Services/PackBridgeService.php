<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;

/**
 * Central Blank Core layout-shell integration socket registry.
 *
 * Exposes six null-safe sockets for Track 2 Packages to extend the Core shell
 * without modifying Core Blade templates or controllers:
 *  1. htmlAttributes  — safe `data-*` attributes projected onto `<html>`
 *  2. headAssets      — stylesheet / script / meta tags injected into `<head>`
 *  3. navActions      — navigation / Side Dock action icons with optional dual-corner badges
 *  4. globalOverlays  — position-fixed overlay/modal Blade partials rendered at end of `<body>`
 *  5. moduleHydrators — per-module data hydration callbacks invoked by ModuleService
 *  6. footerSegments  — Blade views or structured link groups rendered in `layouts.partials.footer`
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
     *  - `badge_top_left`: uncapped numeric count (hidden when <= 0 or empty)
     *  - `badge_bottom_right`: single-character status pill such as `Y` / `N` (hidden when empty)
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
