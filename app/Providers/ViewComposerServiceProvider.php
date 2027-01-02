<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Configuration;
use App\Models\ContentTier;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Models\ThematicBinding;
use App\Models\User;
use App\Services\PackBridgeService;
use App\Services\TableOfContentsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Registers global shell, navigation, and Core modal View Composers
 * using batched Cache::many() reads and request-lifecycle memoisation.
 */
class ViewComposerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerShellComposer();
        $this->registerAuthenticatedModalComposer();
    }

    /**
     * Inject global settings, centralised shell variables (`$siteTitle`, `$currentSkin`,
     * `$globalSkinName`, `$userSkinName`), PackBridgeService layout-shell sockets,
     * and filtered Table of Contents navigation into the root shell and standalone Grid slots
     * (1 batched cache read per request).
     */
    protected function registerShellComposer(): void
    {
        View::composer([
            'layouts.app',
            'layouts.partials.header',
            'layouts.partials.footer',
            'layouts.partials.table_of_contents',
            'layouts.partials.navigation',
            'errors.minimal',
        ], function ($view): void {
            $request = app()->bound('request') ? request() : null;
            $memoKey = '_shell_globals';

            if ($request && $request->attributes->has($memoKey)) {
                $view->with($request->attributes->get($memoKey));

                return;
            }

            try {
                // Single batched cache read for all shell globals (1 SQL query instead of 5 under CACHE_STORE=database)
                $batched = Cache::many([
                    Configuration::CACHE_KEY,
                    'skin_settings',
                    ThematicBinding::CACHE_KEY,
                    TableOfContent::CACHE_KEY,
                    TableOfContentParameter::CACHE_KEY,
                ]);

                $globalSettings = is_array($batched[Configuration::CACHE_KEY] ?? null)
                    ? $batched[Configuration::CACHE_KEY]
                    : Cache::rememberForever(Configuration::CACHE_KEY, static function (): array {
                        return Configuration::query()
                            ->where(static function ($query): void {
                                $query->whereNot('configuration_token', 'like', 'theme_%')
                                    ->orWhere('configuration_token', 'theme_governance');
                            })
                            ->pluck('configuration_payload', 'configuration_token')
                            ->toArray();
                    });

                $skinSettings = is_array($batched['skin_settings'] ?? null)
                    ? $batched['skin_settings']
                    : Cache::rememberForever('skin_settings', static function (): array {
                        return Configuration::where('configuration_token', 'like', 'theme_%')
                            ->pluck('configuration_payload', 'configuration_token')
                            ->toArray();
                    });

                $activeSkinArray = array_key_exists(ThematicBinding::CACHE_KEY, $batched) && $batched[ThematicBinding::CACHE_KEY] !== null
                    ? $batched[ThematicBinding::CACHE_KEY]
                    : Cache::rememberForever(ThematicBinding::CACHE_KEY, static function (): array {
                        $skin = DB::table('thematic_bindings')->where('is_global_default', 1)->first();

                        return $skin ? (array) $skin : [];
                    });

                $activeSkin = ! empty($activeSkinArray) ? (object) $activeSkinArray : null;

                $user = auth()->user();
                $resolvedUser = $user instanceof User ? $user : null;

                $siteTitle = trim((string) ($globalSettings['site_title'] ?? '')) ?: (string) config('app.name', 'MOWS Engine');
                $activeSkinDir = ($activeSkin !== null && isset($activeSkin->directory_name))
                    ? (string) $activeSkin->directory_name
                    : (string) ($skinSettings['active_skin'] ?? 'default');
                $globalSkinName = basename(trim($activeSkinDir)) ?: 'default';
                $themeGovernance = strtolower(trim((string) ($globalSettings['theme_governance'] ?? 'user_choice')));

                $userSkinName = null;
                if ($resolvedUser && $themeGovernance === 'user_choice') {
                    $candidateSkin = basename(trim((string) ($resolvedUser->getAttr('selected_skin') ?? '')));
                    if ($candidateSkin !== '' && is_dir(public_path('skins/'.$candidateSkin))) {
                        $userSkinName = $candidateSkin;
                    }
                }

                $currentSkin = $userSkinName ?: $globalSkinName;

                $navPayload = app(TableOfContentsService::class)->buildNavigationForUser(
                    $resolvedUser,
                    is_array($batched[TableOfContent::CACHE_KEY] ?? null) ? $batched[TableOfContent::CACHE_KEY] : null,
                    is_array($batched[TableOfContentParameter::CACHE_KEY] ?? null) ? $batched[TableOfContentParameter::CACHE_KEY] : null
                );

                $packBridge = app(PackBridgeService::class);

                $payload = array_merge([
                    'globalSettings' => $globalSettings,
                    'skinSettings' => $skinSettings,
                    'activeSkin' => $activeSkin,
                    'siteTitle' => $siteTitle,
                    'globalSkinName' => $globalSkinName,
                    'userSkinName' => $userSkinName,
                    'currentSkin' => $currentSkin,
                    'htmlAttributes' => $packBridge->resolveHtmlAttributes($resolvedUser),
                    'headAssets' => $packBridge->resolveHeadAssets($resolvedUser),
                    'globalOverlays' => $packBridge->resolveGlobalOverlays($resolvedUser),
                    'footerSegments' => $packBridge->resolveFooterSegments($resolvedUser),
                ], $navPayload);
            } catch (Throwable $e) {
                logger()->error('ViewComposerServiceProvider Shell Error: '.$e->getMessage());
                $payload = [
                    'globalSettings' => [],
                    'skinSettings' => [],
                    'activeSkin' => null,
                    'siteTitle' => (string) config('app.name', 'MOWS Engine'),
                    'globalSkinName' => 'default',
                    'userSkinName' => null,
                    'currentSkin' => 'default',
                    'htmlAttributes' => [],
                    'headAssets' => [],
                    'globalOverlays' => [],
                    'footerSegments' => [],
                    'tocGroupLabelMap' => [],
                    'primaryNav' => collect(),
                    'drawerNav' => collect(),
                    'navActions' => [],
                    'emergencySessionActive' => false,
                    'emergencySessionRemainingMinutes' => 0,
                ];
            }

            if ($request) {
                $request->attributes->set($memoKey, $payload);
            }

            $view->with($payload);
        });
    }

    /**
     * Inject shared Core modal dropdown datasets for authenticated members (0 queries for guests).
     */
    protected function registerAuthenticatedModalComposer(): void
    {
        View::composer('layouts.app', function ($view): void {
            $defaults = [
                'myCharacters' => collect(),
                'users' => collect(),
                'characters' => collect(),
                'threads' => collect(),
                'activeBooks' => collect(),
                'allCharacters' => collect(),
                'languageRatings' => collect(),
                'sexRatings' => collect(),
                'violenceRatings' => collect(),
            ];

            $user = auth()->user();
            if (! $user instanceof User) {
                $view->with($defaults);

                return;
            }

            try {
                $modalCache = Cache::many([
                    'modal_users_list_array',
                    'content_tiers_all_array',
                ]);

                $usersArray = is_array($modalCache['modal_users_list_array'] ?? null)
                    ? $modalCache['modal_users_list_array']
                    : Cache::remember('modal_users_list_array', 300, static function (): array {
                        return User::without(['roles'])
                            ->select('id', 'name')
                            ->orderBy('name')
                            ->get()
                            ->toArray();
                    });

                $defaults['users'] = collect(array_map(static fn (array $row): object => (object) $row, $usersArray));

                $tiersArray = is_array($modalCache['content_tiers_all_array'] ?? null)
                    ? $modalCache['content_tiers_all_array']
                    : Cache::rememberForever('content_tiers_all_array', static function (): array {
                        return ContentTier::orderBy('tier_sort_order')
                            ->get()
                            ->toArray();
                    });

                $groupedTiers = collect(array_map(static fn (array $row): object => (object) $row, $tiersArray))
                    ->groupBy('tier_category');

                $defaults['languageRatings'] = $groupedTiers->get('Language', collect());
                $defaults['sexRatings'] = $groupedTiers->get('Sex', collect());
                $defaults['violenceRatings'] = $groupedTiers->get('Violence', collect());

                // [FUTURE: Track 2 | rpg_simming, story_library, correspondence_studio]
                // Hydrate characters, activeBooks, threads, and module fallback composers
                // via PackBridgeService once those packs are mounted.
            } catch (Throwable $modalErr) {
                logger()->warning('ViewComposerServiceProvider Modal Globals Warning: '.$modalErr->getMessage());
            }

            $view->with($defaults);
        });
    }
}
