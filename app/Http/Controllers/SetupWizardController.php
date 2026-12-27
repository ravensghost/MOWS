<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Mail\NotificationMail;
use App\Models\ThematicBinding;
use App\Models\User;
use App\Services\ErrorDiagnosticsService;
use App\Services\SetupInstallerService;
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
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Coordinates the 4-step First-Run Setup Wizard and Host Transfer / Re-Link Mode,
 * delegating `.env`, PDO schema import, and baseline seeding to SetupInstallerService.
 */
class SetupWizardController extends Controller
{
    public function __construct(
        private readonly SetupInstallerService $installerService
    ) {}

    public function index(): View
    {
        $manifest = $this->installerService->readStarterManifest();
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

        $envValues = $this->installerService->readEnvValues($envPath);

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
        $existingEnv = $this->installerService->readEnvValues($envPath);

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
            'APP_NAME' => $this->installerService->formatEnvValue((string) $validated['app_name'], true),
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => $this->installerService->formatEnvValue((string) $validated['app_url']),
            'APP_TIMEZONE' => $this->installerService->formatEnvValue($timezone),
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $this->installerService->formatEnvValue((string) $validated['db_host']),
            'DB_PORT' => $this->installerService->formatEnvValue((string) $validated['db_port']),
            'DB_DATABASE' => $this->installerService->formatEnvValue((string) $validated['db_database']),
            'DB_USERNAME' => $this->installerService->formatEnvValue((string) $validated['db_username']),
            'DB_PASSWORD' => $this->installerService->formatEnvValue($resolvedDbPassword, true),
            'SESSION_DRIVER' => 'database',
            'CACHE_STORE' => 'database',
            'MAIL_MAILER' => $mailMailer,
            'MAIL_HOST' => $this->installerService->formatEnvValue((string) ($validated['mail_host'] ?? ($existingEnv['MAIL_HOST'] ?? ''))),
            'MAIL_PORT' => $this->installerService->formatEnvValue((string) ($validated['mail_port'] ?? ($existingEnv['MAIL_PORT'] ?? '587'))),
            'MAIL_ENCRYPTION' => $this->installerService->formatEnvValue((string) ($validated['mail_encryption'] ?? ($existingEnv['MAIL_ENCRYPTION'] ?? 'tls'))),
            'MAIL_USERNAME' => $this->installerService->formatEnvValue((string) ($validated['mail_username'] ?? ($existingEnv['MAIL_USERNAME'] ?? ''))),
            'MAIL_PASSWORD' => $this->installerService->formatEnvValue($resolvedMailPassword, true),
            'MAIL_FROM_ADDRESS' => $this->installerService->formatEnvValue((string) ($validated['mail_from_address'] ?? ($existingEnv['MAIL_FROM_ADDRESS'] ?? ''))),
            'MAIL_FROM_NAME' => $this->installerService->formatEnvValue((string) ($validated['mail_from_name'] ?? $validated['app_name']), true),
        ];

        File::put($envPath, $this->installerService->applyEnvReplacements($envContent, $replacements));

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

            $isRelinkMode = $this->installerService->detectExistingWebmasterDatabase();

            $existingAppKey = trim((string) ($existingEnv['APP_KEY'] ?? config('app.key', '')));
            if ($existingAppKey === '') {
                Artisan::call('key:generate', ['--force' => true]);
            }

            $schemaDumpPath = database_path('schema/mysql-schema.sql');
            if (! $isRelinkMode && ! Schema::connection('mysql')->hasTable('users')) {
                if (! File::exists($schemaDumpPath)) {
                    throw new \RuntimeException('Baseline schema file missing: database/schema/mysql-schema.sql was not found.');
                }

                $this->installerService->importSchemaDumpViaPdo($schemaDumpPath);
            }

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

        $existingEnv = $this->installerService->readEnvValues(base_path('.env'));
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
            Mail::mailer($mailer)->to($recipient)->send(new NotificationMail(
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
            || $this->installerService->detectExistingWebmasterDatabase();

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

        $manifest = $this->installerService->readStarterManifest();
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

            $webmasterRole = $this->installerService->seedRolesAndPermissions();
            $this->installerService->seedBlankCoreBaseline([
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

    public function detectExistingWebmasterDatabase(): bool
    {
        return $this->installerService->detectExistingWebmasterDatabase();
    }

    public function formatEnvValue(string $value, bool $alwaysQuote = false): string
    {
        return $this->installerService->formatEnvValue($value, $alwaysQuote);
    }

    /**
     * @param  array<string, string>  $replacements
     */
    public function applyEnvReplacements(string $envContent, array $replacements): string
    {
        return $this->installerService->applyEnvReplacements($envContent, $replacements);
    }

    /**
     * @return array<string, string>
     */
    public function readEnvValues(string $envPath): array
    {
        return $this->installerService->readEnvValues($envPath);
    }
}
