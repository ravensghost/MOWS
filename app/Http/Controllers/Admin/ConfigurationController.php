<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChronologicalEngine;
use App\Models\Configuration;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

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

        if (empty($settings) && ! $request->has('settings')) {
            $settings = $request->except(['_token', '_method']);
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

        return $this->jsonSuccess(
            lexicon('msg_Configurations_Updated', 'Global configurations updated successfully.'),
            $updatedConfigurations
        );
    }
}