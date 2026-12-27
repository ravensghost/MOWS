<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Central Blank Core navigation service.
 *
 * Loads cached Table of Contents entries and group titles, filters them by
 * Spatie permissions, access clearance, and active emergency sessions, resolves
 * outbound display URLs via RouteAliasService, collects PackBridgeService
 * navActions items, and prepares primary/drawer collections for ViewComposerServiceProvider.
 */
class TableOfContentsService
{
    public function __construct(
        protected EmergencyAccessService $emergencyAccessService,
        protected ?RouteAliasService $routeAliasService = null,
        protected ?PackBridgeService $packBridgeService = null
    ) {}

    /**
     * Retrieve all visible Table of Contents rows as plain arrays (Laravel 13 cache-safe).
     *
     * @param  array<int, array<string, mixed>>|null  $preloaded
     * @return array<int, array<string, mixed>>
     */
    public function getCachedVisibleLinks(?array $preloaded = null): array
    {
        if (is_array($preloaded)) {
            return $preloaded;
        }

        return Cache::rememberForever(TableOfContent::CACHE_KEY, static function (): array {
            return TableOfContent::orderBy('group_sort_order')
                ->orderBy('group_title')
                ->orderBy('entry_sort_order')
                ->where('is_visible', true)
                ->get()
                ->toArray();
        });
    }

    /**
     * Retrieve cached group parameter display titles keyed by parameter_value.
     *
     * @param  array<string, string>|null  $preloaded
     * @return array<string, string>
     */
    public function getCachedGroupLabelMap(?array $preloaded = null): array
    {
        if (is_array($preloaded)) {
            return $preloaded;
        }

        return Cache::rememberForever(TableOfContentParameter::CACHE_KEY, static function (): array {
            return DB::table('table_of_content_parameters')
                ->where('parameter_mode', 'group')
                ->pluck('parameter_title', 'parameter_value')
                ->toArray();
        });
    }

    /**
     * Build the filtered primary and drawer navigation collections for the given user.
     *
     * @param  array<int, array<string, mixed>>|null  $preloadedLinks
     * @param  array<string, string>|null  $preloadedGroupLabels
     * @return array{
     *     tocGroupLabelMap: array<string, string>,
     *     primaryNav: Collection<int, object>,
     *     drawerNav: Collection<int, object>,
     *     navActions: array<int, array<string, mixed>>,
     *     emergencySessionActive: bool,
     *     emergencySessionRemainingMinutes: int
     * }
     */
    public function buildNavigationForUser(
        ?User $user,
        ?array $preloadedLinks = null,
        ?array $preloadedGroupLabels = null
    ): array {
        $linksArray = $this->getCachedVisibleLinks($preloadedLinks);
        $tocGroupLabelMap = $this->getCachedGroupLabelMap($preloadedGroupLabels);

        $allLinks = collect(array_map(static fn (array $item): object => (object) $item, $linksArray));

        $isAuthed = $user instanceof User;
        $emergencySessionActive = $isAuthed && $this->emergencyAccessService->hasActiveSession(null, $user);
        $emergencySessionRemainingMinutes = $emergencySessionActive
            ? $this->emergencyAccessService->remainingMinutes()
            : 0;

        $isAdmin = $isAuthed && ($emergencySessionActive || $user->can('access_admin'));
        $isSuperAdmin = $isAuthed && (
            $emergencySessionActive
            || $user->role === 'webmaster'
            || $user->hasRole('webmaster')
        );

        $routeAliasService = $this->routeAliasService ?? app(RouteAliasService::class);

        $visibleLinks = $allLinks
            ->filter(static function (object $link) use ($user, $isAuthed, $isAdmin, $isSuperAdmin): bool {
                // [FUTURE: Track 1 | PackBridgeService] Filter out disabled package entries via $link->pack_slug here.
                if (! empty($link->required_permission)) {
                    return $isAuthed && $user->can((string) $link->required_permission);
                }

                $clearance = strtolower(trim((string) ($link->access_clearance ?? 'public')));

                return match ($clearance) {
                    'public' => true,
                    'guest' => ! $isAuthed,
                    'auth' => $isAuthed,
                    'admin' => $isAdmin,
                    'super_admin' => $isSuperAdmin,
                    default => false,
                };
            })
            ->map(static function (object $link) use ($routeAliasService): object {
                $canonicalUrl = (string) ($link->destination_url ?? '/');
                $link->canonical_url = $canonicalUrl;
                $link->destination_url = $routeAliasService->resolveOutbound($canonicalUrl);

                return $link;
            });

        $packBridge = $this->packBridgeService ?? app(PackBridgeService::class);
        $navActions = $packBridge->resolveNavActions($user);

        return [
            'tocGroupLabelMap' => $tocGroupLabelMap,
            'primaryNav' => $visibleLinks->filter(
                static fn (object $link): bool => strtolower(trim((string) ($link->display_location ?? ''))) === 'primary'
            ),
            'drawerNav' => $visibleLinks->filter(
                static fn (object $link): bool => strtolower(trim((string) ($link->display_location ?? ''))) === 'drawer'
            ),
            'navActions' => $navActions,
            'emergencySessionActive' => $emergencySessionActive,
            'emergencySessionRemainingMinutes' => $emergencySessionRemainingMinutes,
        ];
    }
}
