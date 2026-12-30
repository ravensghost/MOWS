<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Bulletin;
use App\Models\Configuration;
use App\Models\ContentTier;
use App\Models\CorrespondenceThread;
use App\Models\Folio;
use App\Models\Persona;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Models\ThematicBinding;
use App\Models\User;
use App\Models\Volume;
use App\Services\PackBridgeService;
use App\Services\TableOfContentsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Registers global shell, navigation, modal, and fallback module View Composers
 * using batched Cache::many() reads and request-lifecycle memoisation.
 */
class ViewComposerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerShellComposer();
        $this->registerAuthenticatedModalComposer();
        $this->registerLegacyModuleFallbackComposers();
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
                $globalSkinName = basename(trim((string) ($activeSkin?->directory_name ?? ($skinSettings['active_skin'] ?? 'default')))) ?: 'default';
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
     * Inject shared modal dropdown datasets for authenticated members (0 queries for guests).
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
                    'modal_personae_list_array',
                    'modal_users_list_array',
                    'modal_active_volumes_array',
                    'content_tiers_all_array',
                ]);

                $personaArray = is_array($modalCache['modal_personae_list_array'] ?? null)
                    ? $modalCache['modal_personae_list_array']
                    : Cache::remember('modal_personae_list_array', 300, static function (): array {
                        return Persona::query()
                            ->select('id', 'user_id', 'persona_name', 'persona_status', 'assignment_id', 'insignia_id', 'primary_portrait_url')
                            ->orderBy('persona_name')
                            ->get()
                            ->toArray();
                    });

                $personaRows = collect(array_map(static fn (array $row): object => (object) $row, $personaArray));

                $defaults['characters'] = $personaRows;
                $defaults['myCharacters'] = $personaRows
                    ->filter(static fn (object $p): bool => (int) ($p->user_id ?? 0) === (int) $user->id)
                    ->values();
                $defaults['allCharacters'] = $personaRows
                    ->filter(static fn (object $p): bool => in_array($p->persona_status ?? '', ['active', 'npc', 'secondary'], true))
                    ->values();

                $usersArray = is_array($modalCache['modal_users_list_array'] ?? null)
                    ? $modalCache['modal_users_list_array']
                    : Cache::remember('modal_users_list_array', 300, static function (): array {
                        return User::without(['attributes', 'roles'])
                            ->select('id', 'name')
                            ->orderBy('name')
                            ->get()
                            ->toArray();
                    });

                $defaults['users'] = collect(array_map(static fn (array $row): object => (object) $row, $usersArray));

                $volumesArray = is_array($modalCache['modal_active_volumes_array'] ?? null)
                    ? $modalCache['modal_active_volumes_array']
                    : Cache::remember('modal_active_volumes_array', 300, static function (): array {
                        return Volume::with('shelf:id,shelf_title,is_confidential')
                            ->whereHas('publicationState', static fn ($q) => $q->where('state_token', 'active'))
                            ->orderBy('volume_sort_order')
                            ->get()
                            ->toArray();
                    });

                $defaults['activeBooks'] = collect(array_map(static function (array $row): object {
                    if (isset($row['shelf']) && is_array($row['shelf'])) {
                        $row['shelf'] = (object) $row['shelf'];
                    }

                    return (object) $row;
                }, $volumesArray));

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

                $defaults['threads'] = CorrespondenceThread::with([
                    'participants.user' => static fn ($q) => $q->without(['attributes', 'roles'])->select('id', 'name'),
                    'participants.persona:id,persona_name',
                    'entries.user' => static fn ($q) => $q->without(['attributes', 'roles'])->select('id', 'name'),
                    'entries.persona:id,persona_name',
                ])
                    ->whereHas('participants', static fn ($q) => $q->where('user_id', $user->id))
                    ->orderByDesc('updated_at')
                    ->limit(25)
                    ->get();
            } catch (Throwable $modalErr) {
                logger()->warning('ViewComposerServiceProvider Modal Globals Warning: '.$modalErr->getMessage());
            }

            $view->with($defaults);
        });
    }

    /**
     * Self-hydrating fallback composers for frozen Track 2 modules until migrated to moduleHydrators.
     */
    protected function registerLegacyModuleFallbackComposers(): void
    {
        // [FUTURE: Track 2 | correspondence_studio & story_library] Migrate these fallbacks to PackBridgeService::moduleHydrators.
        View::composer(['modules.bulletins', 'modules.news', 'widgets.bulletins', 'widgets.news'], static function ($view): void {
            $data = $view->getData();
            $existing = $data['bulletins'] ?? $data['newsItems'] ?? null;

            if ($existing instanceof Collection) {
                $view->with([
                    'newsItems' => $existing,
                    'bulletins' => $existing,
                ]);

                return;
            }

            $bulletins = Bulletin::with([
                'author' => static fn ($q) => $q->without(['attributes', 'roles'])->select('id', 'name'),
            ])
                ->orderBy('published_at', 'desc')
                ->take(5)
                ->get();

            $view->with([
                'newsItems' => $bulletins,
                'bulletins' => $bulletins,
            ]);
        });

        View::composer(['modules.folio', 'modules.posts', 'widgets.folio', 'widgets.posts'], static function ($view): void {
            $data = $view->getData();
            $existing = $data['folios'] ?? $data['storyPosts'] ?? null;

            if ($existing instanceof Collection) {
                $view->with([
                    'storyPosts' => $existing,
                    'folios' => $existing,
                ]);

                return;
            }

            $folios = Folio::with('activePersona:id,persona_name,primary_portrait_url')
                ->where('folio_status', 'published')
                ->orderBy('created_at', 'desc')
                ->take(5)
                ->get();

            $view->with([
                'storyPosts' => $folios,
                'folios' => $folios,
            ]);
        });

        View::composer(['modules.user_folio_drafts', 'widgets.user_drafts'], static function ($view): void {
            $data = $view->getData();
            $existing = $data['draftFolios'] ?? $data['draftChapters'] ?? null;

            if ($existing instanceof Collection) {
                $view->with([
                    'draftChapters' => $existing,
                    'draftFolios' => $existing,
                ]);

                return;
            }

            $userId = auth()->id();
            $drafts = $userId
                ? Folio::where('user_id', $userId)->where('folio_status', 'draft')->orderBy('updated_at', 'desc')->get()
                : collect();

            $view->with([
                'draftChapters' => $drafts,
                'draftFolios' => $drafts,
            ]);
        });
    }
}
