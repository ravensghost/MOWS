{{-- resources/views/admin/configurations.blade.php --}}
@extends('layouts.app')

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

    // Build flat token => modal definition lookup so Blade never escapes nested JSON inside @click attributes
    $fieldDefinitions = [];
    foreach ($configSections ?? [] as $section) {
        foreach ($section['items'] ?? [] as $item) {
            $fieldDefinitions[$item['token']] = [
                'token' => $item['token'],
                'label' => $item['label'],
                'hint' => $item['hint'] ?? '',
                'input_type' => $item['input_type'] ?? 'text',
                'value' => $item['modal_value'] ?? '',
                'options' => $item['options'] ?? [],
                'placeholder' => $item['placeholder'] ?? '',
                'has_stored_secret' => (bool) ($item['has_stored_secret'] ?? false),
                'notice' => $item['notice'] ?? null,
                'locked' => (bool) ($item['locked'] ?? false),
            ];
        }
    }
@endphp

@section('title', lexicon('admin_label_Configurations', 'Global Configurations'))

@section('content')
<div class="flex flex-col gap-lg"
     x-data="configurationManager('{{ addslashes($activeAiMode ?? 'off') }}', '{{ addslashes($settings['mail_mailer'] ?? 'smtp') }}', '{{ addslashes($settings['ai_local_driver'] ?? 'lm_studio') }}')"
     @ajax-success.window="refreshDOM()">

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
                            {{ lexicon('btn_ts_NewEngine', 'New Time Engine') }}
                        </x-button>
                    @endcan
                </x-slot:actions>
            </x-page-header>
        </x-slot:top>

        <x-slot:middle>
            <div class="flex flex-col gap-lg">
                {{-- AJAX Refresh Container: Definitions, Governance Pills, Statutory Notice & All Config Accordions --}}
                <div x-ref="configurationsWrapper" class="flex flex-col gap-lg">
                    <script type="application/json" data-config-definitions class="hidden">
                        {!! json_encode($fieldDefinitions, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
                    </script>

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
                            <a href="https://www.rpgairating.org/" target="_blank" rel="noopener noreferrer" class="no-underline">
                                <x-badge type="ai-rating" :rating="'R-S-V ' . $siteRsv" icon="bi-cpu"
                                         :tooltip="lexicon('tooltip_Config_SiteRsvBadge', 'Site-wide R-S-V AI policy rating (opens official rating definitions at rpgairating.org)')">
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

                    {{-- Declarative Core & Feature Pack Configuration Sections --}}
                    @foreach($configSections ?? [] as $section)
                        @if(! empty($section['is_visible']))
                            @php
                                $visibleItems = array_values(array_filter(
                                    $section['items'] ?? [],
                                    static fn (array $row): bool => ! empty($row['is_visible'])
                                ));
                                $sectionTokens = array_map(static fn (array $row): string => (string) $row['token'], $visibleItems);
                            @endphp

                            @if(! empty($visibleItems))
                                <div x-show="hasVisibleItemsInSection({{ Js::from($sectionTokens) }})">
                                    <x-tab type="accordion"
                                           :title="$section['title']"
                                           :icon="$section['icon'] ?? 'bi-sliders'"
                                           :is-open="(bool) ($section['is_open'] ?? true)">
                                        @if(! empty($section['badge']))
                                            <x-slot:top>
                                                <x-badge type="pill" :variant="$section['badge']['variant'] ?? 'muted'">
                                                    {{ $section['badge']['label'] }}
                                                </x-badge>
                                            </x-slot:top>
                                        @endif

                                        <x-table type="admin"
                                                 :headers="[
                                                     lexicon('col_settings_Parameter', 'Configuration Parameter'),
                                                     lexicon('col_settings_CurrentValue', 'Current Payload'),
                                                     lexicon('col_common_Actions', 'Actions')
                                                 ]">
                                            @foreach($visibleItems as $item)
                                                @php
                                                    $token = $item['token'];
                                                    $isLocked = ! empty($item['locked']);
                                                @endphp

                                                @if($isLocked)
                                                    <x-table type="row"
                                                             data-search-item
                                                             data-config-item
                                                             data-id="{{ $token }}"
                                                             data-configuration_token="{{ $token }}"
                                                             data-label="{{ $item['label'] }}"
                                                             x-show="isItemVisible('{{ $token }}')">
                                                        <td class="p-4 font-bold text-p">
                                                            <span class="block"
                                                                  x-tooltip="'{{ addslashes($token) }}'"
                                                                  title="{{ $token }}"
                                                                  aria-label="{{ $token }}">{{ $item['label'] }}</span>
                                                            @if(! empty($item['hint']))
                                                                <span class="block text-xs text-muted">{{ $item['hint'] }}</span>
                                                            @endif
                                                        </td>
                                                        <td class="p-4 text-sm text-p">
                                                            <div class="flex flex-row flex-wrap items-center gap-xs">
                                                                @if(! empty($item['rsv_requirement']))
                                                                    <x-badge type="pill" variant="info">
                                                                        {{ $item['rsv_requirement'] }}
                                                                    </x-badge>
                                                                @endif
                                                                <span class="text-xs text-muted font-italic">
                                                                    {{ lexicon('label_common_Disabled', 'Disabled') }}
                                                                </span>
                                                            </div>
                                                        </td>
                                                        <td class="p-4 text-right">
                                                            <div class="flex flex-row flex-wrap items-center justify-end gap-xs">
                                                                <x-badge type="pill"
                                                                         variant="muted"
                                                                         icon="bi-lock"
                                                                         :tooltip="lexicon('tooltip_Config_LockedByRsv', 'Raise the matching R-S-V pillar in General & Lore Governance to unlock this AI tool')">
                                                                    {{ $item['locked_badge'] ?? lexicon('badge_Config_LockedByRsv', 'Locked by R-S-V') }}
                                                                </x-badge>
                                                            </div>
                                                        </td>
                                                    </x-table>
                                                @else
                                                    <x-table type="row"
                                                             :label="$item['label']"
                                                             :hint="$item['hint'] ?? null"
                                                             :tooltip="$token"
                                                             data-search-item
                                                             data-config-item
                                                             data-id="{{ $token }}"
                                                             data-configuration_token="{{ $token }}"
                                                             data-label="{{ $item['label'] }}"
                                                             x-show="isItemVisible('{{ $token }}')"
                                                             :edit-click="'openConfigModal(\'' . addslashes($token) . '\')'">
                                                        <div class="flex flex-row flex-wrap items-center gap-xs">
                                                            @if(! empty($item['rsv_requirement']))
                                                                <x-badge type="pill" variant="info">
                                                                    {{ $item['rsv_requirement'] }}
                                                                </x-badge>
                                                            @endif

                                                            @if(! empty($item['is_empty']))
                                                                <span class="text-xs text-muted font-italic">{{ $item['display_value'] }}</span>
                                                            @elseif(! empty($item['display_variant']))
                                                                <x-badge type="pill" :variant="$item['display_variant']">
                                                                    {{ $item['display_value'] }}
                                                                </x-badge>
                                                            @else
                                                                <span class="font-mono text-xs text-accent">{{ $item['display_value'] }}</span>
                                                            @endif
                                                        </div>
                                                    </x-table>
                                                @endif
                                            @endforeach
                                        </x-table>
                                    </x-tab>
                                </div>
                            @endif
                        @endif
                    @endforeach
                </div>

                {{-- Chronological Engines Section --}}
                <x-tab type="accordion"
                       :title="lexicon('heading_ts_ChronologicalEngines', 'Chronological Time Engines')"
                       icon="bi-hourglass-split"
                       :is-open="true">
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
                                <x-table type="row">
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
                                                      delete-url="{{ route('admin.chronological_engines.destroy', $engine) }}"
                                                      :delete-name="$engine->engine_title">
                                                {{ lexicon('btn_common_Delete', 'Delete') }}
                                            </x-button>
                                        </div>
                                    </td>
                                </x-table>
                            @endforeach
                        </x-table>
                    </div>
                </x-tab>
            </div>
        </x-slot:middle>

        <x-slot:bottom>
            {{-- MODAL 1: GENERIC DECLARATIVE CONFIGURATION EDITOR --}}
            <x-modal show="modals.config.isOpen" onClose="closeModal('config')" maxWidth="max-w-lg">
                <x-slot:top>
                    <div class="flex flex-col gap-xs">
                        <span class="text-lg font-bold text-h" x-text="modals.config.label || '{{ addslashes(lexicon('modal_settings_EditTitle', 'Modify Configuration')) }}'"></span>
                        <span class="font-mono text-xs text-accent" x-text="modals.config.configuration_token"></span>
                    </div>
                </x-slot:top>

                <x-meta type="modal" xAction="modals.config.action" xMethod="modals.config.method">
                    <input type="hidden" name="configuration_token" :value="modals.config.configuration_token">

                    <p class="text-xs text-muted m-0" x-show="modals.config.hint" x-text="modals.config.hint"></p>

                    {{-- Select / Toggle Input --}}
                    <template x-if="modals.config.input_type === 'select' || modals.config.input_type === 'toggle'">
                        <x-metadata type="select"
                                    x-ref="configSelect"
                                    name="configuration_payload"
                                    xModel="modals.config.configuration_payload"
                                    x-effect="$nextTick(() => { $el.value = String(modals.config.configuration_payload ?? ''); })"
                                    :label="lexicon('label_settings_ValuePayload', 'Configuration Value')"
                                    :tooltip="lexicon('tooltip_settings_ValuePayload', 'Select the value for this configuration token')">
                            <template x-for="opt in modals.config.options" :key="modals.config.configuration_token + ':' + String(opt.value)">
                                <option :value="String(opt.value)"
                                        :selected="String(modals.config.configuration_payload) === String(opt.value)"
                                        :disabled="Boolean(opt.disabled)"
                                        x-text="opt.label"></option>
                            </template>
                        </x-metadata>
                    </template>

                    {{-- 3-Pillar R-S-V AI Policy Selector --}}
                    <template x-if="modals.config.input_type === 'rsv_select'">
                        <div class="flex flex-col gap-md">
                            <input type="hidden" name="configuration_payload" :value="composedRsvRating">

                            <div class="bg-panel-sub border-panel border-rounded p-3 flex flex-row items-center justify-between gap-sm">
                                <span class="text-xs font-bold text-muted uppercase text-wider">
                                    {{ lexicon('label_Config_RsvPreview', 'Compiled R-S-V Policy') }}
                                </span>
                                <x-badge type="ai-rating" icon="bi-cpu">
                                    <span x-text="'R-S-V ' + composedRsvRating"></span>
                                </x-badge>
                            </div>

                            <x-metadata type="select"
                                        name="rsv_r"
                                        xModel="modals.config.rsv_r"
                                        :label="lexicon('label_Config_RsvRoleplay', 'R — Roleplay (In-Character Prose)')"
                                        :tooltip="lexicon('tooltip_Config_RsvRoleplay', 'Controls AI assistance in IC writing, proofreading, NPC dialogue, and AI GM')">
                                <option value="0">{{ lexicon('opt_Config_RsvR0', 'R0 — Strictly Human (No IC AI)') }}</option>
                                <option value="1">{{ lexicon('opt_Config_RsvR1', 'R1 — Assisted (Spelling & Grammar Proofreading Only)') }}</option>
                                <option value="2">{{ lexicon('opt_Config_RsvR2', 'R2 — Integrated (AI Drafts / NPC / Conlangs With Human Review)') }}</option>
                                <option value="3">{{ lexicon('opt_Config_RsvR3', 'R3 — Unrestricted (Autonomous AI & AI Game Master)') }}</option>
                            </x-metadata>

                            <x-metadata type="select"
                                        name="rsv_s"
                                        xModel="modals.config.rsv_s"
                                        :label="lexicon('label_Config_RsvSupport', 'S — Support (OOC & Administrative)')"
                                        :tooltip="lexicon('tooltip_Config_RsvSupport', 'Controls OOC summaries, brainstorming, L-S-V rating assist, lore seeding, and GM tasking')">
                                <option value="0">{{ lexicon('opt_Config_RsvS0', 'S0 — Strictly Human (No Admin / Lore AI)') }}</option>
                                <option value="1">{{ lexicon('opt_Config_RsvS1', 'S1 — Tooling & Ideation (Summaries, Brainstorming, L-S-V Assist)') }}</option>
                                <option value="2">{{ lexicon('opt_Config_RsvS2', 'S2 — Co-Creation (Lore Seeder, GM Tasking, Lexicon Translation)') }}</option>
                                <option value="3">{{ lexicon('opt_Config_RsvS3', 'S3 — Unrestricted (Full Setting & Admin Automation)') }}</option>
                            </x-metadata>

                            <x-metadata type="select"
                                        name="rsv_v"
                                        xModel="modals.config.rsv_v"
                                        :label="lexicon('label_Config_RsvVisuals', 'V — Visuals (Media & Assets)')"
                                        :tooltip="lexicon('tooltip_Config_RsvVisuals', 'Controls Portrait Forge tiers, Smart Canvas Assist, Skin/Shape Studios, and AI Video')">
                                <option value="0">{{ lexicon('opt_Config_RsvV0', 'V0 — Strictly Human (Pure Canvas Only)') }}</option>
                                <option value="1">{{ lexicon('opt_Config_RsvV1', 'V1 — Placeholders & Layout Assist (Tier 3 Smart Canvas)') }}</option>
                                <option value="2">{{ lexicon('opt_Config_RsvV2', 'V2 — Permitted Assets (Tiers 1–2 Portrait Forge, Skin/Shape Studios)') }}</option>
                                <option value="3">{{ lexicon('opt_Config_RsvV3', 'V3 — Unrestricted (All Visual & Video AI Pipelines)') }}</option>
                            </x-metadata>
                        </div>
                    </template>

                    {{-- Secret / API Key Input --}}
                    <template x-if="modals.config.input_type === 'secret'">
                        <div class="flex flex-col gap-sm">
                            <x-metadata type="password"
                                        name="configuration_payload"
                                        xModel="modals.config.configuration_payload"
                                        :label="lexicon('label_settings_SecretValue', 'API Key / Secret Token')"
                                        :tooltip="lexicon('tooltip_settings_SecretValue', 'Enter a new key to replace the stored credential, or leave blank to keep it unchanged')"
                                        x-bind:placeholder="modals.config.has_stored_secret ? '{{ addslashes(lexicon('placeholder_Config_KeepSecret', 'Leave blank to keep current stored key...')) }}' : '{{ addslashes(lexicon('placeholder_Config_EnterSecret', 'Paste API key or bearer token...')) }}'" />

                            <template x-if="modals.config.has_stored_secret">
                                <x-metadata type="checkbox"
                                            name="clear_secret"
                                            value="1"
                                            xModel="modals.config.clear_secret"
                                            :label="lexicon('label_Config_ClearStoredSecret', 'Clear stored secret key')"
                                            :tooltip="lexicon('tooltip_Config_ClearStoredSecret', 'Remove the currently stored credential on save')" />
                            </template>
                        </div>
                    </template>

                    {{-- Number Input --}}
                    <template x-if="modals.config.input_type === 'number'">
                        <x-metadata type="number"
                                    name="configuration_payload"
                                    xModel="modals.config.configuration_payload"
                                    :label="lexicon('label_settings_ValuePayload', 'Configuration Value')"
                                    :tooltip="lexicon('tooltip_settings_ValuePayload', 'Enter the numeric value for this configuration token')" />
                    </template>

                    {{-- Default Text Input --}}
                    <template x-if="!['select', 'toggle', 'rsv_select', 'secret', 'number'].includes(modals.config.input_type)">
                        <x-metadata type="text"
                                    name="configuration_payload"
                                    xModel="modals.config.configuration_payload"
                                    x-bind:placeholder="modals.config.placeholder || ''"
                                    :label="lexicon('label_settings_ValuePayload', 'Configuration Value')"
                                    :tooltip="lexicon('tooltip_settings_ValuePayload', 'Enter the updated value for this configuration token')" />
                    </template>

                    {{-- Optional Declarative Governance Warning --}}
                    <template x-if="modals.config.notice">
                        <x-alert type="warning"
                                 icon="bi-lock"
                                 :title="lexicon('label_Config_GovernanceNotice', 'Policy Interlock Active')">
                            <span x-text="modals.config.notice"></span>
                        </x-alert>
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
            <x-modal show="modals.engine.isOpen" onClose="closeModal('engine')" maxWidth="max-w-lg">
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