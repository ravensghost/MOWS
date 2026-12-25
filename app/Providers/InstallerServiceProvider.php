<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Bootstraps a fresh `.env`, `APP_KEY`, and file-backed session/cache drivers
 * on uninstalled zero-SSH environments before web middleware executes.
 */
class InstallerServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap a fresh .env, APP_KEY, and file-backed session/cache drivers on
     * brand-new zero-SSH installations before web middleware executes.
     */
    public function register(): void
    {
        if (self::isInstalled() || $this->app->runningInConsole() || $this->app->runningUnitTests()) {
            return;
        }

        $this->bootstrapUninstalledEnvironment();
    }

    /**
     * Check whether the MOWS Engine installation lock file exists.
     */
    public static function isInstalled(): bool
    {
        return is_file(storage_path('framework/installed.lock'));
    }

    /**
     * Ensure .env and APP_KEY exist before EncryptCookies/StartSession run on /setup,
     * and keep sessions/cache on the file driver until the database is migrated.
     */
    protected function bootstrapUninstalledEnvironment(): void
    {
        $envPath = base_path('.env');
        $examplePath = base_path('.env.example');

        if (! is_file($envPath)) {
            if (is_file($examplePath)) {
                @copy($examplePath, $envPath);
            } else {
                @file_put_contents(
                    $envPath,
                    "APP_NAME=\"MOWS Engine\"\nAPP_ENV=production\nAPP_KEY=\nAPP_DEBUG=false\nAPP_URL=http://localhost\nSESSION_DRIVER=file\nCACHE_STORE=file\nQUEUE_CONNECTION=sync\nFILESYSTEM_DISK=local\n"
                );
            }
        }

        $currentKey = (string) config('app.key', '');

        if ($currentKey === '') {
            $envContent = is_file($envPath) ? (string) file_get_contents($envPath) : '';

            if (preg_match('/^APP_KEY=(.+)$/m', $envContent, $matches) && trim($matches[1]) !== '') {
                $currentKey = trim($matches[1], " \t\n\r\0\x0B\"'");
            } else {
                $currentKey = 'base64:'.base64_encode(random_bytes(32));

                if ($envContent !== '') {
                    if (preg_match('/^APP_KEY=.*$/m', $envContent)) {
                        $envContent = (string) preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$currentKey, $envContent, 1);
                    } else {
                        $envContent .= "\nAPP_KEY=".$currentKey."\n";
                    }

                    @file_put_contents($envPath, $envContent);
                }
            }

            config(['app.key' => $currentKey]);
        }

        // Prevent Laravel from querying a blank database for sessions/cache while running /setup
        config([
            'session.driver' => 'file',
            'cache.default' => 'file',
        ]);
    }
}
