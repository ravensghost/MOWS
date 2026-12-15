<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\MowsNotificationMail;
use App\Models\ChronologicalEngine;
use App\Models\Configuration;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

/**
 * Manages Global Configurations, system governance settings, and mail transport
 * diagnostics in the Command Centre.
 */
class ConfigurationController extends Controller
{
    public function index(): View
    {
        $this->authoriseAccess(
            ['manage_configurations', 'manage_settings', 'access_admin', 'access-admin'],
            'msg_Configurations_Unauthorised',
            'Unauthorised access to Global Configurations.'
        );

        $systemBook = $this->loadSystemBook('/admin/configurations');

        $globalSettings = Configuration::all()->pluck('configuration_payload', 'configuration_token')->toArray();
        if (! isset($globalSettings['mail_mailer'])) {
            $globalSettings['mail_mailer'] = 'smtp';
        }

        $timeSystems = ChronologicalEngine::all();
        $customLanguages = Configuration::where('configuration_token', 'like', 'lexicon_label_%')
            ->get()
            ->mapWithKeys(function (Configuration $setting): array {
                $code = str_replace('lexicon_label_', '', $setting->configuration_token);

                return [$code => $setting->configuration_payload];
            })
            ->toArray();

        return view('admin.configurations', [
            'settings' => $globalSettings,
            'systemBook' => $systemBook,
            'timeSystems' => $timeSystems,
            'customLanguages' => $customLanguages,
        ]);
    }

    public function update(Request $request, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_configurations', 'manage_settings', 'access_admin', 'access-admin'],
            'msg_Configurations_Unauthorised',
            'Unauthorised access to Global Configurations.'
        );

        $settings = $request->input('settings', []);

        if ($request->filled('configuration_token') && $request->has('configuration_payload')) {
            $settings = [
                (string) $request->input('configuration_token') => $request->input('configuration_payload'),
            ];
        } elseif (empty($settings) && ! $request->has('settings')) {
            $settings = $request->except(['_token', '_method']);
        }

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

        if (array_key_exists('antibot_min_seconds', $settings)) {
            $settings['antibot_min_seconds'] = (string) max(1, min(30, (int) $settings['antibot_min_seconds']));
        }

        if (array_key_exists('discord_password_recovery_enabled', $settings)) {
            $rawToggle = strtolower(trim((string) $settings['discord_password_recovery_enabled']));
            $settings['discord_password_recovery_enabled'] = in_array($rawToggle, ['1', 'true', 'yes', 'enabled', 'on'], true)
                ? '1'
                : '0';
        }

        foreach (['critical_error_alerts_enabled', 'client_error_reporting_enabled'] as $diagToggle) {
            if (array_key_exists($diagToggle, $settings)) {
                $rawToggle = strtolower(trim((string) $settings[$diagToggle]));
                $settings[$diagToggle] = in_array($rawToggle, ['1', 'true', 'yes', 'enabled', 'on'], true)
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
                    ['configuration_payload' => is_array($value) ? json_encode($value) : $value]
                );
            }
        });

        $this->forgetCaches([
            'global_lexicon_setting',
            'global_settings',
            'active_time_system',
            'mows_lexicon',
            'lexicon_codex',
        ]);

        $updatedKeys = array_keys($updatedConfigurations);
        if (! empty($updatedKeys)) {
            $auditLogService->record(
                $request->user(),
                'configuration.updated',
                null,
                'Updated global configuration keys: ' . implode(', ', $updatedKeys) . '.'
            );
        }

        $message = $autoPromotedAge
            ? lexicon(
                'msg_Configurations_UpdatedAgeAuto18',
                'Global configurations updated. Minimum Joining Age was automatically set to 18+ and locked while an L-S-V ceiling is at level 3.'
            )
            : lexicon('msg_Configurations_Updated', 'Global configurations updated successfully.');

        return $this->jsonSuccess($message, $updatedConfigurations);
    }

    /**
     * Dispatch a diagnostic test email using the configured mail driver to verify
     * SMTP, PHP mail(), or log transport settings from Global Configurations.
     */
    public function sendTestEmail(Request $request, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_configurations', 'manage_settings', 'access_admin', 'access-admin'],
            'msg_Configurations_Unauthorised',
            'Unauthorised access to Global Configurations.'
        );

        $validated = $request->validate([
            'test_email' => ['nullable', 'email', 'max:255'],
        ]);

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
        $subject = trim($prefix . ' ' . lexicon('email_Configurations_TestSubject', 'Diagnostic Test Email'));

        try {
            Mail::mailer($mailer)->to($recipient)->send(new MowsNotificationMail(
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
                lexicon('msg_Configurations_TestEmailFailed', 'Test email failed: ') . $e->getMessage(),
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
}