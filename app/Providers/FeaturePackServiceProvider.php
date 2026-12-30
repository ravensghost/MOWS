<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\PackBridgeService;
use Composer\Autoload\ClassLoader;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Blank Core runtime Feature Pack bootloader.
 *
 * Reads the cached plain-array `installed_packs` registry, dynamically registers
 * enabled pack PSR-4 namespaces via Composer's ClassLoader::addPsr4() (zero SSH /
 * zero composer dump-autoload), and boots each pack's ServiceProvider inside a
 * crash-safe Throwable guard. Bypassed completely when MOWS_SAFE_MODE=true or
 * when a pack-upgrade .lock file is present.
 */
class FeaturePackServiceProvider extends ServiceProvider
{
    /**
     * Track namespaces already registered on the singleton Composer ClassLoader
     * so repeated test boots never duplicate PSR-4 prefixes.
     *
     * @var array<string, bool>
     */
    private static array $registeredNamespaces = [];

    public function register(): void
    {
        if (! $this->app->bound(PackBridgeService::class)) {
            $this->app->singleton(PackBridgeService::class);
        }
    }

    public function boot(): void
    {
        if (filter_var(config('app.safe_mode', false), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        if (is_file(storage_path('app/private/pack_staging/.lock'))) {
            return;
        }

        if (! $this->app->runningUnitTests() && ! is_file(storage_path('framework/installed.lock'))) {
            return;
        }

        $packBridge = $this->app->make(PackBridgeService::class);
        $this->bootInstalledPacks($packBridge);
    }

    /**
     * Boot all enabled installed packs with directory/class verification and Throwable isolation.
     */
    public function bootInstalledPacks(PackBridgeService $packBridge): void
    {
        $classLoader = $this->resolveComposerClassLoader();

        foreach ($packBridge->cachedInstalledPacks() as $pack) {
            if (empty($pack['is_enabled'])) {
                continue;
            }

            $slug = strtolower(trim((string) ($pack['pack_slug'] ?? '')));
            if ($slug === '') {
                continue;
            }

            $packDir = base_path('packs'.DIRECTORY_SEPARATOR.$slug);
            if (! is_dir($packDir)) {
                $message = "Pack directory missing on disk: packs/{$slug}";
                $packBridge->recordBootFailure($slug, $message);
                Log::warning("FeaturePackServiceProvider skipped missing pack '{$slug}'.");

                continue;
            }

            $manifest = is_string($pack['manifest_json'] ?? null)
                ? (json_decode($pack['manifest_json'], true) ?: [])
                : [];

            // Register runtime PSR-4 namespaces declared in pack.json
            if ($classLoader !== null) {
                $psr4Map = is_array($manifest['psr4'] ?? null) ? $manifest['psr4'] : [];
                if ($psr4Map === [] && ! empty($pack['namespace'])) {
                    $psr4Map[(string) $pack['namespace']] = 'src/';
                }

                foreach ($psr4Map as $namespace => $relativeSrc) {
                    $prefix = rtrim(trim((string) $namespace), '\\').'\\';
                    $srcPath = $packDir.DIRECTORY_SEPARATOR.trim(str_replace('/', DIRECTORY_SEPARATOR, (string) $relativeSrc), DIRECTORY_SEPARATOR);
                    $cacheKey = $prefix.'|'.$srcPath;

                    if (is_dir($srcPath) && ! isset(self::$registeredNamespaces[$cacheKey])) {
                        $classLoader->addPsr4($prefix, $srcPath);
                        self::$registeredNamespaces[$cacheKey] = true;
                    }
                }
            }

            $providerClass = trim((string) ($pack['provider_class'] ?? $manifest['provider'] ?? ''));
            if ($providerClass === '') {
                continue;
            }

            if (! class_exists($providerClass)) {
                $message = "Pack service provider class not found: {$providerClass}";
                $packBridge->recordBootFailure($slug, $message);
                Log::warning("FeaturePackServiceProvider could not locate provider '{$providerClass}' for pack '{$slug}'.");

                continue;
            }

            try {
                $this->app->register($providerClass);
            } catch (Throwable $e) {
                $packBridge->recordBootFailure($slug, $e->getMessage());
                Log::error("FeaturePackServiceProvider caught boot exception for pack '{$slug}': {$e->getMessage()}");
            }
        }
    }

    /**
     * Reset the static namespace deduplication cache (for isolated automated test runs).
     */
    public static function resetForTesting(): void
    {
        self::$registeredNamespaces = [];
    }

    /**
     * Locate the active Composer ClassLoader registered on PHP's SPL autoload stack.
     */
    protected function resolveComposerClassLoader(): ?ClassLoader
    {
        foreach (spl_autoload_functions() as $loader) {
            if (is_array($loader) && isset($loader[0]) && $loader[0] instanceof ClassLoader) {
                return $loader[0];
            }
        }

        return null;
    }
}
