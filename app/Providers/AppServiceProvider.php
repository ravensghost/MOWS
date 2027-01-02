<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\EnsureNotMuted;
use App\Http\Middleware\VerifyAntiBotGuard;
use App\Mail\Transport\PhpMailTransport;
use App\Models\User;
use App\Services\ConfigurationService;
use App\Services\EmergencyAccessService;
use App\Services\LexiconService;
use App\Services\PackBridgeService;
use App\Services\RouteAliasService;
use App\Support\LexiconTranslationLoader;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Translation\Translator;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ConfigurationService::class);
        $this->app->singleton(LexiconService::class);
        $this->app->singleton(RouteAliasService::class);
        $this->app->singleton(PackBridgeService::class);

        $this->app->extend('translation.loader', static function ($loader, $app): LexiconTranslationLoader {
            return new LexiconTranslationLoader($app['files'], $app['path.lang']);
        });

        // Register the database-backed Lexicon translation loader so standard __()
        // merges static lang/{locale}/*.php files with cached lexicon_codex overrides.
        $this->app->singleton('translation.loader', static function ($app): LexiconTranslationLoader {
            return new LexiconTranslationLoader(
                $app['files'],
                $app['path.lang'] ?? base_path('lang'),
            );
        });

        $this->app->singleton('translator', static function ($app): Translator {
            $loader = $app['translation.loader'];
            $locale = (string) $app['config']['app.locale'];

            $translator = new Translator($loader, $locale);
            $translator->setFallback((string) $app['config']['app.fallback_locale']);

            return $translator;
        });
    }

    public function boot(): void
    {
        $trustedProxies = config('app.trusted_proxies');
        if (! empty($trustedProxies)) {
            TrustProxies::at($trustedProxies);
        }

        // 1. Register native PHP mail() custom transport driver & reusable security/moderation middleware aliases
        Mail::extend('phpmail', fn () => new PhpMailTransport);
        Route::aliasMiddleware('antibot', VerifyAntiBotGuard::class);
        Route::aliasMiddleware('not.muted', EnsureNotMuted::class);

        // Register named shared-hosting RateLimiter profiles
        $this->configureRateLimiters();

        // 2. Register Global Chronological Eloquent Macros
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
                ->by($email.'|'.$request->ip())
                ->response($buildTooManyAttemptsResponse);
        });

        // 2. Registration, password resets, and verification resends: 5 per minute per IP
        RateLimiter::for('auth-register-reset', function (Request $request) use ($buildTooManyAttemptsResponse) {
            return Limit::perMinute(5)
                ->by((string) $request->ip())
                ->response($buildTooManyAttemptsResponse);
        });

        // 3. Public submissions (Candidate Petitions & Content Reports): 10 per minute per IP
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

        // 5. Inbound webhooks & Satellite Directory relays: 30 per minute per paired-site key or IP
        RateLimiter::for('api-inbound', function (Request $request) use ($buildTooManyAttemptsResponse) {
            $siteKey = trim((string) ($request->header('X-Site-Key') ?: $request->header('X-Mows-Site-Key', '')));
            $throttleKey = $siteKey !== '' ? 'site:'.$siteKey : 'ip:'.$request->ip();

            return Limit::perMinute(30)
                ->by($throttleKey)
                ->response($buildTooManyAttemptsResponse);
        });
    }
}
