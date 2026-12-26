<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Mail\MowsNotificationMail;
use App\Models\Book;
use App\Models\Configuration;
use App\Models\Grid;
use App\Models\GridModule;
use App\Models\Module;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Models\ThematicBinding;
use App\Models\User;
use App\Services\ErrorDiagnosticsService;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use PDO;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

class SetupWizardController extends Controller
{
    public function index(): View
    {
        $manifest = $this->readStarterManifest();
        $selectedTheme = (string) ($manifest['directory_name'] ?? 'default');

        $envPath = base_path('.env');
        $envWritable = File::exists($envPath)
            ? is_writable($envPath)
            : is_writable(base_path());

        $skinsPath = public_path('skins');
        $skinsWritable = File::isDirectory($skinsPath)
            ? is_writable($skinsPath)
            : is_writable(public_path());

        $imagesPath = public_path('images');
        $imagesWritable = File::isDirectory($imagesPath)
            ? is_writable($imagesPath)
            : is_writable(public_path());

        $requirements = [
            'php_8_5_plus' => version_compare(PHP_VERSION, '8.5.0', '>='),
            'pdo_mysql' => extension_loaded('pdo_mysql'),
            'mbstring' => extension_loaded('mbstring'),
            'openssl' => extension_loaded('openssl'),
            'curl' => extension_loaded('curl'),
            'fileinfo' => extension_loaded('fileinfo'),
            'gd' => extension_loaded('gd'),
            'zip' => extension_loaded('zip'),
            'storage_writable' => is_writable(storage_path()),
            'cache_writable' => is_writable(base_path('bootstrap/cache')),
            'env_writable' => $envWritable,
            'skins_writable' => $skinsWritable,
            'images_writable' => $imagesWritable,
            'schema_dump_present' => File::exists(database_path('schema/mysql-schema.sql')),
            'storage_htaccess_locked' => File::exists(storage_path('.htaccess')),
        ];

        $allRequirementsPassed = ! in_array(false, $requirements, true);

        $availableSkins = File::isDirectory($skinsPath)
            ? collect(File::directories($skinsPath))
                ->map(fn (string $dir): string => basename($dir))
                ->values()
                ->all()
            : ['default'];

        if (empty($availableSkins)) {
            $availableSkins = ['default'];
        }

        $envValues = $this->readEnvValues($envPath);

        // Pre-fill Step 2 from .env without ever echoing secrets to the browser
        $envDefaults = [
            'app_name' => $envValues['APP_NAME'] ?? 'MOWS Engine',
            'app_url' => $envValues['APP_URL'] ?? url('/'),
            'app_timezone' => $envValues['APP_TIMEZONE'] ?? 'UTC',
            'db_host' => $envValues['DB_HOST'] ?? '127.0.0.1',
            'db_port' => $envValues['DB_PORT'] ?? '3306',
            'db_database' => $envValues['DB_DATABASE'] ?? '',
            'db_username' => $envValues['DB_USERNAME'] ?? '',
            'has_db_password' => ($envValues['DB_PASSWORD'] ?? '') !== '',
            'mail_mailer' => in_array(strtolower((string) ($envValues['MAIL_MAILER'] ?? '')), ['phpmail', 'smtp', 'log'], true)
                ? strtolower((string) $envValues['MAIL_MAILER'])
                : 'phpmail',
            'mail_host' => $envValues['MAIL_HOST'] ?? '',
            'mail_port' => $envValues['MAIL_PORT'] ?? '587',
            'mail_encryption' => $envValues['MAIL_ENCRYPTION'] ?? 'tls',
            'mail_username' => $envValues['MAIL_USERNAME'] ?? '',
            'has_mail_password' => ($envValues['MAIL_PASSWORD'] ?? '') !== '',
            'mail_from_address' => $envValues['MAIL_FROM_ADDRESS'] ?? '',
            'mail_from_name' => $envValues['MAIL_FROM_NAME'] ?? ($envValues['APP_NAME'] ?? 'MOWS Engine'),
        ];

        return view('setup.wizard', compact(
            'manifest',
            'selectedTheme',
            'requirements',
            'allRequirementsPassed',
            'availableSkins',
            'envDefaults'
        ));
    }

    public function configureDatabase(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'db_host' => 'required|string|max:255',
            'db_port' => 'required|string|max:10',
            'db_database' => 'required|string|max:255',
            'db_username' => 'required|string|max:255',
            'db_password' => 'nullable|string|max:255',
            'app_name' => 'required|string|max:255',
            'app_url' => 'required|url|max:255',
            'app_timezone' => 'nullable|string|max:64',
            'mail_mailer' => 'nullable|string|in:phpmail,smtp,log',
            'mail_host' => 'nullable|string|max:255',
            'mail_port' => 'nullable|string|max:10',
            'mail_encryption' => 'nullable|string|in:tls,ssl,none,',
            'mail_username' => 'nullable|string|max:255',
            'mail_password' => 'nullable|string|max:255',
            'mail_from_address' => 'nullable|email|max:255',
            'mail_from_name' => 'nullable|string|max:255',
        ]);

        $envPath = base_path('.env');
        $existingEnv = $this->readEnvValues($envPath);

        // Reuse existing .env DB_PASSWORD when left blank during pre-filled setup / host transfer
        $submittedDbPassword = (string) ($validated['db_password'] ?? '');
        $resolvedDbPassword = $submittedDbPassword !== ''
            ? $submittedDbPassword
            : (string) ($existingEnv['DB_PASSWORD'] ?? '');

        $submittedMailPassword = (string) ($validated['mail_password'] ?? '');
        $resolvedMailPassword = $submittedMailPassword !== ''
            ? $submittedMailPassword
            : (string) ($existingEnv['MAIL_PASSWORD'] ?? '');

        $timezone = trim((string) ($validated['app_timezone'] ?? 'UTC'));
        if (! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            $timezone = 'UTC';
        }

        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $validated['db_host'],
                $validated['db_port'],
                $validated['db_database']
            );

            new PDO($dsn, $validated['db_username'], $resolvedDbPassword, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        } catch (Throwable $e) {
            return $this->jsonError(
                lexicon('msg_Setup_DbConnectionFailed', 'Database connection failed: '.$e->getMessage()),
                422
            );
        }

        $examplePath = base_path('.env.example');
        if (! File::exists($envPath) && File::exists($examplePath)) {
            File::copy($examplePath, $envPath);
        }

        $envContent = File::exists($envPath)
            ? (string) File::get($envPath)
            : "APP_NAME=\"MOWS Engine\"\nAPP_ENV=production\nAPP_KEY=\nAPP_DEBUG=false\nAPP_URL=http://localhost\nAPP_TIMEZONE=UTC\nDB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=mows\nDB_USERNAME=root\nDB_PASSWORD=\nSESSION_DRIVER=database\nCACHE_STORE=database\nQUEUE_CONNECTION=sync\nFILESYSTEM_DISK=local\n";

        $mailMailer = strtolower(trim((string) ($validated['mail_mailer'] ?? ($existingEnv['MAIL_MAILER'] ?? 'phpmail'))));
        if (! in_array($mailMailer, ['phpmail', 'smtp', 'log'], true)) {
            $mailMailer = 'phpmail';
        }

        $replacements = [
            'APP_NAME' => $this->formatEnvValue((string) $validated['app_name'], true),
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => $this->formatEnvValue((string) $validated['app_url']),
            'APP_TIMEZONE' => $this->formatEnvValue($timezone),
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $this->formatEnvValue((string) $validated['db_host']),
            'DB_PORT' => $this->formatEnvValue((string) $validated['db_port']),
            'DB_DATABASE' => $this->formatEnvValue((string) $validated['db_database']),
            'DB_USERNAME' => $this->formatEnvValue((string) $validated['db_username']),
            'DB_PASSWORD' => $this->formatEnvValue($resolvedDbPassword, true),
            'SESSION_DRIVER' => 'database',
            'CACHE_STORE' => 'database',
            'MAIL_MAILER' => $mailMailer,
            'MAIL_HOST' => $this->formatEnvValue((string) ($validated['mail_host'] ?? ($existingEnv['MAIL_HOST'] ?? ''))),
            'MAIL_PORT' => $this->formatEnvValue((string) ($validated['mail_port'] ?? ($existingEnv['MAIL_PORT'] ?? '587'))),
            'MAIL_ENCRYPTION' => $this->formatEnvValue((string) ($validated['mail_encryption'] ?? ($existingEnv['MAIL_ENCRYPTION'] ?? 'tls'))),
            'MAIL_USERNAME' => $this->formatEnvValue((string) ($validated['mail_username'] ?? ($existingEnv['MAIL_USERNAME'] ?? ''))),
            'MAIL_PASSWORD' => $this->formatEnvValue($resolvedMailPassword, true),
            'MAIL_FROM_ADDRESS' => $this->formatEnvValue((string) ($validated['mail_from_address'] ?? ($existingEnv['MAIL_FROM_ADDRESS'] ?? ''))),
            'MAIL_FROM_NAME' => $this->formatEnvValue((string) ($validated['mail_from_name'] ?? $validated['app_name']), true),
        ];

        $envContent = $this->applyEnvReplacements($envContent, $replacements);
        File::put($envPath, $envContent);

        // Keep session/cache on file in-memory during the setup request until DB tables are verified ready
        config([
            'app.name' => $validated['app_name'],
            'app.url' => $validated['app_url'],
            'app.timezone' => $timezone,
            'database.default' => 'mysql',
            'database.connections.mysql.host' => $validated['db_host'],
            'database.connections.mysql.port' => $validated['db_port'],
            'database.connections.mysql.database' => $validated['db_database'],
            'database.connections.mysql.username' => $validated['db_username'],
            'database.connections.mysql.password' => $resolvedDbPassword,
            'session.driver' => 'file',
            'cache.default' => 'file',
        ]);

        DB::purge('mysql');
        DB::setDefaultConnection('mysql');
        DB::reconnect('mysql');

        $isRelinkMode = false;

        try {
            if (function_exists('set_time_limit')) {
                @set_time_limit(180);
            }

            $isRelinkMode = $this->detectExistingWebmasterDatabase();

            // Preserve existing APP_KEY on Host Transfer / Re-Link; generate only when missing
            $existingAppKey = trim((string) ($existingEnv['APP_KEY'] ?? config('app.key', '')));
            if ($existingAppKey === '') {
                Artisan::call('key:generate', ['--force' => true]);
            }

            // Native PHP PDO schema import for brand-new databases only
            $schemaDumpPath = database_path('schema/mysql-schema.sql');
            if (! $isRelinkMode && ! Schema::connection('mysql')->hasTable('users')) {
                if (! File::exists($schemaDumpPath)) {
                    throw new \RuntimeException('Baseline schema file missing: database/schema/mysql-schema.sql was not found.');
                }

                $this->importSchemaDumpViaPdo($schemaDumpPath);
            }

            // Run any pending delta migrations (safe for both fresh installs and host transfers)
            if (File::isDirectory(database_path('migrations')) && ! empty(File::glob(database_path('migrations/*.php')))) {
                Artisan::call('migrate', ['--force' => true]);
            }
        } catch (Throwable $e) {
            return $this->jsonError(
                lexicon('msg_Setup_MigrationFailed', 'Database migration failed: '.$e->getMessage()),
                500
            );
        }

        if ($request->hasSession()) {
            $request->session()->put('setup_relink_mode', $isRelinkMode);
            $request->session()->put('setup_mail_config', [
                'mail_mailer' => $mailMailer,
                'mail_host' => (string) ($validated['mail_host'] ?? ''),
                'mail_port' => (string) ($validated['mail_port'] ?? '587'),
                'mail_encryption' => (string) ($validated['mail_encryption'] ?? 'tls'),
                'mail_username' => (string) ($validated['mail_username'] ?? ''),
                'mail_password' => $resolvedMailPassword,
                'mail_from_address' => (string) ($validated['mail_from_address'] ?? ''),
                'mail_from_name' => (string) ($validated['mail_from_name'] ?? $validated['app_name']),
            ]);
        }

        $message = $isRelinkMode
            ? lexicon('msg_Setup_RelinkDetected', 'Existing MOWS database detected. Switched to Host Transfer / Re-Link Mode — verify your existing Webmaster credentials in Step 3.')
            : lexicon('msg_Setup_DatabaseReady', 'Database configured and schema imported successfully.');

        return $this->jsonSuccess($message, [
            'app_name' => $validated['app_name'],
            'app_timezone' => $timezone,
            'relink_mode' => $isRelinkMode,
        ]);
    }

    /**
     * Dispatch a diagnostic test email directly from Setup Wizard Step 2 before completing installation.
     */
    public function sendTestEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'test_email' => ['required', 'email', 'max:255'],
            'mail_mailer' => ['required', 'string', 'in:phpmail,smtp,log'],
            'mail_host' => ['nullable', 'string', 'max:255'],
            'mail_port' => ['nullable', 'string', 'max:10'],
            'mail_encryption' => ['nullable', 'string', 'in:tls,ssl,none,'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_from_address' => ['nullable', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
        ]);

        $existingEnv = $this->readEnvValues(base_path('.env'));
        $mailer = strtolower(trim((string) $validated['mail_mailer']));
        $recipient = trim((string) $validated['test_email']);
        $mailPassword = (string) ($validated['mail_password'] ?? '');
        if ($mailPassword === '') {
            $mailPassword = (string) ($existingEnv['MAIL_PASSWORD'] ?? '');
        }

        Config::set('mail.default', $mailer);
        Config::set('mail.from.address', $validated['mail_from_address'] ?: config('mail.from.address', 'no-reply@mowsengine.local'));
        Config::set('mail.from.name', $validated['mail_from_name'] ?: config('app.name', 'MOWS Engine'));

        if ($mailer === 'smtp') {
            $encryption = strtolower(trim((string) ($validated['mail_encryption'] ?? 'tls')));
            Config::set('mail.mailers.smtp.host', $validated['mail_host'] ?? '');
            Config::set('mail.mailers.smtp.port', (int) ($validated['mail_port'] ?? 587));
            Config::set('mail.mailers.smtp.encryption', $encryption === 'none' || $encryption === '' ? null : $encryption);
            Config::set('mail.mailers.smtp.username', $validated['mail_username'] ?? '');
            Config::set('mail.mailers.smtp.password', $mailPassword);
        }

        try {
            Mail::mailer($mailer)->to($recipient)->send(new MowsNotificationMail(
                '[MOWS Setup] Diagnostic Test Email',
                'emails.notification',
                [
                    'title' => 'Setup Wizard Mail Diagnostic Successful',
                    'body' => sprintf(
                        'This diagnostic email confirms that outbound delivery via "%s" is working during setup (%s).',
                        strtoupper($mailer),
                        now()->toDateTimeString()
                    ),
                ]
            ));
        } catch (Throwable $e) {
            return $this->jsonError(
                lexicon('msg_Setup_TestEmailFailed', 'Test email failed: ').$e->getMessage(),
                422
            );
        }

        return $this->jsonSuccess(
            lexicon('msg_Setup_TestEmailSent', "Diagnostic test email sent to {$recipient} via {$mailer}."),
            ['recipient' => $recipient, 'mailer' => $mailer]
        );
    }

    public function complete(Request $request, ErrorDiagnosticsService $errorDiagnosticsService): JsonResponse
    {
        $isRelinkMode = (bool) ($request->hasSession() && $request->session()->get('setup_relink_mode', false))
            || $this->detectExistingWebmasterDatabase();

        if ($isRelinkMode) {
            return $this->completeRelinkMode($request, $errorDiagnosticsService);
        }

        $validated = $request->validate([
            'skin_directory' => 'nullable|string|max:100',
            'admin_name' => 'required|string|max:255',
            'admin_email' => 'required|email|max:255',
            'password' => 'required|string|min:8|confirmed',
            'default_locale' => 'nullable|string|max:16',
            'minimum_joining_age' => 'nullable|integer|in:13,16,18',
            'rating_language_max' => 'nullable|integer|min:0|max:3',
            'rating_sex_max' => 'nullable|integer|min:0|max:3',
            'rating_violence_max' => 'nullable|integer|min:0|max:3',
            'ai_policy_rating' => 'nullable|string|max:32',
        ]);

        $manifest = $this->readStarterManifest();
        $skinDir = basename((string) ($validated['skin_directory'] ?? ($manifest['directory_name'] ?? 'default')));
        $defaultLocale = strtolower(trim((string) ($validated['default_locale'] ?? 'gb'))) ?: 'gb';
        $minimumJoiningAge = in_array((int) ($validated['minimum_joining_age'] ?? 13), [13, 16, 18], true)
            ? (int) ($validated['minimum_joining_age'] ?? 13)
            : 13;
        $ratingL = max(0, min(3, (int) ($validated['rating_language_max'] ?? 2)));
        $ratingS = max(0, min(3, (int) ($validated['rating_sex_max'] ?? 1)));
        $ratingV = max(0, min(3, (int) ($validated['rating_violence_max'] ?? 2)));
        if (max($ratingL, $ratingS, $ratingV) >= 3) {
            $minimumJoiningAge = 18;
        }
        $aiPolicyRating = trim((string) ($validated['ai_policy_rating'] ?? '0-0-0')) ?: '0-0-0';

        $mailConfig = $request->hasSession()
            ? (array) $request->session()->get('setup_mail_config', [])
            : [];

        $webmasterUser = null;

        DB::transaction(function () use (
            $validated,
            $skinDir,
            $defaultLocale,
            $minimumJoiningAge,
            $ratingL,
            $ratingS,
            $ratingV,
            $aiPolicyRating,
            $mailConfig,
            &$webmasterUser
        ): void {
            ThematicBinding::query()->update(['is_global_default' => 0]);

            ThematicBinding::updateOrCreate(
                ['directory_name' => $skinDir],
                [
                    'binding_title' => ucwords(str_replace(['_', '-'], ' ', $skinDir)),
                    'package_version' => '1.0',
                    'is_active' => 1,
                    'is_global_default' => 1,
                ]
            );

            $webmasterRole = $this->seedRolesAndPermissions();
            $this->seedBlankCoreBaseline([
                'global_lexicon_setting' => $defaultLocale,
                'minimum_joining_age' => (string) $minimumJoiningAge,
                'rating_language_max' => (string) $ratingL,
                'rating_sex_max' => (string) $ratingS,
                'rating_violence_max' => (string) $ratingV,
                'ai_policy_rating' => $aiPolicyRating,
                ...array_filter($mailConfig, static fn ($v): bool => $v !== ''),
            ]);

            $user = User::updateOrCreate(
                ['email' => strtolower(trim((string) $validated['admin_email']))],
                [
                    'name' => trim((string) $validated['admin_name']),
                    'password' => Hash::make((string) $validated['password']),
                ]
            );

            $user->syncRoles([$webmasterRole]);

            if (method_exists($user, 'setAttr')) {
                $now = now()->toDateTimeString();
                $user->setAttr('last_login_at', $now);
                $user->setAttr('age_confirmed_at', $now);
                $user->setAttr('terms_accepted_at', $now);
                $user->setAttr('minimum_joining_age_at_signup', (string) $minimumJoiningAge);
            }

            $webmasterUser = $user;
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        File::ensureDirectoryExists(storage_path('framework'));
        File::put(storage_path('framework/installed.lock'), json_encode([
            'installed_at' => now()->toIso8601String(),
            'mode' => 'fresh',
            'skin' => $skinDir,
        ], JSON_PRETTY_PRINT));

        Cache::flush();

        if ($webmasterUser instanceof User) {
            Auth::login($webmasterUser);
            $request->session()->regenerate();
            $errorDiagnosticsService->syncCookieForUser($webmasterUser, $request);
        }

        return $this->jsonSuccess(
            lexicon('msg_Setup_Complete', 'MOWS Engine installation complete.'),
            ['skin' => $skinDir, 'mode' => 'fresh'],
            url('/')
        );
    }

    /**
     * Complete Host Transfer / Re-Link Mode by verifying an existing Webmaster account
     * without overwriting existing Books, Skins, Table of Contents, or Webmaster records.
     */
    private function completeRelinkMode(
        Request $request,
        ErrorDiagnosticsService $errorDiagnosticsService
    ): JsonResponse {
        $validated = $request->validate([
            'admin_email' => 'required|email|max:255',
            'password' => 'required|string',
        ]);

        $email = strtolower(trim((string) $validated['admin_email']));
        $existingUser = User::whereRaw('LOWER(email) = ?', [$email])->first();

        $isWebmaster = $existingUser instanceof User && (
            $existingUser->role === 'webmaster'
            || (method_exists($existingUser, 'hasRole') && $existingUser->hasRole('webmaster'))
        );

        if (! $existingUser instanceof User || ! $isWebmaster || ! Hash::check((string) $validated['password'], (string) $existingUser->password)) {
            return $this->jsonError(
                lexicon('msg_Setup_RelinkAuthFailed', 'Existing Webmaster email or password could not be verified. Installation remains unlocked.'),
                422
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();

        File::ensureDirectoryExists(storage_path('framework'));
        File::put(storage_path('framework/installed.lock'), json_encode([
            'installed_at' => now()->toIso8601String(),
            'mode' => 'relink',
            'relinked_by_user_id' => $existingUser->id,
        ], JSON_PRETTY_PRINT));

        Auth::login($existingUser);
        $request->session()->regenerate();
        $errorDiagnosticsService->syncCookieForUser($existingUser, $request);

        return $this->jsonSuccess(
            lexicon('msg_Setup_RelinkComplete', 'Existing MOWS database re-linked and locked successfully.'),
            ['mode' => 'relink'],
            url('/admin/command-centre')
        );
    }

    /**
     * Detect whether the active database already contains a populated `users` table
     * with at least one existing Webmaster account (triggering Host Transfer / Re-Link Mode).
     */
    public function detectExistingWebmasterDatabase(): bool
    {
        try {
            if (! Schema::hasTable('users')) {
                return false;
            }

            if (DB::table('users')->where('role', 'webmaster')->exists()) {
                return true;
            }

            if (Schema::hasTable('roles') && Schema::hasTable('model_has_roles')) {
                $webmasterRoleId = DB::table('roles')
                    ->where('name', 'webmaster')
                    ->where('guard_name', 'web')
                    ->value('id');

                if ($webmasterRoleId !== null) {
                    return DB::table('model_has_roles')
                        ->where('role_id', $webmasterRoleId)
                        ->exists();
                }
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }

    /**
     * Safely escape and format a single `.env` value so characters such as #, $, ", \, or spaces
     * never corrupt `.env` parsing.
     */
    public function formatEnvValue(string $value, bool $alwaysQuote = false): string
    {
        $clean = str_replace(["\r", "\n"], '', $value);

        if ($clean === '') {
            return $alwaysQuote ? '""' : '';
        }

        $needsQuotes = $alwaysQuote || (bool) preg_match('/[\s#"\'\\\\$=]/', $clean);
        if (! $needsQuotes) {
            return $clean;
        }

        $escaped = str_replace(
            ['\\', '"', '$'],
            ['\\\\', '\\"', '\\$'],
            $clean
        );

        return '"'.$escaped.'"';
    }

    /**
     * Apply key=value replacements to an `.env` file string, matching active or commented keys.
     *
     * @param  array<string, string>  $replacements
     */
    public function applyEnvReplacements(string $envContent, array $replacements): string
    {
        foreach ($replacements as $key => $val) {
            $pattern = "/^#?\\s*{$key}=.*/m";
            if (preg_match($pattern, $envContent)) {
                $envContent = preg_replace_callback(
                    $pattern,
                    static fn (): string => "{$key}={$val}",
                    $envContent,
                    1
                ) ?? $envContent;
            } else {
                $envContent = rtrim($envContent, "\r\n")."\n{$key}={$val}\n";
            }
        }

        return $envContent;
    }

    /**
     * Parse key=value pairs from an existing `.env` file without mutating process environment globals.
     *
     * @return array<string, string>
     */
    public function readEnvValues(string $envPath): array
    {
        if (! File::exists($envPath)) {
            return [];
        }

        $values = [];
        $lines = preg_split('/\r\n|\r|\n/', (string) File::get($envPath)) ?: [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || ! str_contains($trimmed, '=')) {
                continue;
            }

            [$key, $rawValue] = explode('=', $trimmed, 2);
            $key = trim($key);
            $rawValue = trim($rawValue);

            if ($key === '') {
                continue;
            }

            if (strlen($rawValue) >= 2 && str_starts_with($rawValue, '"') && str_ends_with($rawValue, '"')) {
                $inner = substr($rawValue, 1, -1);
                $values[$key] = str_replace(['\\$', '\\"', '\\\\'], ['$', '"', '\\'], $inner);
            } elseif (strlen($rawValue) >= 2 && str_starts_with($rawValue, "'") && str_ends_with($rawValue, "'")) {
                $values[$key] = substr($rawValue, 1, -1);
            } else {
                $values[$key] = $rawValue;
            }
        }

        return $values;
    }

    /**
     * Seed canonical Digital Library Spatie permissions and baseline roles,
     * granting full clearance to the webmaster role and authoring defaults to the user role.
     */
    private function seedRolesAndPermissions(): Role
    {
        $canonicalPermissions = [
            'access_admin',
            'petitions_view',
            'petitions_evaluate',
            'petitions_approve',
            'manage_petitions',
            'manage_persona_assignments',
            'issue_chronological_registers',
            'issue_distinctions',
            'manage_division_catalogues',
            'manage_divisions',
            'manage_insignia',
            'manage_distinctions',
            'manage_chronological_registers',
            'publish_distinctions',
            'publish_chronological_registers',
            'publish_bulletins',
            'manage_bulletins',
            'manage_publication_arcs',
            'manage_publications',
            'edit_folio',
            'publish_folio',
            'edit_volume',
            'publish_volume',
            'edit_shelf',
            'publish_shelf',
            'bypass_content_shield',
            'manage_books',
            'manage_metadata',
            'manage_lexicon_codex',
            'manage_thematic_bindings',
            'manage_table_of_contents',
            'manage_configurations',
            'manage_access_clearance_roles',
            'manage_users',
            'manage_encyclopedia_codex',
            'manage_assets',
            'manage_lineage_catalogues',
            'view_audit_logs',
            'manage_content_reports',
        ];

        $permissionModels = [];
        foreach ($canonicalPermissions as $permissionName) {
            $permissionModels[$permissionName] = Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        $webmasterRole = Role::firstOrCreate([
            'name' => 'webmaster',
            'guard_name' => 'web',
        ]);
        $webmasterRole->syncPermissions(array_values($permissionModels));

        $userRole = Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        $userRole->givePermissionTo([
            $permissionModels['edit_folio'],
            $permissionModels['publish_folio'],
            $permissionModels['bypass_content_shield'],
        ]);

        Role::firstOrCreate(['name' => 'guest', 'guard_name' => 'web']);

        return $webmasterRole;
    }

    /**
     * Seed Blank Core configurations, core grids, dynamic '/' landing page,
     * admin books, and modular Table of Contents navigation links.
     *
     * @param  array<string, string>  $configOverrides
     */
    private function seedBlankCoreBaseline(array $configOverrides = []): void
    {
        $siteTitle = (string) config('app.name', 'MOWS Engine');

        // 1. Baseline Global Configurations
        $defaultConfigurations = array_merge([
            'site_title' => $siteTitle,
            'global_lexicon_setting' => 'gb',
            'theme_governance' => 'user_choice',
            'minimum_joining_age' => '13',
            'rating_language_max' => '2',
            'rating_sex_max' => '1',
            'rating_violence_max' => '2',
            'ai_policy_rating' => '0-0-0',
            'ai_mode' => 'off',
            'character_limit_enforced' => 'true',
            'rejection_protocol' => 'soft_lock',
            'content_shield_bypass' => 'locked',
            'inactivity_threshold_days' => '30',
            'approval_review_mode' => 'single',
            'notifications_discord_enabled' => '0',
            'notifications_email_enabled' => '0',
            'notifications_pm_enabled' => '0',
            'critical_error_alerts_enabled' => '0',
            'client_error_reporting_enabled' => '0',
        ], $configOverrides);

        foreach ($defaultConfigurations as $token => $payload) {
            Configuration::updateOrCreate(
                ['configuration_token' => $token],
                ['configuration_payload' => (string) $payload]
            );
        }

        // 2. Core Grids & Grid Module Slots
        $fullWidthGrid = Grid::firstOrCreate(
            ['grid_title' => 'Full Width'],
            ['grid_synopsis' => 'Single full-width 12-column layout.']
        );

        $fullWidthContentSlot = GridModule::firstOrCreate(
            ['grid_id' => $fullWidthGrid->id, 'grid_module_title' => 'Content'],
            ['column_span' => 12, 'row_span' => 12, 'grid_module_sort_order' => 0]
        );

        $twoBlockGrid = Grid::firstOrCreate(
            ['grid_title' => '2 Block'],
            ['grid_synopsis' => 'Stacked top and bottom administrative layout.']
        );
        GridModule::firstOrCreate(
            ['grid_id' => $twoBlockGrid->id, 'grid_module_title' => 'Top'],
            ['column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 0]
        );
        GridModule::firstOrCreate(
            ['grid_id' => $twoBlockGrid->id, 'grid_module_title' => 'Bottom'],
            ['column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 1]
        );

        $threeBlockGrid = Grid::firstOrCreate(
            ['grid_title' => '3 Block'],
            ['grid_synopsis' => 'Stacked top, middle, and bottom administrative layout.']
        );
        GridModule::firstOrCreate(
            ['grid_id' => $threeBlockGrid->id, 'grid_module_title' => 'Top'],
            ['column_span' => 12, 'row_span' => 4, 'grid_module_sort_order' => 0]
        );
        GridModule::firstOrCreate(
            ['grid_id' => $threeBlockGrid->id, 'grid_module_title' => 'Middle'],
            ['column_span' => 12, 'row_span' => 4, 'grid_module_sort_order' => 1]
        );
        GridModule::firstOrCreate(
            ['grid_id' => $threeBlockGrid->id, 'grid_module_title' => 'Bottom'],
            ['column_span' => 12, 'row_span' => 4, 'grid_module_sort_order' => 2]
        );

        $dashboardGrid = Grid::firstOrCreate(
            ['grid_title' => 'Dashboard'],
            ['grid_synopsis' => 'User Dashboard']
        );
        $dashboardSlots = [
            ['WelcomePanel', 12, 2, 0],
            ['ProfileInformation', 5, 6, 1],
            ['Content', 7, 6, 2],
            ['UpdatePassword', 5, 6, 3],
            ['Bottom', 7, 6, 4],
            ['DeleteAccount', 5, 6, 5],
        ];
        foreach ($dashboardSlots as [$slotTitle, $colSpan, $rowSpan, $sortOrder]) {
            GridModule::firstOrCreate(
                ['grid_id' => $dashboardGrid->id, 'grid_module_title' => $slotTitle],
                ['column_span' => $colSpan, 'row_span' => $rowSpan, 'grid_module_sort_order' => $sortOrder]
            );
        }

        // 3. Register Core Rich Text Document Module
        $documentModule = Module::firstOrCreate(
            ['module_token' => 'document'],
            [
                'module_title' => 'Rich Text Document',
                'module_default_settings' => [
                    'title' => '',
                    'content' => '<p>Start typing here...</p>',
                ],
            ]
        );

        // 4. Create Dynamic Landing Page ('/') linked to Full Width Grid
        $landingBook = Book::updateOrCreate(
            ['book_url' => '/'],
            [
                'book_title' => 'Landing',
                'is_published' => 1,
                'grid_id' => $fullWidthGrid->id,
            ]
        );

        $hasLandingModule = DB::table('book_modules')
            ->where('book_id', $landingBook->id)
            ->exists();

        if (! $hasLandingModule) {
            DB::table('book_modules')->insert([
                'book_id' => $landingBook->id,
                'module_id' => $documentModule->id,
                'grid_module_id' => $fullWidthContentSlot->id,
                'module_sort_order' => 0,
                'book_config' => json_encode([
                    'title' => $siteTitle,
                    'content' => '<h2>Welcome to '.e($siteTitle).'</h2><p>Your MOWS Engine installation is online. Open the navigation menu to access the Command Centre and customise your Books, Grids, and Thematic Bindings.</p>',
                ]),
                'access_clearance' => null,
                'is_visible' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 5. Seed Dashboard & Canonical Command Centre / Admin Books
        $coreBooks = [
            ['/dashboard', 'Dashboard', $dashboardGrid->id],
            ['/admin/command-centre', 'Command Centre', $threeBlockGrid->id],
            ['/admin/thematic-bindings', 'Thematic Bindings', $threeBlockGrid->id],
            ['/admin/configurations', 'Global Configurations', $threeBlockGrid->id],
            ['/admin/lexicon-codex', 'Lexicon Codex', $threeBlockGrid->id],
            ['/admin/bulletins', 'Bulletins', $twoBlockGrid->id],
            ['/admin/books', 'Books & Grids', $threeBlockGrid->id],
            ['/admin/books-grid-builder', 'Page Builder Edit', $twoBlockGrid->id],
            ['/admin/metadata', 'Metadata & Forms Hub', $twoBlockGrid->id],
            ['/admin/table-of-contents', 'Table of Contents', $fullWidthGrid->id],
            ['/admin/table-of-contents/options', 'Navigation Options', $fullWidthGrid->id],
            ['/admin/divisions', 'Divisions & Assignments', $fullWidthGrid->id],
            ['/admin/candidate-petitions', 'Candidate Petitions', $fullWidthGrid->id],
            ['/admin/insignia', 'Insignia Manager', $fullWidthGrid->id],
            ['/admin/distinctions', 'Distinctions Manager', $fullWidthGrid->id],
            ['/admin/users', 'User & Clearance Management', $fullWidthGrid->id],
            ['/admin/access-clearance-roles', 'Access Clearance Roles', $twoBlockGrid->id],
            ['/admin/content-reports', 'Content Moderation & Reports', $fullWidthGrid->id],
            ['/admin/audit-logs', 'Administrative Audit Trail', $fullWidthGrid->id],
            ['/admin/error-logs', 'Error Log Viewer', $fullWidthGrid->id],
            ['/admin/volumes', 'Publications Manager', $threeBlockGrid->id],
            ['/admin/chronological-registers', 'Chronological Registers', $threeBlockGrid->id],
            ['/admin/encyclopedia-codex', 'Encyclopedia Codex', $threeBlockGrid->id],
            ['/admin/lineage-catalogues', 'Lineage Catalogues', $threeBlockGrid->id],
            ['/admin/assets', 'Assets', $fullWidthGrid->id],
        ];

        foreach ($coreBooks as [$bookUrl, $bookTitle, $gridId]) {
            Book::firstOrCreate(
                ['book_url' => $bookUrl],
                [
                    'book_title' => $bookTitle,
                    'is_published' => 1,
                    'grid_id' => $gridId,
                ]
            );
        }

        // 6. Seed Table of Contents Parameters (Locations, Clearances, 8 Modular Groups)
        $tocParameters = [
            ['display_location', 'primary', 'label_TableOfContents_Primary', 1],
            ['display_location', 'drawer', 'label_TableOfContents_Drawer', 2],
            ['access_clearance', 'public', 'label_vis_public', 0],
            ['access_clearance', 'guest', 'label_vis_guest', 1],
            ['access_clearance', 'auth', 'label_vis_auth', 2],
            ['access_clearance', 'admin', 'label_vis_admin', 3],
            ['access_clearance', 'super_admin', 'label_Clearance_SuperAdmin', 4],
            ['group', 'Public', 'label_TableOfContents_GroupPublic', 0],
            ['group', 'Member Desk', 'label_TableOfContents_GroupMember', 10],
            ['group', 'Command & Governance', 'label_TableOfContents_GroupCommand', 20],
            ['group', 'Publications & Lore', 'label_TableOfContents_GroupPublicationsLore', 30],
            ['group', 'Organisation & Roster', 'label_TableOfContents_GroupOrganisation', 40],
            ['group', 'Site Builder', 'label_TableOfContents_GroupSiteBuilder', 50],
            ['group', 'System & Bridges', 'label_TableOfContents_GroupSystemBridges', 60],
            ['group', 'Help & Reference', 'label_TableOfContents_GroupHelp', 70],
        ];

        foreach ($tocParameters as [$mode, $value, $label, $sortOrder]) {
            TableOfContentParameter::firstOrCreate(
                ['parameter_mode' => $mode, 'parameter_value' => $value],
                ['parameter_title' => $label, 'parameter_sort_order' => $sortOrder]
            );
        }

        // 7. Seed Primary Landing Link & Admin Drawer Links
        $tocEntries = [
            // Primary Bar
            ['public_label_Landing', '/', 'Public', 0, 'primary', 'public', null, 10],

            // Drawer: Member Desk
            ['public_label_Dashboard', '/dashboard', 'Member Desk', 10, 'drawer', 'auth', null, 10],

            // Drawer: Command & Governance
            ['admin_label_CommandCentre', '/admin/command-centre', 'Command & Governance', 20, 'drawer', 'admin', 'access_admin', 10],
            ['admin_label_CandidatePetitions', '/admin/candidate-petitions', 'Command & Governance', 20, 'drawer', 'admin', 'petitions_view', 20],
            ['admin_label_Users', '/admin/users', 'Command & Governance', 20, 'drawer', 'admin', 'manage_users', 30],
            ['admin_label_AccessClearanceRoles', '/admin/access-clearance-roles', 'Command & Governance', 20, 'drawer', 'admin', 'manage_access_clearance_roles', 40],
            ['admin_label_ContentReports', '/admin/content-reports', 'Command & Governance', 20, 'drawer', 'admin', 'manage_content_reports', 50],
            ['admin_label_AuditLogs', '/admin/audit-logs', 'Command & Governance', 20, 'drawer', 'admin', 'view_audit_logs', 60],
            ['admin_label_ErrorLogs', '/admin/error-logs', 'Command & Governance', 20, 'drawer', 'admin', 'view_audit_logs', 70],

            // Drawer: Publications & Lore
            ['admin_label_Publication', '/admin/volumes', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_publications', 10],
            ['admin_label_Bulletins', '/admin/bulletins', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_bulletins', 30],
            ['admin_label_EncyclopediaCodex', '/admin/encyclopedia-codex', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_encyclopedia_codex', 40],
            ['admin_label_LineageCatalogues', '/admin/lineage-catalogues', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_lineage_catalogues', 50],
            ['admin_label_Assets', '/admin/assets', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_assets', 80],

            // Drawer: Organisation & Roster
            ['admin_label_Divisions', '/admin/divisions', 'Organisation & Roster', 40, 'drawer', 'admin', 'manage_divisions', 10],
            ['admin_label_Insignia', '/admin/insignia', 'Organisation & Roster', 40, 'drawer', 'admin', 'manage_insignia', 20],
            ['admin_label_Distinctions', '/admin/distinctions', 'Organisation & Roster', 40, 'drawer', 'admin', 'manage_distinctions', 30],
            ['admin_label_ChronologicalRegisters', '/admin/chronological-registers', 'Organisation & Roster', 40, 'drawer', 'admin', 'manage_chronological_registers', 40],

            // Drawer: Site Builder
            ['admin_label_Books', '/admin/books', 'Site Builder', 50, 'drawer', 'admin', 'manage_books', 10],
            ['admin_label_TableOfContents', '/admin/table-of-contents', 'Site Builder', 50, 'drawer', 'admin', 'manage_table_of_contents', 20],
            ['admin_label_Metadata', '/admin/metadata', 'Site Builder', 50, 'drawer', 'admin', 'manage_metadata', 30],
            ['admin_label_ThematicBindings', '/admin/thematic-bindings', 'Site Builder', 50, 'drawer', 'admin', 'manage_thematic_bindings', 40],
            ['admin_label_LexiconCodex', '/admin/lexicon-codex', 'Site Builder', 50, 'drawer', 'admin', 'manage_lexicon_codex', 50],

            // Drawer: System & Bridges
            ['admin_label_Configurations', '/admin/configurations', 'System & Bridges', 60, 'drawer', 'admin', 'manage_configurations', 10],
        ];

        foreach ($tocEntries as [$key, $url, $group, $groupOrder, $location, $clearance, $permission, $entryOrder]) {
            TableOfContent::firstOrCreate(
                ['destination_url' => $url, 'display_location' => $location],
                [
                    'translation_code_key' => $key,
                    'group_title' => $group,
                    'group_sort_order' => $groupOrder,
                    'access_clearance' => $clearance,
                    'required_permission' => $permission,
                    'window_target' => '_self',
                    'entry_sort_order' => $entryOrder,
                    'parent_entry_id' => null,
                    'is_visible' => 1,
                ]
            );
        }
    }

    /**
     * Execute a mysqldump schema file natively via PDO so shared hosts without proc_open()
     * can bootstrap a blank database directly from the Setup Wizard.
     */
    private function importSchemaDumpViaPdo(string $path): void
    {
        $sql = (string) File::get($path);
        $connection = DB::connection('mysql');

        $connection->unprepared('SET FOREIGN_KEY_CHECKS=0;');

        try {
            $statement = '';
            $inSingleQuote = false;
            $inDoubleQuote = false;
            $inBacktick = false;
            $length = strlen($sql);

            for ($i = 0; $i < $length; $i++) {
                $char = $sql[$i];
                $next = $i + 1 < $length ? $sql[$i + 1] : '';

                // Skip single-line comments (-- or #) when outside quotes
                if (! $inSingleQuote && ! $inDoubleQuote && ! $inBacktick) {
                    if (($char === '-' && $next === '-') || $char === '#') {
                        while ($i < $length && $sql[$i] !== "\n") {
                            $i++;
                        }

                        continue;
                    }

                    // Skip standard /* ... */ block comments (preserve MySQL conditional /*! ... */)
                    if ($char === '/' && $next === '*' && ($i + 2 >= $length || $sql[$i + 2] !== '!')) {
                        $i += 2;
                        while ($i + 1 < $length && ! ($sql[$i] === '*' && $sql[$i + 1] === '/')) {
                            $i++;
                        }
                        $i++;

                        continue;
                    }
                }

                // Track string and identifier quotes with backslash escape handling
                if ($char === '\\' && ($inSingleQuote || $inDoubleQuote)) {
                    $statement .= $char.$next;
                    $i++;

                    continue;
                }

                if ($char === "'" && ! $inDoubleQuote && ! $inBacktick) {
                    $inSingleQuote = ! $inSingleQuote;
                } elseif ($char === '"' && ! $inSingleQuote && ! $inBacktick) {
                    $inDoubleQuote = ! $inDoubleQuote;
                } elseif ($char === '`' && ! $inSingleQuote && ! $inDoubleQuote) {
                    $inBacktick = ! $inBacktick;
                }

                if ($char === ';' && ! $inSingleQuote && ! $inDoubleQuote && ! $inBacktick) {
                    $trimmed = trim($statement);
                    $statement = '';

                    if ($trimmed === '') {
                        continue;
                    }

                    // Skip commands that restricted shared-hosting MySQL users cannot execute
                    if (preg_match('/^(LOCK\s+TABLES|UNLOCK\s+TABLES|SET\s+@@)/i', $trimmed)) {
                        continue;
                    }

                    $connection->unprepared($trimmed.';');
                } else {
                    $statement .= $char;
                }
            }

            $remaining = trim($statement);
            if ($remaining !== '' && ! preg_match('/^(LOCK\s+TABLES|UNLOCK\s+TABLES|SET\s+@@)/i', $remaining)) {
                $connection->unprepared($remaining.';');
            }
        } finally {
            $connection->unprepared('SET FOREIGN_KEY_CHECKS=1;');
        }
    }

    private function readStarterManifest(): array
    {
        foreach (['pack_manifest.json', 'mows_manifest.json'] as $filename) {
            $manifestPath = base_path($filename);
            if (File::exists($manifestPath)) {
                return json_decode((string) File::get($manifestPath), true) ?: [];
            }
        }

        return [];
    }
}
