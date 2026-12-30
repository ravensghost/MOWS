<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SendTestEmailRequest;
use App\Http\Requests\Admin\UpdateConfigurationRequest;
use App\Mail\NotificationMail;
use App\Models\ChronologicalEngine;
use App\Models\Configuration;
use App\Models\User;
use App\Services\AiCore;
use App\Services\AuditLogService;
use App\Services\DatabaseHealthService;
use App\Services\EditLockService;
use App\Services\MediaStorageService;
use App\Services\PasskeyService;
use App\Services\TotpMfaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Manages Global Configurations, declarative pack-ready configuration sections,
 * permission-gated registration locking, WebAuthn Passkeys & TOTP MFA policy,
 * 3-mode AI hosting & R-S-V tool gating, shared-hosting DB health caps, and
 * mail transport diagnostics.
 */
class ConfigurationController extends Controller
{
    /**
     * Local AI runtime preset default OpenAI-compatible endpoints.
     *
     * @var array<string, string>
     */
    private const LOCAL_DRIVER_ENDPOINTS = [
        'lm_studio' => 'http://127.0.0.1:1234/v1',
        'ollama' => 'http://127.0.0.1:11434/v1',
        'custom' => '',
    ];

    /**
     * Secret configuration tokens that must never be echoed back to the browser
     * or overwritten by masked bullet placeholders.
     *
     * @var array<int, string>
     */
    private const SECRET_TOKENS = [
        'ai_api_key',
        'ai_local_api_key',
        'media_s3_secret',
    ];

    public function index(Request $request, AiCore $aiCore): View
    {
        $this->authoriseAccess(
            ['manage_configurations', 'manage_settings', 'access_admin', 'access-admin'],
            'msg_Configurations_Unauthorised',
            'Unauthorised access to Global Configurations.'
        );

        $systemBook = $this->loadSystemBook('/admin/configurations');

        $globalSettings = Configuration::all()
            ->pluck('configuration_payload', 'configuration_token')
            ->toArray();

        if (! isset($globalSettings['mail_mailer'])) {
            $globalSettings['mail_mailer'] = 'smtp';
        }
        if (! isset($globalSettings['ai_mode'])) {
            $globalSettings['ai_mode'] = 'off';
        }
        if (! isset($globalSettings['ai_local_driver'])) {
            $globalSettings['ai_local_driver'] = 'lm_studio';
        }

        $timeSystems = ChronologicalEngine::all();
        $customLanguages = Configuration::where('configuration_token', 'like', 'lexicon_label_%')
            ->get()
            ->mapWithKeys(function (Configuration $setting): array {
                $code = str_replace('lexicon_label_', '', $setting->configuration_token);

                return [$code => $setting->configuration_payload];
            })
            ->toArray();

        $rsvLevels = $this->parseRsvLevels((string) ($globalSettings['ai_policy_rating'] ?? '0-0-0'));
        $activeAiMode = $this->normaliseAiMode((string) ($globalSettings['ai_mode'] ?? 'off'));

        $configSections = $this->buildConfigurationSections(
            $globalSettings,
            $timeSystems,
            $customLanguages,
            $aiCore,
            $rsvLevels,
            $request->user()
        );

        return view('admin.configurations', [
            'settings' => $globalSettings,
            'configSections' => $configSections,
            'systemBook' => $systemBook,
            'timeSystems' => $timeSystems,
            'customLanguages' => $customLanguages,
            'rsvLevels' => $rsvLevels,
            'activeAiMode' => $activeAiMode,
        ]);
    }

    public function update(UpdateConfigurationRequest $request, AuditLogService $auditLogService, AiCore $aiCore): JsonResponse
    {
        $settings = $request->input('settings', []);

        $isRsvPillarsUpdate = (string) $request->input('configuration_token') === 'ai_policy_rating'
            && $request->hasAny(['rsv_r', 'rsv_s', 'rsv_v']);

        if (
            $request->filled('configuration_token')
            && ($request->has('configuration_payload') || $request->boolean('clear_secret') || $isRsvPillarsUpdate)
        ) {
            $token = (string) $request->input('configuration_token');
            $payload = $request->boolean('clear_secret')
                ? ''
                : $request->input('configuration_payload', '');

            if ($isRsvPillarsUpdate) {
                $payload = sprintf(
                    '%d-%d-%d',
                    max(0, min(3, (int) $request->input('rsv_r', 0))),
                    max(0, min(3, (int) $request->input('rsv_s', 0))),
                    max(0, min(3, (int) $request->input('rsv_v', 0)))
                );
            }

            $settings = [$token => $payload];
        } elseif (empty($settings) && ! $request->has('settings')) {
            $settings = $request->except(['_token', '_method', 'clear_secret', 'rsv_r', 'rsv_s', 'rsv_v']);
        }

        // 0. Permission-Gated Registration Lock Clearance Check
        $previousRegistrationLocked = null;
        if (array_key_exists('registration_locked', $settings)) {
            $actor = $request->user();
            if (! $actor instanceof User || ! $actor->can('manage_registration_lock')) {
                return $this->jsonError(
                    lexicon(
                        'msg_Config_RegistrationLockUnauthorised',
                        'You do not have clearance to lock or unlock public account registration.'
                    ),
                    403
                );
            }

            $storedLockRaw = (string) (Configuration::where('configuration_token', 'registration_locked')
                ->value('configuration_payload') ?? '0');
            $previousRegistrationLocked = in_array(
                strtolower(trim($storedLockRaw)),
                ['1', 'true', 'yes', 'enabled', 'on'],
                true
            );
        }

        // Snapshot current AI & R-S-V state before mutations so 0-0-0 -> #-#-# transitions can be detected
        $storedAiState = Configuration::whereIn('configuration_token', [
            'ai_policy_rating',
            'ai_mode',
            'ai_last_active_mode',
            'ai_local_endpoint',
            'ai_local_model',
            'ai_api_key',
        ])->pluck('configuration_payload', 'configuration_token')->all();

        $previousRsv = $this->parseRsvLevels((string) ($storedAiState['ai_policy_rating'] ?? '0-0-0'));
        $previousAiMode = $this->normaliseAiMode((string) ($storedAiState['ai_mode'] ?? 'off'));

        // 1. Governance & Statutory Clamping
        if (array_key_exists('minimum_joining_age', $settings)) {
            $ageVal = (int) $settings['minimum_joining_age'];
            $settings['minimum_joining_age'] = in_array($ageVal, [13, 16, 18], true)
                ? (string) $ageVal
                : '13';
        }

        foreach (['rating_language_max', 'rating_sex_max', 'rating_violence_max'] as $lsvToken) {
            if (array_key_exists($lsvToken, $settings)) {
                $settings[$lsvToken] = (string) max(0, min(3, (int) $settings[$lsvToken]));
            }
        }

        if (array_key_exists('ai_policy_rating', $settings)) {
            $rawRsv = trim((string) $settings['ai_policy_rating']);
            if (preg_match('/^(\d+)-(\d+)-(\d+)$/', $rawRsv, $matches)) {
                $settings['ai_policy_rating'] = sprintf(
                    '%d-%d-%d',
                    max(0, min(3, (int) $matches[1])),
                    max(0, min(3, (int) $matches[2])),
                    max(0, min(3, (int) $matches[3]))
                );
            } else {
                $settings['ai_policy_rating'] = '0-0-0';
            }
        }

        // Two-way L-S-V level 3 <-> 18+ Minimum Joining Age safety interlock
        $autoPromotedAge = false;
        $governanceTokens = ['minimum_joining_age', 'rating_language_max', 'rating_sex_max', 'rating_violence_max'];
        if (! empty(array_intersect(array_keys($settings), $governanceTokens))) {
            $storedGovernance = Configuration::whereIn('configuration_token', $governanceTokens)
                ->pluck('configuration_payload', 'configuration_token');

            $effectiveL = (int) ($settings['rating_language_max'] ?? $storedGovernance['rating_language_max'] ?? 2);
            $effectiveS = (int) ($settings['rating_sex_max'] ?? $storedGovernance['rating_sex_max'] ?? 1);
            $effectiveV = (int) ($settings['rating_violence_max'] ?? $storedGovernance['rating_violence_max'] ?? 2);
            $hasMatureLsv = max($effectiveL, $effectiveS, $effectiveV) >= 3;

            if ($hasMatureLsv) {
                if (array_key_exists('minimum_joining_age', $settings) && (int) $settings['minimum_joining_age'] < 18) {
                    return $this->jsonError(
                        lexicon(
                            'msg_Config_AgeLockedByLsv',
                            'Minimum Joining Age is locked at 18+ while any site L-S-V ceiling is set to 3 (Mature / Explicit). Lower all L-S-V ceilings to 2 or below first.'
                        ),
                        422
                    );
                }

                $currentAge = (int) ($storedGovernance['minimum_joining_age'] ?? 13);
                if (! array_key_exists('minimum_joining_age', $settings) && $currentAge < 18) {
                    $settings['minimum_joining_age'] = '18';
                    $autoPromotedAge = true;
                }
            }
        }

        // 2. AI Mode, Local Runtime Preset & Secret Hygiene
        if (array_key_exists('ai_mode', $settings)) {
            $settings['ai_mode'] = $this->normaliseAiMode((string) $settings['ai_mode']);

            // Remember the last active hosting environment so 0-0-0 -> #-#-# can restore it
            if (in_array($settings['ai_mode'], ['local', 'cloud'], true)) {
                $settings['ai_last_active_mode'] = $settings['ai_mode'];
            }
        }

        if (array_key_exists('ai_local_driver', $settings)) {
            $driver = strtolower(trim((string) $settings['ai_local_driver']));
            $settings['ai_local_driver'] = array_key_exists($driver, self::LOCAL_DRIVER_ENDPOINTS)
                ? $driver
                : 'lm_studio';

            // Auto-fill matching preset endpoint when current endpoint is empty or another preset's default
            $presetEndpoint = self::LOCAL_DRIVER_ENDPOINTS[$settings['ai_local_driver']];
            if ($presetEndpoint !== '' && ! array_key_exists('ai_local_endpoint', $settings)) {
                $existingEndpoint = trim((string) ($storedAiState['ai_local_endpoint'] ?? ''));
                if ($existingEndpoint === '' || in_array($existingEndpoint, array_values(self::LOCAL_DRIVER_ENDPOINTS), true)) {
                    $settings['ai_local_endpoint'] = $presetEndpoint;
                }
            }
        }

        if (array_key_exists('ai_provider', $settings)) {
            $provider = strtolower(trim((string) $settings['ai_provider']));
            $settings['ai_provider'] = in_array($provider, ['gemini', 'openai', 'anthropic', 'openai-compatible'], true)
                ? $provider
                : 'gemini';
        }

        foreach (self::SECRET_TOKENS as $secretToken) {
            if (! array_key_exists($secretToken, $settings)) {
                continue;
            }

            $rawSecret = trim((string) $settings[$secretToken]);
            $isClearRequested = $request->boolean('clear_secret')
                && (string) $request->input('configuration_token') === $secretToken;

            if ($isClearRequested) {
                $settings[$secretToken] = '';
            } elseif ($rawSecret === '' || preg_match('/^[•\*]+$/u', $rawSecret)) {
                // Preserve existing stored secret on blank or masked placeholder submissions
                unset($settings[$secretToken]);
            } elseif ($secretToken === 'media_s3_secret') {
                $settings[$secretToken] = Crypt::encryptString($rawSecret);
            }
        }

        if (array_key_exists('media_storage_driver', $settings)) {
            $driver = strtolower(trim((string) $settings['media_storage_driver']));
            $settings['media_storage_driver'] = in_array($driver, [MediaStorageService::DRIVER_LOCAL, MediaStorageService::DRIVER_S3], true)
                ? $driver
                : MediaStorageService::DRIVER_LOCAL;
        }

        if (array_key_exists('media_local_quota_mb', $settings)) {
            $settings['media_local_quota_mb'] = (string) max(50, min(102400, (int) $settings['media_local_quota_mb']));
        }

        // 3. AI Tool Toggles + R-S-V Pillar Enforcement & Hosting Mode Interlocks
        $autoDisabledAiMode = false;
        $autoRestoredAiMode = null;
        $aiSetupRequiredNotice = false;

        $registeredAiTools = $aiCore->getRegisteredAiTools();
        $touchedToolTokens = array_intersect(array_keys($settings), array_keys($registeredAiTools));

        $effectiveRsvRaw = (string) ($settings['ai_policy_rating'] ?? $storedAiState['ai_policy_rating'] ?? '0-0-0');
        $effectiveRsv = $this->parseRsvLevels($effectiveRsvRaw);

        if (! empty($touchedToolTokens)) {
            foreach ($touchedToolTokens as $toolToken) {
                $rawToggle = strtolower(trim((string) $settings[$toolToken]));
                $normalisedToggle = in_array($rawToggle, ['1', 'true', 'yes', 'enabled', 'on'], true) ? '1' : '0';

                $tool = $registeredAiTools[$toolToken];
                $pillar = $tool['rsv_pillar'];
                $minTier = (int) $tool['min_rsv_tier'];

                if ($normalisedToggle === '1' && ($effectiveRsv[$pillar] ?? 0) < $minTier) {
                    return $this->jsonError(
                        lexicon(
                            'msg_Config_AiToolLockedByRsv',
                            "Cannot enable '{$tool['label']}': requires R-S-V pillar {$pillar}{$minTier}+. Raise your Site R-S-V AI Policy Rating first."
                        ),
                        422
                    );
                }

                $settings[$toolToken] = $normalisedToggle;
            }
        }

        // Auto-resume ai_mode when R-S-V transitions from 0-0-0 to any non-zero #-#-# while ai_mode is off
        $wasRsvZero = max($previousRsv['R'], $previousRsv['S'], $previousRsv['V']) === 0;
        $isRsvActive = max($effectiveRsv['R'], $effectiveRsv['S'], $effectiveRsv['V']) > 0;

        if (
            array_key_exists('ai_policy_rating', $settings)
            && ! array_key_exists('ai_mode', $settings)
            && $wasRsvZero
            && $isRsvActive
            && $previousAiMode === 'off'
        ) {
            $mergedAiState = array_merge($storedAiState, $settings);
            $savedMode = $this->resolveSavedAiHostingMode($mergedAiState);

            if ($savedMode !== null) {
                $settings['ai_mode'] = $savedMode;
                $settings['ai_last_active_mode'] = $savedMode;
                $autoRestoredAiMode = $savedMode;
            } else {
                $aiSetupRequiredNotice = true;
            }
        }

        // Auto-switch ai_mode to 'off' when every registered AI tool is disabled or locked by R-S-V
        if (
            (! empty($touchedToolTokens) || array_key_exists('ai_policy_rating', $settings))
            && ! array_key_exists('ai_mode', $settings)
            && $previousAiMode !== 'off'
        ) {
            $storedToolValues = Configuration::whereIn('configuration_token', array_keys($registeredAiTools))
                ->pluck('configuration_payload', 'configuration_token')
                ->all();

            $anyToolActive = false;
            foreach ($registeredAiTools as $toolToken => $tool) {
                $pillar = (string) $tool['rsv_pillar'];
                $minTier = (int) $tool['min_rsv_tier'];
                if (($effectiveRsv[$pillar] ?? 0) < $minTier) {
                    continue;
                }

                $rawVal = (string) ($settings[$toolToken] ?? $storedToolValues[$toolToken] ?? $tool['default'] ?? '1');
                if (in_array(strtolower(trim($rawVal)), ['1', 'true', 'yes', 'enabled', 'on'], true)) {
                    $anyToolActive = true;
                    break;
                }
            }

            if (! $anyToolActive) {
                $settings['ai_last_active_mode'] = $previousAiMode;
                $settings['ai_mode'] = 'off';
                $autoDisabledAiMode = true;
            }
        }

        // 4. Security, MFA Roles, Diagnostics, Pruning, Notifications & Mail Normalisation
        if (array_key_exists(TotpMfaService::CONFIG_REQUIRED_ROLES, $settings)) {
            $rawRoles = trim((string) $settings[TotpMfaService::CONFIG_REQUIRED_ROLES]);
            $requestedRoles = array_values(array_unique(array_filter(array_map(
                static fn (string $role): string => strtolower(trim($role)),
                preg_split('/[\r\n,]+/', $rawRoles) ?: []
            ))));

            if ($requestedRoles !== []) {
                $knownRoles = $this->availableWebRoles();
                if ($knownRoles !== []) {
                    $unknownRoles = array_values(array_diff($requestedRoles, $knownRoles));
                    if ($unknownRoles !== []) {
                        return $this->jsonError(
                            lexicon(
                                'msg_Config_UnknownMfaRoles',
                                'Unknown Spatie role name(s): '.implode(', ', $unknownRoles).'. Available roles: '.implode(', ', $knownRoles).'.'
                            ),
                            422
                        );
                    }
                }
            }

            $settings[TotpMfaService::CONFIG_REQUIRED_ROLES] = implode(', ', $requestedRoles);
        }

        if (array_key_exists('antibot_min_seconds', $settings)) {
            $settings['antibot_min_seconds'] = (string) max(1, min(30, (int) $settings['antibot_min_seconds']));
        }

        if (array_key_exists(EditLockService::CONFIG_TOKEN_TTL, $settings)) {
            $settings[EditLockService::CONFIG_TOKEN_TTL] = (string) max(
                EditLockService::MIN_TTL_MINUTES,
                min(EditLockService::MAX_TTL_MINUTES, (int) $settings[EditLockService::CONFIG_TOKEN_TTL])
            );
        }

        if (array_key_exists('db_space_cap_mb', $settings)) {
            $settings['db_space_cap_mb'] = (string) max(50, min(102400, (int) $settings['db_space_cap_mb']));
        }

        if (array_key_exists('folio_revisions_max_per_folio', $settings)) {
            $settings['folio_revisions_max_per_folio'] = (string) max(0, min(500, (int) $settings['folio_revisions_max_per_folio']));
        }

        if (array_key_exists('agent_conversations_retention_days', $settings)) {
            $settings['agent_conversations_retention_days'] = (string) max(0, min(3650, (int) $settings['agent_conversations_retention_days']));
        }

        $booleanToggleTokens = [
            'registration_locked',
            PasskeyService::CONFIG_ENABLED,
            TotpMfaService::CONFIG_ENABLED,
            'discord_password_recovery_enabled',
            'critical_error_alerts_enabled',
            'client_error_reporting_enabled',
            'notifications_discord_enabled',
            'notifications_email_enabled',
            'notifications_pm_enabled',
            'character_limit_enforced',
            'media_s3_use_path_style',
        ];
        foreach ($booleanToggleTokens as $toggleToken) {
            if (array_key_exists($toggleToken, $settings)) {
                $rawToggle = strtolower(trim((string) $settings[$toggleToken]));
                $settings[$toggleToken] = in_array($rawToggle, ['1', 'true', 'yes', 'enabled', 'on'], true)
                    ? '1'
                    : '0';
            }
        }

        if (array_key_exists('discord_recovery_staff_mention', $settings)) {
            $rawMention = trim((string) $settings['discord_recovery_staff_mention']);
            if ($rawMention !== '' && ctype_digit($rawMention)) {
                $rawMention = "<@&{$rawMention}>";
            }
            $settings['discord_recovery_staff_mention'] = $rawMention;
        }

        if (isset($settings['mail_mailer']) && ! in_array($settings['mail_mailer'], ['smtp', 'phpmail', 'log'], true)) {
            $settings['mail_mailer'] = 'smtp';
        }

        $updatedConfigurations = [];

        DB::transaction(function () use ($settings, &$updatedConfigurations): void {
            foreach ($settings as $token => $value) {
                $updatedConfigurations[$token] = Configuration::updateOrCreate(
                    ['configuration_token' => $token],
                    ['configuration_payload' => is_array($value) ? json_encode($value) : (string) $value]
                );
            }
        });

        $this->forgetCaches([
            'global_lexicon_setting',
            'configurations_global',
            'chronology_active',
            'lexicon_codex',
            DatabaseHealthService::HEALTH_CACHE_KEY,
        ]);

        // Dedicated security audit entry when public registration lock state changes
        if (array_key_exists('registration_locked', $updatedConfigurations)) {
            $isNowLocked = (string) $updatedConfigurations['registration_locked']->configuration_payload === '1';
            if ($previousRegistrationLocked !== $isNowLocked) {
                $auditLogService->record(
                    $request->user(),
                    $isNowLocked ? 'registration.locked' : 'registration.unlocked',
                    $updatedConfigurations['registration_locked'],
                    $isNowLocked
                        ? 'Locked public account registration.'
                        : 'Unlocked public account registration.',
                    $request->ip()
                );
            }
        }

        $updatedKeys = array_keys($updatedConfigurations);
        if (! empty($updatedKeys)) {
            $auditLogService->record(
                $request->user(),
                'configuration.updated',
                null,
                'Updated global configuration keys: '.implode(', ', $updatedKeys).'.'
            );
        }

        // Scrub raw secret values from the AJAX JSON response payload
        $safeResponseData = collect($updatedConfigurations)->map(function (Configuration $cfg, string $token): array {
            $row = $cfg->toArray();
            if (in_array($token, self::SECRET_TOKENS, true) && ! empty($row['configuration_payload'])) {
                $row['configuration_payload'] = '••••••••';
            }

            return $row;
        })->all();

        $message = match (true) {
            $autoPromotedAge => lexicon(
                'msg_Configurations_UpdatedAgeAuto18',
                'Global configurations updated. Minimum Joining Age was automatically set to 18+ and locked while an L-S-V ceiling is at level 3.'
            ),
            $autoRestoredAiMode === 'local' => lexicon(
                'msg_Configurations_AiAutoLocal',
                'Site R-S-V updated. AI Hosting Environment automatically switched to your saved Local / Self-Hosted configuration.'
            ),
            $autoRestoredAiMode === 'cloud' => lexicon(
                'msg_Configurations_AiAutoCloud',
                'Site R-S-V updated. AI Hosting Environment automatically switched to your saved External / Cloud API configuration.'
            ),
            $aiSetupRequiredNotice => lexicon(
                'msg_Configurations_AiNeedsSetup',
                'Site R-S-V updated. Configure a Local or External / Cloud API connection under AI Assistant & Generation Engine to activate AI tools.'
            ),
            $autoDisabledAiMode => lexicon(
                'msg_Configurations_AiAutoOff',
                'Global configurations updated. AI Hosting Environment was automatically set to Disabled (Off) because no AI tools remain active.'
            ),
            default => lexicon('msg_Configurations_Updated', 'Global configurations updated successfully.'),
        };

        return $this->jsonSuccess($message, $safeResponseData);
    }

    /**
     * Dispatch a diagnostic test email using the configured mail driver to verify
     * SMTP, PHP mail(), or log transport settings from Global Configurations.
     */
    public function sendTestEmail(SendTestEmailRequest $request, AuditLogService $auditLogService): JsonResponse
    {
        $validated = $request->validated();

        $recipient = trim((string) ($validated['test_email'] ?? $request->user()?->email ?? ''));
        if ($recipient === '') {
            return $this->jsonError(
                lexicon('msg_Configurations_TestEmailMissingRecipient', 'Please provide a valid recipient email address.'),
                422
            );
        }

        $mailSettings = Configuration::whereIn('configuration_token', [
            'mail_mailer',
            'mail_host',
            'mail_port',
            'mail_encryption',
            'mail_username',
            'mail_password',
            'mail_from_address',
            'mail_from_name',
            'email_subject_prefix',
        ])->pluck('configuration_payload', 'configuration_token');

        $mailer = strtolower(trim((string) ($mailSettings['mail_mailer'] ?? 'smtp')));
        if (! in_array($mailer, ['smtp', 'phpmail', 'log'], true)) {
            $mailer = 'smtp';
        }

        Config::set('mail.default', $mailer);
        Config::set('mail.from.address', $mailSettings['mail_from_address'] ?? config('mail.from.address', 'no-reply@mowsengine.local'));
        Config::set('mail.from.name', $mailSettings['mail_from_name'] ?? config('app.name', 'MOWS Engine'));

        if ($mailer === 'smtp') {
            $encryption = strtolower(trim((string) ($mailSettings['mail_encryption'] ?? 'tls')));
            Config::set('mail.mailers.smtp.host', $mailSettings['mail_host'] ?? '');
            Config::set('mail.mailers.smtp.port', (int) ($mailSettings['mail_port'] ?? 587));
            Config::set('mail.mailers.smtp.encryption', $encryption === 'none' ? null : $encryption);
            Config::set('mail.mailers.smtp.username', $mailSettings['mail_username'] ?? '');
            Config::set('mail.mailers.smtp.password', $mailSettings['mail_password'] ?? '');
        }

        $prefix = trim((string) ($mailSettings['email_subject_prefix'] ?? '[MOWS Engine]'));
        $subject = trim($prefix.' '.lexicon('email_Configurations_TestSubject', 'Diagnostic Test Email'));

        try {
            Mail::mailer($mailer)->to($recipient)->send(new NotificationMail(
                $subject,
                'emails.notification',
                [
                    'title' => lexicon('email_Configurations_TestHeading', 'Mail Transport Diagnostic Successful'),
                    'body' => sprintf(
                        'This diagnostic message confirms that outbound email delivery via the "%s" driver is working as expected (sent %s).',
                        strtoupper($mailer),
                        now()->toDateTimeString()
                    ),
                ]
            ));
        } catch (Throwable $e) {
            return $this->jsonError(
                lexicon('msg_Configurations_TestEmailFailed', 'Test email failed: ').$e->getMessage(),
                422
            );
        }

        $auditLogService->record(
            $request->user(),
            'configuration.test_email_sent',
            null,
            ['recipient' => $recipient, 'mailer' => $mailer],
            $request->ip()
        );

        return $this->jsonSuccess(
            lexicon('msg_Configurations_TestEmailSent', "Diagnostic test email dispatched to {$recipient} via {$mailer}."),
            ['recipient' => $recipient, 'mailer' => $mailer]
        );
    }

    /**
     * Test connectivity for the active Media Storage driver (local directories or S3/R2/B2 bucket).
     */
    public function testMediaStorageConnection(
        Request $request,
        MediaStorageService $mediaStorage,
        AuditLogService $auditLogService
    ): JsonResponse {
        $this->authoriseAccess(
            ['manage_configurations', 'manage_settings', 'access_admin', 'access-admin'],
            'msg_Configurations_Unauthorised',
            'Unauthorised access to Global Configurations.'
        );

        $result = $mediaStorage->testConnection();

        $auditLogService->record(
            $request->user(),
            'configuration.media_storage_tested',
            null,
            "Tested media storage driver '{$result['driver']}': ".($result['ok'] ? 'OK' : 'FAILED').'.',
            $request->ip()
        );

        if (! $result['ok']) {
            return $this->jsonError($result['message'], 422, $result);
        }

        return $this->jsonSuccess($result['message'], $result);
    }

    /**
     * Build the declarative Global Configurations sections rendered as accordions/tables.
     *
     * @param  array<string, mixed>  $settings
     * @param  iterable<int, ChronologicalEngine>  $timeSystems
     * @param  array<string, string>  $customLanguages
     * @param  array{R: int, S: int, V: int}  $rsvLevels
     * @return array<int, array<string, mixed>>
     */
    protected function buildConfigurationSections(
        array $settings,
        iterable $timeSystems,
        array $customLanguages,
        AiCore $aiCore,
        array $rsvLevels,
        ?User $actor = null
    ): array {
        $notConfiguredText = lexicon('msg_setting_NotConfigured', 'Not Configured');
        $canManageRegistrationLock = $actor instanceof User && $actor->can('manage_registration_lock');
        $isDemoMode = filter_var(config('app.demo_mode', false), FILTER_VALIDATE_BOOLEAN);
        $knownRoles = $this->availableWebRoles();

        $langOptions = [
            ['value' => 'auto', 'label' => lexicon('label_setting_OptLangAuto', 'Auto-Detect (Browser Default)')],
        ];
        foreach ($customLanguages as $code => $displayName) {
            $langOptions[] = [
                'value' => (string) $code,
                'label' => $displayName.' ('.lexicon('label_setting_CustomLexicon', 'Custom Lexicon').')',
            ];
        }

        $tsOptions = [
            ['value' => '', 'label' => lexicon('label_setting_OptRealWorldDefault', 'Real World (Default)')],
        ];
        foreach ($timeSystems as $system) {
            $tsOptions[] = [
                'value' => (string) $system->id,
                'label' => (string) $system->engine_title,
            ];
        }

        $hasHighMaturityLsv = max(
            (int) ($settings['rating_language_max'] ?? 2),
            (int) ($settings['rating_sex_max'] ?? 1),
            (int) ($settings['rating_violence_max'] ?? 2)
        ) >= 3;

        $lsvOptions = [
            ['value' => '0', 'label' => lexicon('option_Config_Lsv0', '0 — Clean / All Ages')],
            ['value' => '1', 'label' => lexicon('option_Config_Lsv1', '1 — Mild')],
            ['value' => '2', 'label' => lexicon('option_Config_Lsv2', '2 — Moderate')],
            ['value' => '3', 'label' => lexicon('option_Config_Lsv3', '3 — Mature / Explicit (18+ Recommended)')],
        ];

        $toggleOptions = [
            ['value' => '0', 'label' => lexicon('option_common_Disabled', 'Disabled (0)')],
            ['value' => '1', 'label' => lexicon('option_common_Enabled', 'Enabled (1)')],
        ];

        $passkeysActive = ! $isDemoMode && in_array(
            strtolower(trim((string) ($settings[PasskeyService::CONFIG_ENABLED] ?? '1'))),
            ['1', 'true', 'yes', 'enabled', 'on'],
            true
        );
        $totpActive = ! $isDemoMode && in_array(
            strtolower(trim((string) ($settings[TotpMfaService::CONFIG_ENABLED] ?? '1'))),
            ['1', 'true', 'yes', 'enabled', 'on'],
            true
        );

        $securityBadge = match (true) {
            $isDemoMode => ['label' => lexicon('badge_Config_DemoModeOff', 'Demo Mode Off'), 'variant' => 'warning'],
            $passkeysActive || $totpActive => ['label' => lexicon('badge_Config_MfaReady', 'Active'), 'variant' => 'success'],
            default => ['label' => lexicon('label_common_Disabled', 'Disabled'), 'variant' => 'muted'],
        };

        $demoModeMfaNotice = $isDemoMode
            ? lexicon('msg_Security_DemoModeMfaNotice', 'Passkeys, TOTP MFA, and mandatory role enforcement are unconditionally disabled while Demo Mode is active.')
            : null;

        $rolesListHint = $knownRoles !== []
            ? ' '.lexicon('hint_setting_MfaAvailableRoles', 'Available roles:').' '.implode(', ', $knownRoles).'.'
            : '';

        $activeAiMode = $this->normaliseAiMode((string) ($settings['ai_mode'] ?? 'off'));
        $activeLocalDriver = strtolower(trim((string) ($settings['ai_local_driver'] ?? 'lm_studio')));
        $localEndpointPlaceholder = self::LOCAL_DRIVER_ENDPOINTS[$activeLocalDriver] ?: 'https://your-local-endpoint/v1';

        $isRsvActive = max($rsvLevels['R'], $rsvLevels['S'], $rsvLevels['V']) > 0;
        $needsAiSetup = $activeAiMode === 'off'
            && $isRsvActive
            && $this->resolveSavedAiHostingMode($settings) === null;

        $aiSectionBadge = match (true) {
            $activeAiMode === 'local' => ['label' => lexicon('badge_Config_AiLocal', 'Local / Self-Hosted'), 'variant' => 'info'],
            $activeAiMode === 'cloud' => ['label' => lexicon('badge_Config_AiCloud', 'External / Cloud API'), 'variant' => 'success'],
            $needsAiSetup => ['label' => lexicon('badge_Config_AiSetup', 'Setup'), 'variant' => 'danger'],
            default => ['label' => lexicon('badge_Config_AiOff', 'Disabled (Off)'), 'variant' => 'muted'],
        };

        $sections = [
            [
                'key' => 'general',
                'title' => lexicon('heading_settings_General', 'General & Lore Governance'),
                'icon' => 'bi-sliders',
                'sort_order' => 10,
                'is_open' => true,
                'items' => [
                    [
                        'token' => 'game_setting',
                        'label' => lexicon('label_setting_GameSetting', 'Game Setting / Franchise'),
                        'hint' => lexicon('hint_setting_GameSetting', 'Primary universe or franchise name used across the portal and AI prompts.'),
                        'input_type' => 'text',
                    ],
                    [
                        'token' => 'lore_context',
                        'label' => lexicon('label_setting_LoreContext', 'Lore & Era Context'),
                        'hint' => lexicon('hint_setting_LoreContext', 'Canonical era, year, or campaign summary injected into lore-aware tools.'),
                        'input_type' => 'text',
                    ],
                    [
                        'token' => 'registration_locked',
                        'label' => lexicon('label_setting_RegistrationLocked', 'Lock Public Account Registration'),
                        'hint' => lexicon('hint_setting_RegistrationLocked', 'When enabled, public registration across /register and the authentication modal is closed to new visitors. Requires manage_registration_lock clearance.'),
                        'input_type' => 'toggle',
                        'default' => '0',
                        'options' => $toggleOptions,
                        'locked' => ! $canManageRegistrationLock,
                        'locked_badge' => ! $canManageRegistrationLock
                            ? lexicon('badge_Config_RequiresClearance', 'Requires manage_registration_lock')
                            : null,
                    ],
                    [
                        'token' => 'approval_review_mode',
                        'label' => lexicon('label_settings_ApprovalReviewMode', 'Application Review Mode'),
                        'hint' => lexicon('hint_settings_ApprovalReviewMode', 'Direct admin approval or council voting evaluation mode.'),
                        'input_type' => 'select',
                        'default' => 'single',
                        'options' => [
                            ['value' => 'single', 'label' => lexicon('opt_Config_ApprovalSingle', 'Single Executive Admin Approval')],
                            ['value' => 'council', 'label' => lexicon('opt_Config_ApprovalCouncil', 'Multi-Member Council Voting')],
                        ],
                    ],
                    [
                        'token' => 'rejection_protocol',
                        'label' => lexicon('label_settings_RejectionProtocol', 'Rejection Protocol'),
                        'hint' => lexicon('hint_settings_RejectionProtocol', 'Default handling when a candidate petition is rejected.'),
                        'input_type' => 'select',
                        'default' => 'soft_lock',
                        'options' => [
                            ['value' => 'soft_lock', 'label' => lexicon('opt_Config_RejectSoftLock', 'Soft Lock (Archive Petition)')],
                            ['value' => 'hard_purge', 'label' => lexicon('opt_Config_RejectHardPurge', 'Hard Purge (Delete Petition)')],
                        ],
                    ],
                    [
                        'token' => 'global_lexicon_setting',
                        'label' => lexicon('label_settings_GlobalLanguage', 'Global Site Language'),
                        'hint' => lexicon('hint_settings_GlobalLanguage', 'Default semantic locale applied when browser auto-detect is overridden.'),
                        'input_type' => 'select',
                        'default' => 'auto',
                        'options' => $langOptions,
                    ],
                    [
                        'token' => 'theme_governance',
                        'label' => lexicon('label_setting_ThemeGovernance', 'Theme & Skin Governance'),
                        'hint' => lexicon('hint_setting_ThemeGovernance', 'Allow user skin selection or enforce the global default thematic binding.'),
                        'input_type' => 'select',
                        'default' => 'user_choice',
                        'options' => [
                            ['value' => 'user_choice', 'label' => lexicon('opt_Config_ThemeUserChoice', 'Allow Members to Choose Installed Skins')],
                            ['value' => 'global_forced', 'label' => lexicon('opt_Config_ThemeGlobalForced', 'Enforce Global Default Skin')],
                        ],
                    ],
                    [
                        'token' => 'minimum_joining_age',
                        'label' => lexicon('label_setting_MinimumJoiningAge', 'Minimum Joining Age'),
                        'hint' => lexicon('hint_setting_MinimumJoiningAge', 'Statutory minimum age required for new registrations and candidate petitions (13+ hard floor, 16+, or 18+).'),
                        'input_type' => 'select',
                        'default' => '13',
                        'options' => [
                            ['value' => '13', 'label' => lexicon('option_Config_Age13', '13+ (COPPA / GDPR Hard Floor)'), 'disabled' => $hasHighMaturityLsv],
                            ['value' => '16', 'label' => lexicon('option_Config_Age16', '16+ (UK / EU Digital Consent)'), 'disabled' => $hasHighMaturityLsv],
                            ['value' => '18', 'label' => lexicon('option_Config_Age18', '18+ (Adults Only)'), 'disabled' => false],
                        ],
                        'notice' => $hasHighMaturityLsv
                            ? lexicon('msg_Config_AgeLockedByLsv', 'Minimum Joining Age is locked at 18+ while any site L-S-V ceiling is set to 3 (Mature / Explicit). Lower all L-S-V ceilings to 2 or below first.')
                            : null,
                    ],
                    [
                        'token' => 'rating_language_max',
                        'label' => lexicon('label_setting_RatingLanguageMax', 'Site L-S-V: Language Ceiling'),
                        'hint' => lexicon('hint_setting_RatingLanguageMax', 'Maximum permitted Language maturity tier across the community (0 = Clean to 3 = Mature / Explicit).'),
                        'input_type' => 'select',
                        'default' => '2',
                        'options' => $lsvOptions,
                    ],
                    [
                        'token' => 'rating_sex_max',
                        'label' => lexicon('label_setting_RatingSexMax', 'Site L-S-V: Romance / Sexual Ceiling'),
                        'hint' => lexicon('hint_setting_RatingSexMax', 'Maximum permitted Romance / Sexual content tier across the community (0 = None to 3 = Mature / Explicit).'),
                        'input_type' => 'select',
                        'default' => '1',
                        'options' => $lsvOptions,
                    ],
                    [
                        'token' => 'rating_violence_max',
                        'label' => lexicon('label_setting_RatingViolenceMax', 'Site L-S-V: Violence Ceiling'),
                        'hint' => lexicon('hint_setting_RatingViolenceMax', 'Maximum permitted Violence maturity tier across the community (0 = Minimal to 3 = Graphic / Mature).'),
                        'input_type' => 'select',
                        'default' => '2',
                        'options' => $lsvOptions,
                    ],
                    [
                        'token' => 'ai_policy_rating',
                        'label' => lexicon('label_setting_AiPolicyRating', 'Site R-S-V AI Policy Rating'),
                        'hint' => lexicon('hint_setting_AiPolicyRating', 'Community RPG AI Policy rating (Roleplay–Support–Visuals from rpgairating.org). Gates built-in MOWS AI tools and displays on the site badge even when AI Engine is off.'),
                        'input_type' => 'rsv_select',
                        'default' => '0-0-0',
                    ],
                ],
            ],

            [
                'key' => 'security_mfa',
                'title' => lexicon('heading_settings_SecurityMfa', 'Account Security, Passkeys & MFA'),
                'icon' => 'bi-shield-lock',
                'sort_order' => 15,
                'is_open' => true,
                'badge' => $securityBadge,
                'items' => [
                    [
                        'token' => PasskeyService::CONFIG_ENABLED,
                        'label' => lexicon('label_setting_PasskeysEnabled', 'Enable WebAuthn Passkeys'),
                        'hint' => lexicon('hint_setting_PasskeysEnabled', 'Allow members to register platform biometrics (Touch ID, Face ID, Windows Hello) or hardware keys for passwordless sign-in.'),
                        'input_type' => 'toggle',
                        'default' => '1',
                        'options' => $toggleOptions,
                        'notice' => $demoModeMfaNotice,
                    ],
                    [
                        'token' => TotpMfaService::CONFIG_ENABLED,
                        'label' => lexicon('label_setting_TotpMfaEnabled', 'Enable Authenticator App (TOTP) MFA'),
                        'hint' => lexicon('hint_setting_TotpMfaEnabled', 'Allow members to enrol RFC 6238 authenticator apps (Google Authenticator, Authy, 1Password) with single-use backup codes.'),
                        'input_type' => 'toggle',
                        'default' => '1',
                        'options' => $toggleOptions,
                        'notice' => $demoModeMfaNotice,
                    ],
                    [
                        'token' => TotpMfaService::CONFIG_REQUIRED_ROLES,
                        'label' => lexicon('label_setting_MfaRequiredRoles', 'Roles Requiring Mandatory MFA'),
                        'hint' => lexicon('hint_setting_MfaRequiredRoles', 'Comma-separated Spatie role names required to enrol a Passkey or TOTP app before accessing other pages (unenrolled staff are guided to their Dashboard).').$rolesListHint,
                        'input_type' => 'text',
                        'default' => '',
                        'placeholder' => 'webmaster, senior user',
                        'notice' => $demoModeMfaNotice,
                    ],
                ],
            ],

            // [FUTURE: Track 2 | rpg_simming] Extract this section via ConfigurationSectionProvider.

            [
                'key' => 'mechanics',
                'title' => lexicon('heading_settings_Mechanics', 'RPG Mechanics & Thresholds'),
                'icon' => 'bi-cpu',
                'sort_order' => 20,
                'is_open' => true,
                'items' => [
                    [
                        'token' => 'universe_time_system',
                        'label' => lexicon('label_setting_UniverseTimeSystem', 'Universe Time System'),
                        'hint' => lexicon('hint_setting_UniverseTimeSystem', 'Active chronological engine used to calculate in-universe dates.'),
                        'input_type' => 'select',
                        'default' => '',
                        'options' => $tsOptions,
                    ],
                    [
                        'token' => 'character_limit_enforced',
                        'label' => lexicon('label_setting_CharacterLimitEnforced', 'Enforce Character Limit'),
                        'hint' => lexicon('hint_setting_CharacterLimitEnforced', 'Enable or disable maximum PC/SC persona limits per player.'),
                        'input_type' => 'toggle',
                        'default' => '1',
                        'options' => $toggleOptions,
                    ],
                    [
                        'token' => 'pc_limit',
                        'label' => lexicon('label_setting_PcLimit', 'Primary Character (PC) Limit'),
                        'hint' => lexicon('hint_setting_PcLimit', 'Maximum active Primary Characters per player.'),
                        'input_type' => 'number',
                        'default' => '1',
                    ],
                    [
                        'token' => 'sc_limit',
                        'label' => lexicon('label_setting_ScLimit', 'Secondary Character (SC) Limit'),
                        'hint' => lexicon('hint_setting_ScLimit', 'Maximum active Supporting/Secondary Characters per player.'),
                        'input_type' => 'number',
                        'default' => '3',
                    ],
                    [
                        'token' => 'content_shield_bypass',
                        'label' => lexicon('label_setting_ContentShield', 'Mature Content Shield'),
                        'hint' => lexicon('hint_setting_ContentShield', 'Default L-S-V content shield threshold policy.'),
                        'input_type' => 'select',
                        'default' => 'locked',
                        'options' => [
                            ['value' => 'locked', 'label' => lexicon('opt_Config_ShieldLocked', 'Locked (Require Per-Folio Reveal)')],
                            ['value' => 'user_choice', 'label' => lexicon('opt_Config_ShieldUserChoice', 'Allow Eligible Members to Bypass')],
                        ],
                    ],
                    [
                        'token' => 'draft_autosave_interval',
                        'label' => lexicon('label_setting_DraftAutoSaveInterval', 'Draft Auto-Save Interval (ms)'),
                        'hint' => lexicon('hint_setting_DraftAutoSaveInterval', 'Millisecond interval between automatic folio draft saves.'),
                        'input_type' => 'number',
                        'default' => '30000',
                    ],
                    [
                        'token' => EditLockService::CONFIG_TOKEN_TTL,
                        'label' => lexicon('label_setting_EditLockTtlMinutes', 'Edit Lock Inactivity Timeout (Minutes)'),
                        'hint' => lexicon('hint_setting_EditLockTtlMinutes', 'Minutes of inactivity before an active Folio or Encyclopedia Codex edit lock automatically expires (1–120 minutes).'),
                        'input_type' => 'number',
                        'default' => (string) EditLockService::DEFAULT_TTL_MINUTES,
                    ],
                    [
                        'token' => 'inactivity_threshold_days',
                        'label' => lexicon('label_setting_InactivityThreshold', 'Player Inactivity Threshold (Days)'),
                        'hint' => lexicon('hint_setting_InactivityThreshold', 'Days without login before flagging a player in the Command Centre.'),
                        'input_type' => 'number',
                        'default' => '30',
                    ],
                ],
            ],

            [
                'key' => 'ai',
                'title' => lexicon('heading_settings_AI', 'AI Assistant & Generation Engine'),
                'icon' => 'bi-stars',
                'sort_order' => 30,
                'is_open' => true,
                'badge' => $aiSectionBadge,
                'items' => [
                    [
                        'token' => 'ai_mode',
                        'label' => lexicon('label_setting_AIHosting', 'AI Hosting Environment'),
                        'hint' => lexicon('hint_setting_AIHosting', 'Turn AI completely off, connect a local/self-hosted runtime, or connect an external cloud API provider.'),
                        'input_type' => 'select',
                        'default' => 'off',
                        'options' => [
                            ['value' => 'off', 'label' => lexicon('opt_Config_AiModeOff', 'Disabled (Off)')],
                            ['value' => 'local', 'label' => lexicon('opt_Config_AiModeLocal', 'Local / Self-Hosted')],
                            ['value' => 'cloud', 'label' => lexicon('opt_Config_AiModeCloud', 'External / Cloud API')],
                        ],
                    ],
                    // Local / Self-Hosted Rows
                    [
                        'token' => 'ai_local_driver',
                        'label' => lexicon('label_setting_AILocalDriver', 'Local AI Runtime Preset'),
                        'hint' => lexicon('hint_setting_AILocalDriver', 'Select your self-hosted inference server to pre-fill its default OpenAI-compatible API endpoint.'),
                        'input_type' => 'select',
                        'default' => 'lm_studio',
                        'visible_when' => ['token' => 'ai_mode', 'in' => ['local']],
                        'options' => [
                            ['value' => 'lm_studio', 'label' => lexicon('opt_Config_LocalLmStudio', 'LM Studio (http://127.0.0.1:1234/v1)')],
                            ['value' => 'ollama', 'label' => lexicon('opt_Config_LocalOllama', 'Ollama (http://127.0.0.1:11434/v1)')],
                            ['value' => 'custom', 'label' => lexicon('opt_Config_LocalCustom', 'Custom OpenAI-Compatible Endpoint')],
                        ],
                    ],
                    [
                        'token' => 'ai_local_endpoint',
                        'label' => lexicon('label_setting_AILocalEndpoint', 'Local / Tunnel Endpoint URL'),
                        'hint' => lexicon('hint_setting_AILocalEndpoint', 'Base URL ending in /v1 for LM Studio, Ollama, or your tunneled OpenAI-compatible runtime.'),
                        'input_type' => 'text',
                        'placeholder' => $localEndpointPlaceholder,
                        'visible_when' => ['token' => 'ai_mode', 'in' => ['local']],
                    ],
                    [
                        'token' => 'ai_local_model',
                        'label' => lexicon('label_setting_AILocalModel', 'Local Model Identifier'),
                        'hint' => lexicon('hint_setting_AILocalModel', 'Exact model ID loaded in your local runtime (for example, llama-3-8b-instruct or qwen2.5-14b).'),
                        'input_type' => 'text',
                        'placeholder' => 'llama-3-8b-instruct',
                        'visible_when' => ['token' => 'ai_mode', 'in' => ['local']],
                    ],
                    [
                        'token' => 'ai_local_api_key',
                        'label' => lexicon('label_setting_AILocalApiKey', 'Local Endpoint Bearer Token (Optional)'),
                        'hint' => lexicon('hint_setting_AILocalApiKey', 'Optional bearer token if your self-hosted endpoint or reverse tunnel requires authentication.'),
                        'input_type' => 'secret',
                        'visible_when' => ['token' => 'ai_mode', 'in' => ['local']],
                    ],
                    // External / Cloud API Rows
                    [
                        'token' => 'ai_provider',
                        'label' => lexicon('label_setting_AIProvider', 'External / Cloud AI Provider'),
                        'hint' => lexicon('hint_setting_AIProvider', 'Target cloud API provider used for text and structured generation.'),
                        'input_type' => 'select',
                        'default' => 'gemini',
                        'visible_when' => ['token' => 'ai_mode', 'in' => ['cloud']],
                        'options' => [
                            ['value' => 'gemini', 'label' => 'Google Gemini'],
                            ['value' => 'openai', 'label' => 'OpenAI'],
                            ['value' => 'anthropic', 'label' => 'Anthropic Claude'],
                            ['value' => 'openai-compatible', 'label' => 'OpenAI-Compatible Cloud API'],
                        ],
                    ],
                    [
                        'token' => 'ai_model',
                        'label' => lexicon('label_setting_AIModel', 'Target Cloud AI Model'),
                        'hint' => lexicon('hint_setting_AIModel', 'Model identifier sent to the selected cloud provider (for example, gemini-2.5-pro or gpt-4o).'),
                        'input_type' => 'text',
                        'placeholder' => 'gemini-2.5-pro',
                        'visible_when' => ['token' => 'ai_mode', 'in' => ['cloud']],
                    ],
                    [
                        'token' => 'ai_api_key',
                        'label' => lexicon('label_setting_AI_API_Key', 'Cloud API Key'),
                        'hint' => lexicon('hint_setting_AI_API_Key', 'Stored API credential for external cloud AI requests. Never echoed back to the browser.'),
                        'input_type' => 'secret',
                        'visible_when' => ['token' => 'ai_mode', 'in' => ['cloud']],
                    ],
                ],
            ],

            [
                'key' => 'ai_tools',
                'title' => lexicon('heading_settings_AiTools', 'AI Tool Toggles (R-S-V Policy Governed)'),
                'icon' => 'bi-toggles2',
                'sort_order' => 35,
                'is_open' => true,
                'visible_when' => ['token' => 'ai_mode', 'not_in' => ['off']],
                'badge' => [
                    'label' => sprintf('R%d-S%d-V%d', $rsvLevels['R'], $rsvLevels['S'], $rsvLevels['V']),
                    'variant' => 'info',
                ],
                'items' => $this->buildAiToolItems($aiCore, $rsvLevels, $toggleOptions),
            ],

            [
                'key' => 'notifications',
                'title' => lexicon('heading_settings_Notifications', 'Multi-Channel Notifications & Webhooks'),
                'icon' => 'bi-bell',
                'sort_order' => 40,
                'is_open' => true,
                'items' => [
                    [
                        'token' => 'notifications_discord_enabled',
                        'label' => lexicon('label_setting_EnableDiscord', 'Enable Discord Notifications'),
                        'hint' => lexicon('hint_setting_EnableDiscord', 'Master toggle for outbound Discord webhook dispatches.'),
                        'input_type' => 'toggle',
                        'default' => '0',
                        'options' => $toggleOptions,
                    ],
                    [
                        'token' => 'discord_webhook_chapters',
                        'label' => lexicon('label_setting_DiscordChapters', 'Discord Webhook: Chapters'),
                        'hint' => lexicon('hint_setting_DiscordChapters', 'Webhook URL for published folio/chapter announcements.'),
                        'input_type' => 'text',
                    ],
                    [
                        'token' => 'discord_webhook_news',
                        'label' => lexicon('label_setting_DiscordNews', 'Discord Webhook: News Stories'),
                        'hint' => lexicon('hint_setting_DiscordNews', 'Webhook URL for published bulletin announcements.'),
                        'input_type' => 'text',
                    ],
                    [
                        'token' => 'discord_webhook_alerts',
                        'label' => lexicon('label_setting_DiscordAlerts', 'Discord Webhook: Writer Alerts & Tags'),
                        'hint' => lexicon('hint_setting_DiscordAlerts', 'Webhook URL for turn tags and lock ping alerts.'),
                        'input_type' => 'text',
                    ],
                    [
                        'token' => 'discord_password_recovery_enabled',
                        'label' => lexicon('label_setting_DiscordRecoveryEnabled', 'Enable Discord-Assisted Password Recovery'),
                        'hint' => lexicon('hint_setting_DiscordRecoveryEnabled', 'Allow members to request manual staff password recovery via Discord alerts when email delivery is unavailable.'),
                        'input_type' => 'toggle',
                        'default' => '0',
                        'options' => $toggleOptions,
                    ],
                    [
                        'token' => 'discord_recovery_staff_mention',
                        'label' => lexicon('label_setting_DiscordRecoveryStaffMention', 'Discord Recovery Staff Role Mention'),
                        'hint' => lexicon('hint_setting_DiscordRecoveryStaffMention', 'Fallback Discord Role ping used only when no manage_users staff have a Discord ID saved. Paste a numeric Role ID (auto-formatted) or <@&ROLE_ID>.'),
                        'input_type' => 'text',
                    ],
                    [
                        'token' => 'notifications_email_enabled',
                        'label' => lexicon('label_setting_EnableEmail', 'Enable Email Notifications'),
                        'hint' => lexicon('hint_setting_EnableEmail', 'Master toggle for outbound email notifications.'),
                        'input_type' => 'toggle',
                        'default' => '0',
                        'options' => $toggleOptions,
                    ],
                    [
                        'token' => 'mail_mailer',
                        'label' => lexicon('label_setting_MailMailer', 'Email Transport Driver'),
                        'hint' => lexicon('hint_setting_MailMailer', 'Transport driver used for outbound system emails.'),
                        'input_type' => 'select',
                        'default' => 'smtp',
                        'options' => [
                            ['value' => 'smtp', 'label' => 'SMTP Relay'],
                            ['value' => 'phpmail', 'label' => 'PHP Native mail() (Shared Hosting)'],
                            ['value' => 'log', 'label' => 'Log Only (Testing / Local)'],
                        ],
                    ],
                    [
                        'token' => 'mail_from_name',
                        'label' => lexicon('label_setting_MailFromName', 'Email Sender Name'),
                        'hint' => lexicon('hint_setting_MailFromName', 'Display name on outbound system emails.'),
                        'input_type' => 'text',
                    ],
                    [
                        'token' => 'email_subject_prefix',
                        'label' => lexicon('label_setting_EmailSubjectPrefix', 'Email Subject Line Prefix'),
                        'hint' => lexicon('hint_setting_EmailSubjectPrefix', 'Prefix prepended to outbound notification emails.'),
                        'input_type' => 'text',
                    ],
                    [
                        'token' => 'notifications_pm_enabled',
                        'label' => lexicon('label_setting_EnablePm', 'Enable Automated On-Site PM Alerts'),
                        'hint' => lexicon('hint_setting_EnablePm', 'Dispatch automated correspondence threads on system events.'),
                        'input_type' => 'toggle',
                        'default' => '0',
                        'options' => $toggleOptions,
                    ],
                ],
            ],

            [
                'key' => 'diagnostics',
                'title' => lexicon('heading_settings_Diagnostics', 'Error Diagnostics, Database Health & Pruning'),
                'icon' => 'bi-bug',
                'sort_order' => 50,
                'is_open' => true,
                'items' => [
                    [
                        'token' => 'critical_error_alerts_enabled',
                        'label' => lexicon('label_setting_CriticalErrorAlerts', 'Enable Critical Error Alerts (Discord & Email)'),
                        'hint' => lexicon('hint_setting_CriticalErrorAlerts', 'Send cache-deduplicated Discord and Webmaster email alerts when HTTP 500+ server errors occur (disabled in Demo Mode).'),
                        'input_type' => 'toggle',
                        'default' => '0',
                        'options' => $toggleOptions,
                    ],
                    [
                        'token' => 'client_error_reporting_enabled',
                        'label' => lexicon('label_setting_ClientErrorReporting', 'Enable Browser Client Error Reporting'),
                        'hint' => lexicon('hint_setting_ClientErrorReporting', 'Allow browsers to send rate-limited uncaught JavaScript errors to the Error Log Viewer (max 3 per page load).'),
                        'input_type' => 'toggle',
                        'default' => '0',
                        'options' => $toggleOptions,
                    ],
                    [
                        'token' => 'db_space_cap_mb',
                        'label' => lexicon('label_setting_DbSpaceCapMb', 'Shared-Hosting Database Space Cap (MB)'),
                        'hint' => lexicon('hint_setting_DbSpaceCapMb', 'Soft database size ceiling in megabytes used by the Command Centre health meter (80% warning, 90% critical).'),
                        'input_type' => 'number',
                        'default' => (string) DatabaseHealthService::DEFAULT_CAP_MB,
                    ],
                    [
                        'token' => 'folio_revisions_max_per_folio',
                        'label' => lexicon('label_setting_FolioRevisionsMax', 'Max Retained Revisions per Folio'),
                        'hint' => lexicon('hint_setting_FolioRevisionsMax', 'Maximum revision snapshots kept per Folio during daily pruning (0 disables pruning).'),
                        'input_type' => 'number',
                        'default' => (string) DatabaseHealthService::DEFAULT_FOLIO_REVISIONS_MAX,
                    ],
                    [
                        'token' => 'agent_conversations_retention_days',
                        'label' => lexicon('label_setting_AgentConversationsRetentionDays', 'AI Conversation Retention (Days)'),
                        'hint' => lexicon('hint_setting_AgentConversationsRetentionDays', 'Days to retain stored AI conversation logs and messages before daily pruning (0 disables pruning).'),
                        'input_type' => 'number',
                        'default' => (string) DatabaseHealthService::DEFAULT_AGENT_CONVERSATIONS_DAYS,
                    ],
                ],
            ],

            [
                'key' => 'media_storage',
                'title' => lexicon('heading_settings_MediaStorage', 'Native Media Storage & Image Lock (Module 8)'),
                'icon' => 'bi-hdd-network',
                'sort_order' => 45,
                'is_open' => true,
                'items' => [
                    [
                        'token' => 'media_storage_driver',
                        'label' => lexicon('label_setting_MediaStorageDriver', 'Media Storage Driver'),
                        'hint' => lexicon('hint_setting_MediaStorageDriver', 'Store uploaded media locally on this host or offload to an S3-compatible bucket (AWS S3, Cloudflare R2, Backblaze B2).'),
                        'input_type' => 'select',
                        'default' => MediaStorageService::DRIVER_LOCAL,
                        'options' => [
                            ['value' => MediaStorageService::DRIVER_LOCAL, 'label' => lexicon('opt_Config_MediaLocal', 'Local Shared Hosting (/public/images + private)')],
                            ['value' => MediaStorageService::DRIVER_S3, 'label' => lexicon('opt_Config_MediaS3', 'S3-Compatible Object Storage (S3 / R2 / B2)')],
                        ],
                    ],
                    [
                        'token' => 'media_local_quota_mb',
                        'label' => lexicon('label_setting_MediaLocalQuotaMb', 'Local Media Storage Quota (MB)'),
                        'hint' => lexicon('hint_setting_MediaLocalQuotaMb', 'Soft disk space ceiling in megabytes tracked by the Command Centre quota gauge (80% warning, 90% critical).'),
                        'input_type' => 'number',
                        'default' => (string) MediaStorageService::DEFAULT_LOCAL_QUOTA_MB,
                    ],
                    [
                        'token' => 'media_s3_key',
                        'label' => lexicon('label_setting_MediaS3Key', 'S3 Access Key ID'),
                        'hint' => lexicon('hint_setting_MediaS3Key', 'Access key ID for your S3, Cloudflare R2, or Backblaze B2 bucket.'),
                        'input_type' => 'text',
                        'visible_when' => ['token' => 'media_storage_driver', 'in' => [MediaStorageService::DRIVER_S3]],
                    ],
                    [
                        'token' => 'media_s3_secret',
                        'label' => lexicon('label_setting_MediaS3Secret', 'S3 Secret Access Key'),
                        'hint' => lexicon('hint_setting_MediaS3Secret', 'Encrypted at rest via Laravel Crypt and never echoed back to the browser.'),
                        'input_type' => 'secret',
                        'visible_when' => ['token' => 'media_storage_driver', 'in' => [MediaStorageService::DRIVER_S3]],
                    ],
                    [
                        'token' => 'media_s3_region',
                        'label' => lexicon('label_setting_MediaS3Region', 'S3 Region'),
                        'hint' => lexicon('hint_setting_MediaS3Region', 'Region identifier (e.g. eu-west-2, us-east-1, or auto for Cloudflare R2).'),
                        'input_type' => 'text',
                        'default' => 'auto',
                        'visible_when' => ['token' => 'media_storage_driver', 'in' => [MediaStorageService::DRIVER_S3]],
                    ],
                    [
                        'token' => 'media_s3_bucket',
                        'label' => lexicon('label_setting_MediaS3Bucket', 'S3 Bucket Name'),
                        'hint' => lexicon('hint_setting_MediaS3Bucket', 'Target object storage bucket name.'),
                        'input_type' => 'text',
                        'visible_when' => ['token' => 'media_storage_driver', 'in' => [MediaStorageService::DRIVER_S3]],
                    ],
                    [
                        'token' => 'media_s3_endpoint',
                        'label' => lexicon('label_setting_MediaS3Endpoint', 'Custom S3 Endpoint URL (R2 / B2 / MinIO)'),
                        'hint' => lexicon('hint_setting_MediaS3Endpoint', 'Optional custom endpoint URL required for Cloudflare R2, Backblaze B2, or self-hosted S3.'),
                        'input_type' => 'text',
                        'visible_when' => ['token' => 'media_storage_driver', 'in' => [MediaStorageService::DRIVER_S3]],
                    ],
                    [
                        'token' => 'media_s3_url',
                        'label' => lexicon('label_setting_MediaS3PublicUrl', 'Public CDN / Bucket Base URL'),
                        'hint' => lexicon('hint_setting_MediaS3PublicUrl', 'Optional public CDN domain used for non-private media URLs.'),
                        'input_type' => 'text',
                        'visible_when' => ['token' => 'media_storage_driver', 'in' => [MediaStorageService::DRIVER_S3]],
                    ],
                    [
                        'token' => 'media_s3_use_path_style',
                        'label' => lexicon('label_setting_MediaS3PathStyle', 'Use Path-Style S3 Endpoints'),
                        'hint' => lexicon('hint_setting_MediaS3PathStyle', 'Enable for S3-compatible providers that require path-style bucket URLs.'),
                        'input_type' => 'toggle',
                        'default' => '0',
                        'options' => $toggleOptions,
                        'visible_when' => ['token' => 'media_storage_driver', 'in' => [MediaStorageService::DRIVER_S3]],
                    ],
                ],
            ],
        ];

        // [FUTURE: Track 2 | PackBridgeService] Merge ConfigurationSectionProvider sections and AiToolToggleProvider toggles here.

        usort($sections, static fn (array $a, array $b): int => ((int) ($a['sort_order'] ?? 100)) <=> ((int) ($b['sort_order'] ?? 100)));

        // Hydrate computed display values, visibility flags, and modal edit payloads
        return array_map(function (array $section) use ($settings, $notConfiguredText): array {
            $section['is_visible'] = $this->evaluateVisibilityCondition($section['visible_when'] ?? null, $settings);

            $section['items'] = array_map(function (array $item) use ($settings, $notConfiguredText): array {
                $token = (string) $item['token'];
                $inputType = (string) ($item['input_type'] ?? 'text');
                $defaultVal = (string) ($item['default'] ?? '');
                $rawVal = array_key_exists($token, $settings) && $settings[$token] !== null
                    ? (string) $settings[$token]
                    : '';
                $effectiveVal = $rawVal !== '' ? $rawVal : $defaultVal;

                $displayVal = $effectiveVal !== '' ? $effectiveVal : $notConfiguredText;
                $displayVariant = null;

                if ($inputType === 'secret') {
                    $hasSecret = $rawVal !== '';
                    $displayVal = $hasSecret ? '••••••••'.substr($rawVal, -4) : $notConfiguredText;
                    $item['has_stored_secret'] = $hasSecret;
                    $item['modal_value'] = '';
                } else {
                    $item['has_stored_secret'] = false;
                    $item['modal_value'] = $effectiveVal;

                    if (! empty($item['options']) && is_array($item['options'])) {
                        foreach ($item['options'] as $opt) {
                            if ((string) ($opt['value'] ?? '') === $effectiveVal) {
                                $displayVal = (string) ($opt['label'] ?? $effectiveVal);
                                break;
                            }
                        }
                    }

                    if ($inputType === 'toggle') {
                        $isOn = in_array(strtolower($effectiveVal), ['1', 'true', 'yes', 'enabled', 'on'], true);
                        if ($token === 'registration_locked') {
                            $displayVal = $isOn
                                ? lexicon('label_Config_RegistrationLocked', 'Locked')
                                : lexicon('label_Config_RegistrationOpen', 'Open');
                            $displayVariant = $isOn ? 'danger' : 'success';
                        } else {
                            $displayVal = $isOn
                                ? lexicon('label_common_Enabled', 'Enabled')
                                : lexicon('label_common_Disabled', 'Disabled');
                            $displayVariant = $isOn ? 'success' : 'muted';
                        }
                    } elseif ($inputType === 'rsv_select') {
                        $displayVal = 'R-S-V '.($effectiveVal !== '' ? $effectiveVal : '0-0-0');
                        $displayVariant = 'info';
                    }
                }

                $item['raw_value'] = $rawVal;
                $item['effective_value'] = $effectiveVal;
                $item['display_value'] = $displayVal;
                $item['display_variant'] = $displayVariant;
                $item['is_empty'] = $inputType === 'secret' ? ! $item['has_stored_secret'] : ($effectiveVal === '');
                $item['is_visible'] = $this->evaluateVisibilityCondition($item['visible_when'] ?? null, $settings);
                $item['locked'] = (bool) ($item['locked'] ?? false);

                return $item;
            }, $section['items'] ?? []);

            return $section;
        }, $sections);
    }

    /**
     * Retrieve sorted lowercase Spatie role names configured on the `web` guard.
     *
     * @return list<string>
     */
    protected function availableWebRoles(): array
    {
        try {
            return Role::query()
                ->where('guard_name', 'web')
                ->orderBy('name')
                ->pluck('name')
                ->map(static fn (mixed $name): string => strtolower(trim((string) $name)))
                ->filter(static fn (string $name): bool => $name !== '')
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Convert AiCore's registered AI tools into declarative configuration rows with R-S-V lock metadata.
     *
     * @param  array{R: int, S: int, V: int}  $rsvLevels
     * @param  array<int, array{value: string, label: string}>  $toggleOptions
     * @return array<int, array<string, mixed>>
     */
    protected function buildAiToolItems(AiCore $aiCore, array $rsvLevels, array $toggleOptions): array
    {
        $items = [];

        foreach ($aiCore->getRegisteredAiTools() as $tool) {
            $pillar = (string) $tool['rsv_pillar'];
            $minTier = (int) $tool['min_rsv_tier'];
            $isPermitted = ($rsvLevels[$pillar] ?? 0) >= $minTier;

            $items[] = [
                'token' => $tool['token'],
                'label' => $tool['label'],
                'hint' => $tool['hint'],
                'input_type' => 'toggle',
                'default' => (string) ($tool['default'] ?? '1'),
                'options' => $toggleOptions,
                'rsv_requirement' => "{$pillar}{$minTier}+",
                'modality' => (string) ($tool['modality'] ?? 'text'),
                'locked' => ! $isPermitted,
                'locked_badge' => ! $isPermitted
                    ? lexicon('badge_Config_LockedByRsv', 'Locked by R-S-V')." ({$pillar}{$minTier}+)"
                    : null,
            ];
        }

        return $items;
    }

    /**
     * Determine whether Local / Self-Hosted AI connection settings exist in the database.
     *
     * @param  array<string, mixed>  $settings
     */
    protected function hasLocalAiConfigured(array $settings): bool
    {
        return trim((string) ($settings['ai_local_endpoint'] ?? '')) !== ''
            || trim((string) ($settings['ai_local_model'] ?? '')) !== '';
    }

    /**
     * Determine whether External / Cloud API credentials exist in the database.
     *
     * @param  array<string, mixed>  $settings
     */
    protected function hasCloudAiConfigured(array $settings): bool
    {
        return trim((string) ($settings['ai_api_key'] ?? '')) !== '';
    }

    /**
     * Resolve which saved AI hosting mode ('local' or 'cloud') should be auto-restored
     * when R-S-V transitions from 0-0-0 to a non-zero rating, or null if neither is configured.
     *
     * @param  array<string, mixed>  $settings
     */
    protected function resolveSavedAiHostingMode(array $settings): ?string
    {
        $hasLocal = $this->hasLocalAiConfigured($settings);
        $hasCloud = $this->hasCloudAiConfigured($settings);

        if (! $hasLocal && ! $hasCloud) {
            return null;
        }

        $lastActive = strtolower(trim((string) ($settings['ai_last_active_mode'] ?? '')));
        if ($lastActive === 'local' && $hasLocal) {
            return 'local';
        }
        if ($lastActive === 'cloud' && $hasCloud) {
            return 'cloud';
        }

        return $hasLocal ? 'local' : 'cloud';
    }

    /**
     * Evaluate a declarative `visible_when` rule against the current settings array.
     *
     * @param  array<string, mixed>|null  $rule
     * @param  array<string, mixed>  $settings
     */
    protected function evaluateVisibilityCondition(?array $rule, array $settings): bool
    {
        if (empty($rule) || empty($rule['token'])) {
            return true;
        }

        $targetToken = (string) $rule['token'];
        $currentVal = strtolower(trim((string) ($settings[$targetToken] ?? '')));

        if ($targetToken === 'ai_mode') {
            $currentVal = $this->normaliseAiMode($currentVal);
        }

        if (isset($rule['in']) && is_array($rule['in'])) {
            return in_array($currentVal, array_map('strtolower', $rule['in']), true);
        }

        if (isset($rule['not_in']) && is_array($rule['not_in'])) {
            return ! in_array($currentVal, array_map('strtolower', $rule['not_in']), true);
        }

        return true;
    }

    /**
     * Normalise an ai_mode value strictly onto 'off', 'local', or 'cloud'.
     */
    protected function normaliseAiMode(string $mode): string
    {
        $clean = strtolower(trim($mode));

        return in_array($clean, ['off', 'local', 'cloud'], true) ? $clean : 'off';
    }

    /**
     * Parse an R-S-V rating string ('R-S-V') into clamped 0..3 pillar integers.
     *
     * @return array{R: int, S: int, V: int}
     */
    protected function parseRsvLevels(string $raw): array
    {
        if (preg_match('/^(\d+)-(\d+)-(\d+)$/', trim($raw), $matches)) {
            return [
                'R' => max(0, min(3, (int) $matches[1])),
                'S' => max(0, min(3, (int) $matches[2])),
                'V' => max(0, min(3, (int) $matches[3])),
            ];
        }

        return ['R' => 0, 'S' => 0, 'V' => 0];
    }
}
