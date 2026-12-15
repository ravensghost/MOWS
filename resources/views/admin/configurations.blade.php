{{-- resources/views/admin/configurations.blade.php --}}
@extends('layouts.app')

@php
    $langOptions = ['auto' => lexicon('label_setting_OptLangAuto', 'Auto-Detect (Browser Default)')];
    foreach ($customLanguages ?? [] as $code => $displayName) {
        $langOptions[$code] = $displayName . ' (' . lexicon('label_setting_CustomLexicon', 'Custom Lexicon') . ')';
    }

    $tsOptions = ['' => lexicon('label_setting_OptRealWorldDefault', 'Real World (Default)')];
    foreach ($timeSystems ?? [] as $system) {
        $tsOptions[$system->id] = $system->engine_title;
    }

    $notConfiguredText = lexicon('msg_setting_NotConfigured', 'Not Configured');

    $settingsCatalog = [
        'general' => [
            'title' => lexicon('heading_settings_General', 'General & Lore Governance'),
            'icon' => 'bi-sliders',
            'items' => [
                ['token' => 'game_setting', 'label' => lexicon('label_setting_GameSetting', 'Game Setting / Franchise'), 'hint' => lexicon('hint_setting_GameSetting', 'Primary universe or franchise name used across the portal and AI prompts.')],
                ['token' => 'lore_context', 'label' => lexicon('label_setting_LoreContext', 'Lore & Era Context'), 'hint' => lexicon('hint_setting_LoreContext', 'Canonical era, year, or campaign summary injected into lore-aware tools.')],
                ['token' => 'approval_review_mode', 'label' => lexicon('label_settings_ApprovalReviewMode', 'Application Review Mode'), 'hint' => lexicon('hint_settings_ApprovalReviewMode', 'Direct admin approval or council voting evaluation mode.')],
                ['token' => 'rejection_protocol', 'label' => lexicon('label_settings_RejectionProtocol', 'Rejection Protocol'), 'hint' => lexicon('hint_settings_RejectionProtocol', 'Default handling when a candidate petition is rejected.')],
                ['token' => 'global_lexicon_setting', 'label' => lexicon('label_settings_GlobalLanguage', 'Global Site Language'), 'hint' => lexicon('hint_settings_GlobalLanguage', 'Default semantic locale applied when browser auto-detect is overridden.')],
                ['token' => 'theme_governance', 'label' => lexicon('label_setting_ThemeGovernance', 'Theme & Skin Governance'), 'hint' => lexicon('hint_setting_ThemeGovernance', 'Allow user skin selection or enforce the global default thematic binding.')],
                ['token' => 'minimum_joining_age', 'label' => lexicon('label_setting_MinimumJoiningAge', 'Minimum Joining Age'), 'hint' => lexicon('hint_setting_MinimumJoiningAge', 'Statutory minimum age required for new registrations and candidate petitions (13+ hard floor, 16+, or 18+).')],
                ['token' => 'rating_language_max', 'label' => lexicon('label_setting_RatingLanguageMax', 'Site L-S-V: Language Ceiling'), 'hint' => lexicon('hint_setting_RatingLanguageMax', 'Maximum permitted Language maturity tier across the community (0 = Clean to 3 = Mature / Explicit).')],
                ['token' => 'rating_sex_max', 'label' => lexicon('label_setting_RatingSexMax', 'Site L-S-V: Romance / Sexual Ceiling'), 'hint' => lexicon('hint_setting_RatingSexMax', 'Maximum permitted Romance / Sexual content tier across the community (0 = None to 3 = Mature / Explicit).')],
                ['token' => 'rating_violence_max', 'label' => lexicon('label_setting_RatingViolenceMax', 'Site L-S-V: Violence Ceiling'), 'hint' => lexicon('hint_setting_RatingViolenceMax', 'Maximum permitted Violence maturity tier across the community (0 = Minimal to 3 = Graphic / Mature).')],
                ['token' => 'ai_policy_rating', 'label' => lexicon('label_setting_AiPolicyRating', 'Site R-S-V AI Policy Rating'), 'hint' => lexicon('hint_setting_AiPolicyRating', 'Community RPG AI Policy rating code in #-#-# format (0-0-0 = No AI through 3-3-3).')],
            ],
        ],
        'mechanics' => [
            'title' => lexicon('heading_settings_Mechanics', 'RPG Mechanics & Thresholds'),
            'icon' => 'bi-cpu',
            'items' => [
                ['token' => 'universe_time_system', 'label' => lexicon('label_setting_UniverseTimeSystem', 'Universe Time System'), 'hint' => lexicon('hint_setting_UniverseTimeSystem', 'Active chronological engine used to calculate in-universe dates.')],
                ['token' => 'character_limit_enforced', 'label' => lexicon('label_setting_CharacterLimitEnforced', 'Enforce Character Limit'), 'hint' => lexicon('hint_setting_CharacterLimitEnforced', 'Enable or disable maximum PC/SC persona limits per player.')],
                ['token' => 'pc_limit', 'label' => lexicon('label_setting_PcLimit', 'Primary Character (PC) Limit'), 'hint' => lexicon('hint_setting_PcLimit', 'Maximum active Primary Characters per player.')],
                ['token' => 'sc_limit', 'label' => lexicon('label_setting_ScLimit', 'Secondary Character (SC) Limit'), 'hint' => lexicon('hint_setting_ScLimit', 'Maximum active Supporting/Secondary Characters per player.')],
                ['token' => 'content_shield_bypass', 'label' => lexicon('label_setting_ContentShield', 'Mature Content Shield'), 'hint' => lexicon('hint_setting_ContentShield', 'Default L-S-V content shield threshold policy.')],
                ['token' => 'draft_autosave_interval', 'label' => lexicon('label_setting_DraftAutoSaveInterval', 'Draft Auto-Save Interval (ms)'), 'hint' => lexicon('hint_setting_DraftAutoSaveInterval', 'Millisecond interval between automatic folio draft saves.')],
                ['token' => 'inactivity_threshold_days', 'label' => lexicon('label_setting_InactivityThreshold', 'Player Inactivity Threshold (Days)'), 'hint' => lexicon('hint_setting_InactivityThreshold', 'Days without login before flagging a player in the Command Centre.')],
            ],
        ],
        'ai' => [
            'title' => lexicon('heading_settings_AI', 'AI Assistant & Generation Engine'),
            'icon' => 'bi-stars',
            'items' => [
                ['token' => 'ai_mode', 'label' => lexicon('label_setting_AIHosting', 'AI Hosting Environment'), 'hint' => lexicon('hint_setting_AIHosting', 'Choose between Cloud API provider or self-hosted Local LLM endpoint.')],
                ['token' => 'ai_provider', 'label' => lexicon('label_setting_AIProvider', 'Cloud AI Provider'), 'hint' => lexicon('hint_setting_AIProvider', 'Target provider (e.g., gemini, openai, anthropic, ollama).')],
                ['token' => 'ai_model', 'label' => lexicon('label_setting_AIModel', 'Target AI Model'), 'hint' => lexicon('hint_setting_AIModel', 'Model identifier used for proofreading and lore generation.')],
                ['token' => 'ai_api_key', 'label' => lexicon('label_setting_AI_API_Key', 'API Key'), 'hint' => lexicon('hint_setting_AI_API_Key', 'Encrypted API credential for cloud AI requests.')],
            ],
        ],
        'notifications' => [
            'title' => lexicon('heading_settings_Notifications', 'Multi-Channel Notifications & Webhooks'),
            'icon' => 'bi-bell',
            'items' => [
                ['token' => 'notifications_discord_enabled', 'label' => lexicon('label_setting_EnableDiscord', 'Enable Discord Notifications'), 'hint' => lexicon('hint_setting_EnableDiscord', 'Master toggle for outbound Discord webhook dispatches.')],
                ['token' => 'discord_webhook_chapters', 'label' => lexicon('label_setting_DiscordChapters', 'Discord Webhook: Chapters'), 'hint' => lexicon('hint_setting_DiscordChapters', 'Webhook URL for published folio/chapter announcements.')],
                ['token' => 'discord_webhook_news', 'label' => lexicon('label_setting_DiscordNews', 'Discord Webhook: News Stories'), 'hint' => lexicon('hint_setting_DiscordNews', 'Webhook URL for published bulletin announcements.')],
                ['token' => 'discord_webhook_alerts', 'label' => lexicon('label_setting_DiscordAlerts', 'Discord Webhook: Writer Alerts & Tags'), 'hint' => lexicon('hint_setting_DiscordAlerts', 'Webhook URL for turn tags and lock ping alerts.')],
                ['token' => 'discord_password_recovery_enabled', 'label' => lexicon('label_setting_DiscordRecoveryEnabled', 'Enable Discord-Assisted Password Recovery'), 'hint' => lexicon('hint_setting_DiscordRecoveryEnabled', 'Allow members to request manual staff password recovery via Discord alerts when email delivery is unavailable.')],
                [
                    'token' => 'discord_recovery_staff_mention',
                    'label' => lexicon('label_setting_DiscordRecoveryStaffMention', 'Discord Recovery Staff Role Mention'),
                    'hint' => lexicon('hint_setting_DiscordRecoveryStaffMention', 'Fallback Discord Role ping used only when no manage_users staff have a Discord ID saved. Paste a numeric Role ID (auto-formatted) or <@&ROLE_ID>.'),
                ],
                ['token' => 'notifications_email_enabled', 'label' => lexicon('label_setting_EnableEmail', 'Enable Email Notifications'), 'hint' => lexicon('hint_setting_EnableEmail', 'Master toggle for outbound email notifications.')],
                ['token' => 'mail_mailer', 'label' => lexicon('label_setting_MailMailer', 'Email Transport Driver'), 'hint' => lexicon('hint_setting_MailMailer', 'Transport driver (smtp, mail, sendmail, log).')],
                ['token' => 'mail_from_name', 'label' => lexicon('label_setting_MailFromName', 'Email Sender Name'), 'hint' => lexicon('hint_setting_MailFromName', 'Display name on outbound system emails.')],
                ['token' => 'email_subject_prefix', 'label' => lexicon('label_setting_EmailSubjectPrefix', 'Email Subject Line Prefix'), 'hint' => lexicon('hint_setting_EmailSubjectPrefix', 'Prefix prepended to outbound notification emails.')],
                ['token' => 'notifications_pm_enabled', 'label' => lexicon('label_setting_EnablePm', 'Enable Automated On-Site PM Alerts'), 'hint' => lexicon('hint_setting_EnablePm', 'Dispatch automated correspondence threads on system events.')],
            ],
        ],
        'diagnostics' => [
            'title' => lexicon('heading_settings_Diagnostics', 'Error Diagnostics & Telemetry'),
            'icon' => 'bi-bug',
            'items' => [
                [
                    'token' => 'critical_error_alerts_enabled',
                    'label' => lexicon('label_setting_CriticalErrorAlerts', 'Enable Critical Error Alerts (Discord & Email)'),
                    'hint' => lexicon('hint_setting_CriticalErrorAlerts', 'Send cache-deduplicated Discord and Webmaster email alerts when HTTP 500+ server errors occur (disabled in Demo Mode).'),
                ],
                [
                    'token' => 'client_error_reporting_enabled',
                    'label' => lexicon('label_setting_ClientErrorReporting', 'Enable Browser Client Error Reporting'),
                    'hint' => lexicon('hint_setting_ClientErrorReporting', 'Allow browsers to send rate-limited uncaught JavaScript errors to the Error Log Viewer (max 3 per page load).'),
                ],
            ],
        ],
    ];
@endphp

@section('title', lexicon('admin_label_Configurations', 'Global Configurations'))

@section('content')
<div class="flex flex-col gap-lg"
    x-data="configurationManager('{{ addslashes($settings['ai_mode'] ?? 'cloud') }}', '{{ addslashes($settings['mail_mailer'] ?? 'smtp') }}')"
    @ajax-success.window="refreshDOM()"
    x-ref="configurationsWrapper">

    <x-grid-wrapper :book="$systemBook">
        <x-slot:top>
            {{-- Page Header --}}
            <x-page-header :title="lexicon('admin_label_Configurations', 'Global Settings & Chronological Engines')"
                :subtitle="lexicon('desc_admin_settings', 'Configure system-wide governance, AI integration, multi-channel webhooks, and in-universe time engines.')"
                icon="bi-gear-wide-connected">
                <x-slot:actions>
                    <x-metadata type="search"
                        name="config_search"
                        :bare="true"
                        xModel="searchQuery"
                        :placeholder="lexicon('placeholder_settings_Search', 'Search settings by token or label...')"
                        :tooltip="lexicon('tooltip_settings_Search', 'Filter configuration tokens and labels')" />

                    @can('manage_configurations')
                        <x-button type="button"
                            variant="primary"
                            size="sm"
                            icon="bi-clock-history"
                            :tooltip="lexicon('tooltip_ts_CreateEngine', 'Create a new in-universe chronological engine')"
                            @click="openModal('create', {}, 'engine')">
                            + {{ lexicon('btn_ts_NewEngine', 'New Time Engine') }}
                        </x-button>
                    @endcan
                </x-slot:actions>
            </x-page-header>
        </x-slot:top>

        <x-slot:middle>
            <div class="flex flex-col gap-lg">
                @php
                    $siteLsv = sprintf(
                        '%d-%d-%d',
                        max(0, min(3, (int) ($settings['rating_language_max'] ?? 2))),
                        max(0, min(3, (int) ($settings['rating_sex_max'] ?? 1))),
                        max(0, min(3, (int) ($settings['rating_violence_max'] ?? 2)))
                    );
                    $siteRsv = trim((string) ($settings['ai_policy_rating'] ?? '0-0-0')) ?: '0-0-0';
                    $minAge = (int) ($settings['minimum_joining_age'] ?? 13);
                    $hasHighMaturityLsv = max(
                        (int) ($settings['rating_language_max'] ?? 2),
                        (int) ($settings['rating_sex_max'] ?? 1),
                        (int) ($settings['rating_violence_max'] ?? 2)
                    ) >= 3;
                @endphp

                {{-- Active Site Governance Rating Badges --}}
                <div class="bg-panel-sub border-panel border-rounded p-3 flex flex-row flex-wrap items-center justify-between gap-sm">
                    <span class="text-xs font-bold text-muted uppercase text-wider">
                        {{ lexicon('label_Config_ActiveSiteRatings', 'Active Site Governance Ratings') }}
                    </span>
                    <div class="flex flex-row flex-wrap items-center gap-xs">
                        <a href="https://rpgrating.com/" target="_blank" rel="noopener noreferrer" class="no-underline">
                            <x-badge type="pill" variant="info" icon="bi-shield-check"
                                :tooltip="lexicon('tooltip_Config_SiteLsvBadge', 'Site-wide L-S-V content rating ceiling (opens official rating definitions)')">
                                L-S-V {{ $siteLsv }}
                            </x-badge>
                        </a>
                        <a href="https://rpgairating.com/" target="_blank" rel="noopener noreferrer" class="no-underline">
                            <x-badge type="ai-rating" :rating="'R-S-V ' . $siteRsv" icon="bi-cpu"
                                :tooltip="lexicon('tooltip_Config_SiteRsvBadge', 'Site-wide R-S-V AI policy rating (opens official rating definitions)')">
                                R-S-V {{ $siteRsv }}
                            </x-badge>
                        </a>
                    </div>
                </div>

                @if($minAge < 18 || $hasHighMaturityLsv)
                    <x-alert :type="$minAge < 18 && $hasHighMaturityLsv ? 'danger' : 'warning'"
                        icon="bi-shield-exclamation"
                        :title="lexicon('label_Config_StatutoryNotice', 'Statutory Compliance Note')">
                        {{ lexicon(
                            'msg_Config_LsvLegalGuidance',
                            'If your community enables adult or high-maturity L-S-V content tiers (level 3), ensure Minimum Joining Age is set to 18+ to align with international online safety, child privacy, and age-assurance regulations — including the UK Online Safety Act, US federal (COPPA) and state-level age-verification laws, the EU Digital Services Act (DSA) & GDPR, Australia\'s Online Safety Act, and other applicable regional requirements.'
                        ) }}
                    </x-alert>
                @endif

                {{-- Configuration Groups --}}
                @foreach($settingsCatalog as $groupKey => $group)
                    <x-tab type="accordion"
                        :title="$group['title']"
                        :icon="$group['icon']"
                        :isOpen="true">
                        <x-table type="admin"
                            :headers="[
                                lexicon('col_settings_Parameter', 'Configuration Parameter'),
                                lexicon('col_settings_CurrentValue', 'Current Payload'),
                                lexicon('col_common_Actions', 'Actions')
                            ]">
                            @foreach($group['items'] as $item)
                                @php
                                    $token = $item['token'];
                                    $rawVal = $settings[$token] ?? '';
                                    $displayVal = $rawVal !== '' && $rawVal !== null ? $rawVal : $notConfiguredText;
                                    if ($token === 'ai_api_key' && !empty($rawVal)) {
                                        $displayVal = '••••••••' . substr((string) $rawVal, -4);
                                    } elseif ($token === 'universe_time_system') {
                                        $displayVal = $tsOptions[$rawVal] ?? $notConfiguredText;
                                    } elseif ($token === 'global_lexicon_setting') {
                                        $displayVal = $langOptions[$rawVal] ?? $rawVal ?: $notConfiguredText;
                                    }
                                @endphp
                                <x-table type="config"
                                    :label="$item['label']"
                                    :hint="$item['hint']"
                                    :tooltip="$token"
                                    data-search-item
                                    data-config-item
                                    data-id="{{ $token }}"
                                    data-configuration_token="{{ $token }}"
                                    data-label="{{ $item['label'] }}"
                                    x-show="isItemVisible('{{ $token }}')"
                                    :editClick="'openModal(\'edit\', ' . Js::from([
                                        'configuration_token' => $token,
                                        'configuration_payload' => $token === 'ai_api_key' ? '' : (string) $rawVal,
                                        'label' => $item['label'],
                                        'hint' => $item['hint'],
                                    ]) . ', \'config\')'">
                                    @if($rawVal === '' || $rawVal === null)
                                        <span class="text-xs text-muted font-italic">{{ $notConfiguredText }}</span>
                                    @elseif(in_array((string) $rawVal, ['1', 'true', 'enabled'], true))
                                        <x-badge type="pill" variant="success">{{ $displayVal }}</x-badge>
                                    @elseif(in_array((string) $rawVal, ['0', 'false', 'disabled'], true))
                                        <x-badge type="pill" variant="muted">{{ $displayVal }}</x-badge>
                                    @else
                                        <span class="font-mono text-xs text-accent">{{ $displayVal }}</span>
                                    @endif
                                </x-table>
                            @endforeach
                        </x-table>
                    </x-tab>
                @endforeach

                {{-- Chronological Engines Section --}}
                <x-tab type="accordion"
                    :title="lexicon('heading_ts_ChronologicalEngines', 'Chronological Time Engines')"
                    icon="bi-hourglass-split"
                    :isOpen="true">
                    <div x-ref="enginesTableContent">
                        <x-table type="admin"
                            :headers="[
                                lexicon('col_ts_Title', 'Engine Title'),
                                lexicon('col_ts_Algorithm', 'Algorithm'),
                                lexicon('col_ts_Format', 'Prefix / Suffix'),
                                lexicon('col_ts_BaseYear', 'Base Earth Year'),
                                lexicon('col_ts_Multiplier', 'Multiplier'),
                                lexicon('col_common_Status', 'Status'),
                                lexicon('col_common_Actions', 'Actions')
                            ]"
                            :emptyText="lexicon('msg_ts_NoEngines', 'No custom chronological engines configured.')">
                            @foreach($timeSystems ?? [] as $engine)
                                <tr class="border-b-table-row hover-bg-panel-hover transition-colors">
                                    <td class="p-4 font-bold text-h">{{ $engine->engine_title }}</td>
                                    <td class="p-4 font-mono text-xs text-accent">{{ $engine->calculation_algorithm }}</td>
                                    <td class="p-4 text-xs text-muted">
                                        {{ $engine->date_prefix ?: '—' }} / {{ $engine->date_suffix ?: '—' }}
                                    </td>
                                    <td class="p-4 text-sm text-p">{{ $engine->base_earth_year }}</td>
                                    <td class="p-4 text-sm text-p">×{{ $engine->temporal_multiplier }}</td>
                                    <td class="p-4">
                                        <x-badge type="pill" :variant="$engine->is_active ? 'success' : 'muted'">
                                            {{ $engine->is_active ? lexicon('status_common_Active', 'Active') : lexicon('status_common_Inactive', 'Inactive') }}
                                        </x-badge>
                                    </td>
                                    <td class="p-4 text-right">
                                        <div class="flex flex-row flex-wrap justify-end items-center gap-xs">
                                            <x-button type="button"
                                                variant="ghost"
                                                size="sm"
                                                icon="bi-pencil"
                                                :tooltip="lexicon('tooltip_ts_EditEngine', 'Edit this chronological engine')"
                                                @click="openModal('edit', {{ Js::from([
                                                    'id' => $engine->id,
                                                    'engine_title' => $engine->engine_title,
                                                    'calculation_algorithm' => $engine->calculation_algorithm,
                                                    'date_prefix' => $engine->date_prefix ?? '',
                                                    'date_suffix' => $engine->date_suffix ?? '',
                                                    'base_earth_year' => $engine->base_earth_year,
                                                    'base_earth_modifier' => $engine->base_earth_modifier,
                                                    'base_system_value' => $engine->base_system_value,
                                                    'temporal_multiplier' => $engine->temporal_multiplier,
                                                    'is_active' => (bool) $engine->is_active,
                                                ]) }}, 'engine')">
                                                {{ lexicon('btn_common_Edit', 'Edit') }}
                                            </x-button>

                                            <x-button type="button"
                                                variant="danger"
                                                size="sm"
                                                icon="bi-trash"
                                                :tooltip="lexicon('tooltip_ts_DeleteEngine', 'Delete this chronological engine')"
                                                x-data="deleteAction('{{ route('admin.chronological_engines.destroy', $engine) }}', 'DELETE', '{{ addslashes($engine->engine_title) }}')"
                                                @click="confirmDelete()">
                                                {{ lexicon('btn_common_Delete', 'Delete') }}
                                            </x-button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </x-table>
                    </div>
                </x-tab>
            </div>
        </x-slot:middle>

        <x-slot:bottom>
            {{-- MODAL 1: EDIT CONFIGURATION SETTING --}}
            <x-modal show="modals.config.open" onClose="closeModal('config')" maxWidth="max-w-lg">
                <x-slot:top>
                    <div class="flex flex-col gap-xs">
                        <span class="text-lg font-bold text-h" x-text="modals.config.label || '{{ addslashes(lexicon('modal_settings_EditTitle', 'Modify Configuration')) }}'"></span>
                        <span class="font-mono text-xs text-accent" x-text="modals.config.configuration_token"></span>
                    </div>
                </x-slot:top>

                <x-meta type="modal" xAction="modals.config.action" xMethod="modals.config.method">
                    <input type="hidden" name="configuration_token" :value="modals.config.configuration_token">

                    <p class="text-xs text-muted m-0" x-show="modals.config.hint" x-text="modals.config.hint"></p>

                    <template x-if="modals.config.configuration_token === 'minimum_joining_age'">
                        <div class="flex flex-col gap-sm">
                            <x-metadata type="select"
                                name="configuration_payload"
                                xModel="modals.config.configuration_payload"
                                :label="lexicon('label_settings_ValuePayload', 'Configuration Value')"
                                :tooltip="lexicon('tooltip_Config_MinimumJoiningAge', 'Select minimum joining age (13+, 16+, or 18+)')">
                                <option value="13" @disabled($hasHighMaturityLsv)>{{ lexicon('option_Config_Age13', '13+ (COPPA / GDPR Hard Floor)') }}</option>
                                <option value="16" @disabled($hasHighMaturityLsv)>{{ lexicon('option_Config_Age16', '16+ (UK / EU Digital Consent)') }}</option>
                                <option value="18">{{ lexicon('option_Config_Age18', '18+ (Adults Only)') }}</option>
                            </x-metadata>

                            @if($hasHighMaturityLsv)
                                <x-alert type="warning"
                                    icon="bi-lock"
                                    :title="lexicon('label_Config_AgeLockedTitle', 'Locked at 18+')">
                                    {{ lexicon('msg_Config_AgeLockedByLsv', 'Minimum Joining Age is locked at 18+ while any site L-S-V ceiling is set to 3 (Mature / Explicit). Lower all L-S-V ceilings to 2 or below first.') }}
                                </x-alert>
                            @endif
                        </div>
                    </template>

                    <template x-if="['rating_language_max', 'rating_sex_max', 'rating_violence_max'].includes(modals.config.configuration_token)">
                        <x-metadata type="select"
                            name="configuration_payload"
                            xModel="modals.config.configuration_payload"
                            :label="lexicon('label_settings_ValuePayload', 'Configuration Value')"
                            :tooltip="lexicon('tooltip_Config_LsvCeiling', 'Select the maximum permitted site-wide L-S-V content tier (0 to 3)')">
                            <option value="0">{{ lexicon('option_Config_Lsv0', '0 — Clean / All Ages') }}</option>
                            <option value="1">{{ lexicon('option_Config_Lsv1', '1 — Mild') }}</option>
                            <option value="2">{{ lexicon('option_Config_Lsv2', '2 — Moderate') }}</option>
                            <option value="3">{{ lexicon('option_Config_Lsv3', '3 — Mature / Explicit (18+ Recommended)') }}</option>
                        </x-metadata>
                    </template>

                    <template x-if="['discord_password_recovery_enabled', 'critical_error_alerts_enabled', 'client_error_reporting_enabled'].includes(modals.config.configuration_token)">
                        <x-metadata type="select"
                            name="configuration_payload"
                            xModel="modals.config.configuration_payload"
                            :label="lexicon('label_settings_ValuePayload', 'Configuration Value')"
                            :tooltip="lexicon('tooltip_Config_BooleanToggle', 'Enable or disable this system feature')">
                            <option value="0">{{ lexicon('option_common_Disabled', 'Disabled (0)') }}</option>
                            <option value="1">{{ lexicon('option_common_Enabled', 'Enabled (1)') }}</option>
                        </x-metadata>
                    </template>

                    <template x-if="!['minimum_joining_age', 'rating_language_max', 'rating_sex_max', 'rating_violence_max', 'discord_password_recovery_enabled', 'critical_error_alerts_enabled', 'client_error_reporting_enabled'].includes(modals.config.configuration_token)">
                        <x-metadata type="text"
                            name="configuration_payload"
                            xModel="modals.config.configuration_payload"
                            :label="lexicon('label_settings_ValuePayload', 'Configuration Value')"
                            :tooltip="lexicon('tooltip_settings_ValuePayload', 'Enter the updated value for this configuration token')" />
                    </template>

                    <x-slot:bottom>
                        <x-button type="button"
                            variant="secondary"
                            :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                            @click="closeModal('config')">
                            {{ lexicon('btn_common_Cancel', 'Cancel') }}
                        </x-button>

                        <x-button type="submit"
                            variant="primary"
                            icon="bi-save"
                            :tooltip="lexicon('tooltip_common_Save', 'Save configuration setting')">
                            {{ lexicon('btn_common_Save', 'Save Setting') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            </x-modal>

            {{-- MODAL 2: CREATE / EDIT CHRONOLOGICAL ENGINE --}}
            <x-modal show="modals.engine.open" onClose="closeModal('engine')" maxWidth="max-w-lg">
                <x-slot:top>
                    <span x-text="modals.engine.mode === 'edit'
                        ? '{{ addslashes(lexicon('modal_ts_EditEngine', 'Edit Chronological Engine')) }}'
                        : '{{ addslashes(lexicon('modal_ts_CreateEngine', 'Create Chronological Engine')) }}'"></span>
                </x-slot:top>

                <x-meta type="modal" xAction="modals.engine.action" xMethod="modals.engine.method">
                    <x-metadata type="text"
                        name="engine_title"
                        xModel="modals.engine.engine_title"
                        :label="lexicon('label_ts_EngineTitle', 'Engine Title')"
                        :placeholder="lexicon('placeholder_ts_EngineTitle', 'e.g. TNG Stardate or 3025 Inner Sphere')"
                        :tooltip="lexicon('tooltip_ts_EngineTitle', 'Display name of this time system')"
                        :required="true" />

                    <x-metadata type="select"
                        name="calculation_algorithm"
                        xModel="modals.engine.calculation_algorithm"
                        :label="lexicon('label_ts_Algorithm', 'Calculation Algorithm')"
                        :tooltip="lexicon('tooltip_ts_Algorithm', 'Mathematical formula used to convert real dates')">
                        <option value="stardate">{{ lexicon('option_ts_Stardate', 'Linear Stardate / Multiplier') }}</option>
                        <option value="year_offset">{{ lexicon('option_ts_YearOffset', 'Year Offset Calendar (e.g. +360 Years)') }}</option>
                        <option value="custom_epoch">{{ lexicon('option_ts_CustomEpoch', 'Custom Epoch Counter') }}</option>
                    </x-metadata>

                    <div class="grid grid-cols-1 md-grid-cols-2 gap-md">
                        <x-metadata type="text"
                            name="date_prefix"
                            xModel="modals.engine.date_prefix"
                            :label="lexicon('label_ts_DatePrefix', 'Date Prefix')"
                            :placeholder="lexicon('placeholder_ts_DatePrefix', 'e.g. SD ')"
                            :tooltip="lexicon('tooltip_ts_DatePrefix', 'Text prepended before the calculated date')" />

                        <x-metadata type="text"
                            name="date_suffix"
                            xModel="modals.engine.date_suffix"
                            :label="lexicon('label_ts_DateSuffix', 'Date Suffix')"
                            :placeholder="lexicon('placeholder_ts_DateSuffix', 'e.g. ABY / BBY')"
                            :tooltip="lexicon('tooltip_ts_DateSuffix', 'Text appended after the calculated date')" />
                    </div>

                    <div class="grid grid-cols-1 md-grid-cols-2 gap-md">
                        <x-metadata type="number"
                            name="base_earth_year"
                            xModel="modals.engine.base_earth_year"
                            :label="lexicon('label_ts_BaseEarthYear', 'Base Earth Year')"
                            :tooltip="lexicon('tooltip_ts_BaseEarthYear', 'Reference real-world year (e.g. 2026)')"
                            :required="true" />

                        <x-metadata type="number"
                            name="base_earth_modifier"
                            xModel="modals.engine.base_earth_modifier"
                            :label="lexicon('label_ts_BaseModifier', 'Base Earth Modifier')"
                            :tooltip="lexicon('tooltip_ts_BaseModifier', 'Offset modifier applied to the base Earth year')" />
                    </div>

                    <div class="grid grid-cols-1 md-grid-cols-2 gap-md">
                        <x-metadata type="number"
                            name="base_system_value"
                            xModel="modals.engine.base_system_value"
                            :label="lexicon('label_ts_BaseSystemValue', 'Base In-Universe Value')"
                            :tooltip="lexicon('tooltip_ts_BaseSystemValue', 'Starting stardate or in-universe year at the base Earth year')" />

                        <x-metadata type="number"
                            name="temporal_multiplier"
                            xModel="modals.engine.temporal_multiplier"
                            :label="lexicon('label_ts_TemporalMultiplier', 'Temporal Multiplier')"
                            :tooltip="lexicon('tooltip_ts_TemporalMultiplier', 'Rate of in-universe time progression relative to real time')" />
                    </div>

                    <x-metadata type="checkbox"
                        name="is_active"
                        value="1"
                        xModel="modals.engine.is_active"
                        :label="lexicon('label_ts_IsActive', 'Set as Active Chronological Engine')"
                        :tooltip="lexicon('tooltip_ts_IsActive', 'Enable this engine for portal-wide date conversions')" />

                    <x-slot:bottom>
                        <x-button type="button"
                            variant="secondary"
                            :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                            @click="closeModal('engine')">
                            {{ lexicon('btn_common_Cancel', 'Cancel') }}
                        </x-button>

                        <x-button type="submit"
                            variant="primary"
                            icon="bi-save"
                            :tooltip="lexicon('tooltip_common_Save', 'Save chronological engine')">
                            {{ lexicon('btn_common_Save', 'Save Engine') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            </x-modal>
        </x-slot:bottom>
    </x-grid-wrapper>
</div>
@endsection