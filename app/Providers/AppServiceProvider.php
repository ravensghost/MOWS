<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\EnsureNotMuted;
use App\Http\Middleware\VerifyAntiBotGuard;
use App\Mail\Transport\PhpMailTransport;
use App\Models\Bulletin;
use App\Models\Configuration;
use App\Models\ContentTier;
use App\Models\CorrespondenceThread;
use App\Models\Folio;
use App\Models\Persona;
use App\Models\TableOfContent;
use App\Models\User;
use App\Models\Volume;
use App\Services\EmergencyAccessService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // 1. Register native PHP mail() custom transport driver & reusable security/moderation middleware aliases
        Mail::extend('phpmail', fn () => new PhpMailTransport);
        Route::aliasMiddleware('antibot', VerifyAntiBotGuard::class);
        Route::aliasMiddleware('not.muted', EnsureNotMuted::class);

        // Register named shared-hosting RateLimiter profiles (Priority 4 — Section 5.2B)
        $this->configureRateLimiters();

        // 2. Register Global Chronological Eloquent Macros (Gold Standard Section 6.3)
        Builder::macro('worldDateFor', function (string $column = 'created_at', string $format = 'M d, Y H:i'): string {
            /** @var Builder $this */
            $model = $this->getModel();
            $value = $model->getAttribute($column);

            return function_exists('world_date') ? world_date($value, $format) : (string) $value;
        });

        Builder::macro('realDateFor', function (string $column = 'in_universe_date_string', string $format = 'M d, Y'): string {
            /** @var Builder $this */
            $model = $this->getModel();
            $value = $model->getAttribute($column);

            return function_exists('real_date') ? real_date($value, $format) : (string) $value;
        });

        // 3. Super Admin & Active Break-Glass Emergency Session bypass for all Gates and Spatie permissions
        Gate::before(function (User $user, string $ability) {
            if ($user->role === 'webmaster' || $user->hasRole('webmaster')) {
                return true;
            }

            if (app(EmergencyAccessService::class)->hasActiveSession(null, $user)) {
                return true;
            }

            return null;
        });

        Gate::define('access_admin', function (User $user) {
            return in_array($user->role, ['senior user', 'admin', 'webmaster'], true)
                || $user->hasAnyRole(['senior user', 'admin', 'webmaster']);
        });

        Gate::define('manage_users', function (User $user) {
            return $user->role === 'webmaster' || $user->hasRole('webmaster');
        });

        // 4A. Shared Shell, Skin & Table of Contents View Composer (Batched Cache::many + Memoised once per request)
        View::composer([
            'layouts.app',
            'layouts.partials.table_of_contents',
            'layouts.partials.navigation',
            'errors.minimal',
        ], function ($view) {
            $request = app()->bound('request') ? request() : null;
            $memoKey = '_mows_shell_globals';

            if ($request && $request->attributes->has($memoKey)) {
                $view->with($request->attributes->get($memoKey));

                return;
            }

            try {
                // Single batched cache read for all shell globals (1 SQL query instead of 5 under CACHE_STORE=database)
                $batched = Cache::many([
                    'configurations_global',
                    'skin_settings',
                    'active_skin_default_array',
                    'table_of_contents_all_array',
                    'toc_group_parameter_labels',
                ]);

                $globalSettings = is_array($batched['configurations_global'] ?? null)
                    ? $batched['configurations_global']
                    : Cache::rememberForever('configurations_global', function () {
                        return Configuration::whereNot('configuration_token', 'like', 'theme_%')
                            ->pluck('configuration_payload', 'configuration_token')
                            ->toArray();
                    });

                $skinSettings = is_array($batched['skin_settings'] ?? null)
                    ? $batched['skin_settings']
                    : Cache::rememberForever('skin_settings', function () {
                        return Configuration::where('configuration_token', 'like', 'theme_%')
                            ->pluck('configuration_payload', 'configuration_token')
                            ->toArray();
                    });

                $activeSkinArray = array_key_exists('active_skin_default_array', $batched) && $batched['active_skin_default_array'] !== null
                    ? $batched['active_skin_default_array']
                    : Cache::rememberForever('active_skin_default_array', function () {
                        $skin = DB::table('thematic_bindings')->where('is_global_default', 1)->first();

                        return $skin ? (array) $skin : [];
                    });
                $activeSkin = ! empty($activeSkinArray) ? (object) $activeSkinArray : null;

                $linksArray = is_array($batched['table_of_contents_all_array'] ?? null)
                    ? $batched['table_of_contents_all_array']
                    : Cache::rememberForever('table_of_contents_all_array', function () {
                        return TableOfContent::orderBy('group_sort_order')
                            ->orderBy('group_title')
                            ->orderBy('entry_sort_order')
                            ->where('is_visible', true)
                            ->get()
                            ->toArray();
                    });

                $tocGroupLabelMap = is_array($batched['toc_group_parameter_labels'] ?? null)
                    ? $batched['toc_group_parameter_labels']
                    : Cache::rememberForever('toc_group_parameter_labels', function () {
                        return DB::table('table_of_content_parameters')
                            ->where('parameter_mode', 'group')
                            ->pluck('parameter_label', 'parameter_value')
                            ->toArray();
                    });

                $allLinks = collect(array_map(fn ($item) => (object) $item, $linksArray));

                // In-memory session-aware filtering (Spatie permission + access_clearance + emergency bypass)
                $user = auth()->user();
                $isAuthed = auth()->check();
                $emergencyService = app(EmergencyAccessService::class);
                $emergencySessionActive = $isAuthed && $user instanceof User
                    && $emergencyService->hasActiveSession(null, $user);
                $emergencySessionRemainingMinutes = $emergencySessionActive
                    ? $emergencyService->remainingMinutes()
                    : 0;

                $isAdmin = $isAuthed && $user && ($emergencySessionActive || $user->can('access_admin'));
                $isSuperAdmin = $isAuthed && $user && (
                    $emergencySessionActive
                    || $user->role === 'webmaster'
                    || $user->hasRole('webmaster')
                );

                $visibleLinks = $allLinks->filter(function ($link) use ($user, $isAuthed, $isAdmin, $isSuperAdmin) {
                    if (! empty($link->required_permission)) {
                        return $isAuthed && $user && $user->can($link->required_permission);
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
                });

                $payload = [
                    'globalSettings' => $globalSettings,
                    'skinSettings' => $skinSettings,
                    'activeSkin' => $activeSkin,
                    'tocGroupLabelMap' => $tocGroupLabelMap,
                    'primaryNav' => $visibleLinks->filter(fn ($link) => strtolower(trim((string) ($link->display_location ?? ''))) === 'primary'),
                    'drawerNav' => $visibleLinks->filter(fn ($link) => strtolower(trim((string) ($link->display_location ?? ''))) === 'drawer'),
                    'emergencySessionActive' => $emergencySessionActive,
                    'emergencySessionRemainingMinutes' => $emergencySessionRemainingMinutes,
                ];
            } catch (\Throwable $e) {
                logger()->error('AppServiceProvider Shell ViewComposer Error: ' . $e->getMessage());
                $payload = [
                    'globalSettings' => [],
                    'skinSettings' => [],
                    'activeSkin' => null,
                    'tocGroupLabelMap' => [],
                    'primaryNav' => collect(),
                    'drawerNav' => collect(),
                    'emergencySessionActive' => false,
                    'emergencySessionRemainingMinutes' => 0,
                ];
            }

            if ($request) {
                $request->attributes->set($memoKey, $payload);
            }

            $view->with($payload);
        });

        // 4B. Authenticated Correspondence & Folio Modal Globals (layouts.app only — 0 queries for guests)
        View::composer('layouts.app', function ($view) {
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
                // Single batched cache read for shared modal dropdown datasets (plain arrays only for Laravel 13 cache safety)
                $modalCache = Cache::many([
                    'modal_personae_list_array',
                    'modal_users_list_array',
                    'modal_active_volumes_array',
                    'content_tiers_all_array',
                ]);

                $personaArray = is_array($modalCache['modal_personae_list_array'] ?? null)
                    ? $modalCache['modal_personae_list_array']
                    : Cache::remember('modal_personae_list_array', 300, function () {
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
                    : Cache::remember('modal_users_list_array', 300, function () {
                        return User::without(['attributes', 'roles'])
                            ->select('id', 'name')
                            ->orderBy('name')
                            ->get()
                            ->toArray();
                    });

                $defaults['users'] = collect(array_map(static fn (array $row): object => (object) $row, $usersArray));

                $volumesArray = is_array($modalCache['modal_active_volumes_array'] ?? null)
                    ? $modalCache['modal_active_volumes_array']
                    : Cache::remember('modal_active_volumes_array', 300, function () {
                        return Volume::with('shelf:id,shelf_title,is_confidential')
                            ->whereHas('publicationState', fn ($q) => $q->where('state_token', 'active'))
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
                    : Cache::rememberForever('content_tiers_all_array', function () {
                        return ContentTier::orderBy('tier_sort_order')
                            ->get()
                            ->toArray();
                    });

                $groupedTiers = collect(array_map(static fn (array $row): object => (object) $row, $tiersArray))
                    ->groupBy('tier_category');

                $defaults['languageRatings'] = $groupedTiers->get('Language', collect());
                $defaults['sexRatings'] = $groupedTiers->get('Sex', collect());
                $defaults['violenceRatings'] = $groupedTiers->get('Violence', collect());

                // Eager-load correspondence threads without triggering User::$with attributes/roles
                $defaults['threads'] = CorrespondenceThread::with([
                    'participants.user' => fn ($q) => $q->without(['attributes', 'roles'])->select('id', 'name'),
                    'participants.persona:id,persona_name',
                    'entries.user' => fn ($q) => $q->without(['attributes', 'roles'])->select('id', 'name'),
                    'entries.persona:id,persona_name',
                ])
                    ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id))
                    ->orderByDesc('updated_at')
                    ->limit(25)
                    ->get();
            } catch (\Throwable $modalErr) {
                logger()->warning('AppServiceProvider Modal Globals Warning: ' . $modalErr->getMessage());
            }

            $view->with($defaults);
        });

        // 5. Self-hydrating fallback composers for Bulletins, Story Folios, and User Drafts modules
        View::composer(['modules.bulletins', 'modules.news', 'widgets.bulletins', 'widgets.news'], function ($view) {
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
                'author' => fn ($q) => $q->without(['attributes', 'roles'])->select('id', 'name'),
            ])
                ->orderBy('published_at', 'desc')
                ->take(5)
                ->get();

            $view->with([
                'newsItems' => $bulletins,
                'bulletins' => $bulletins,
            ]);
        });

        View::composer(['modules.folio', 'modules.posts', 'widgets.folio', 'widgets.posts'], function ($view) {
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

        View::composer(['modules.user_folio_drafts', 'widgets.user_drafts'], function ($view) {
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

    /**
     * Register named shared-hosting RateLimiter profiles for auth, public forms, and API endpoints.
     */
    protected function configureRateLimiters(): void
    {
        $buildTooManyAttemptsResponse = static function (Request $request, array $headers) {
            $retryAfter = (int) ($headers['Retry-After'] ?? 60);
            $message = lexicon(
                'msg_Security_TooManyRequests',
                "Too many requests. Please wait {$retryAfter} seconds before trying again."
            );

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $message,
                    'data' => ['retry_after' => $retryAfter],
                    'redirect' => null,
                ], 429, $headers);
            }

            return back()
                ->with('error', $message)
                ->withHeaders($headers);
        };

        // 1. Login attempts: 5 per minute per email + IP combination
        RateLimiter::for('auth-login', function (Request $request) use ($buildTooManyAttemptsResponse) {
            $email = Str::lower(trim((string) $request->input('email', '')));

            return Limit::perMinute(5)
                ->by($email . '|' . $request->ip())
                ->response($buildTooManyAttemptsResponse);
        });

        // 2. Registration, password resets, and verification resends: 5 per minute per IP
        RateLimiter::for('auth-register-reset', function (Request $request) use ($buildTooManyAttemptsResponse) {
            return Limit::perMinute(5)
                ->by((string) $request->ip())
                ->response($buildTooManyAttemptsResponse);
        });

        // 3. Public submissions (Candidate Petitions & future Content Reports): 10 per minute per IP
        RateLimiter::for('public-submissions', function (Request $request) use ($buildTooManyAttemptsResponse) {
            return Limit::perMinute(10)
                ->by((string) $request->ip())
                ->response($buildTooManyAttemptsResponse);
        });

        // 4. Read-only public API endpoints (/api/engine/version, /api/engine/telemetry): 60 per minute per IP
        RateLimiter::for('api-public', function (Request $request) use ($buildTooManyAttemptsResponse) {
            return Limit::perMinute(60)
                ->by((string) $request->ip())
                ->response($buildTooManyAttemptsResponse);
        });

        // 5. Inbound webhooks & Federation relays: 30 per minute per paired-site key or IP
        RateLimiter::for('api-inbound', function (Request $request) use ($buildTooManyAttemptsResponse) {
            $siteKey = trim((string) $request->header('X-Mows-Site-Key', ''));
            $throttleKey = $siteKey !== '' ? 'site:' . $siteKey : 'ip:' . $request->ip();

            return Limit::perMinute(30)
                ->by($throttleKey)
                ->response($buildTooManyAttemptsResponse);
        });
    }
}