{{-- resources/views/setup/wizard.blade.php --}}
@extends('setup.layout', ['selectedTheme' => $selectedTheme ?? 'default'])

@php
    $requirementLabels = [
        'php_8_5_plus' => lexicon('label_Setup_ReqPhp', 'PHP 8.5 or Higher'),
        'pdo_mysql' => lexicon('label_Setup_ReqPdo', 'PDO MySQL Extension'),
        'mbstring' => lexicon('label_Setup_ReqMbstring', 'Mbstring Extension'),
        'openssl' => lexicon('label_Setup_ReqOpenssl', 'OpenSSL Extension'),
        'curl' => lexicon('label_Setup_ReqCurl', 'cURL Extension'),
        'fileinfo' => lexicon('label_Setup_ReqFileinfo', 'Fileinfo Extension'),
        'gd' => lexicon('label_Setup_ReqGd', 'GD Image Extension'),
        'zip' => lexicon('label_Setup_ReqZip', 'ZipArchive Extension'),
        'storage_writable' => lexicon('label_Setup_ReqStorage', 'storage/ Directory Writable'),
        'cache_writable' => lexicon('label_Setup_ReqCache', 'bootstrap/cache/ Writable'),
        'env_writable' => lexicon('label_Setup_ReqEnv', '.env File / Project Root Writable'),
        'skins_writable' => lexicon('label_Setup_ReqSkins', 'public/skins/ Writable'),
        'images_writable' => lexicon('label_Setup_ReqImages', 'public/images/ Writable'),
        'schema_dump_present' => lexicon('label_Setup_ReqSchema', 'database/schema/mysql-schema.sql Present'),
        'storage_htaccess_locked' => lexicon('label_Setup_ReqHtaccess', 'storage/.htaccess Lock Present'),
    ];
@endphp

@section('title', lexicon('title_Setup_Wizard', 'MOWS Engine — First-Run Setup Wizard'))

@section('content')
<div x-data="setupWizardManager(
        @js($availableSkins ?? ['default']),
        @js($selectedTheme ?? 'default'),
        @js($allRequirementsPassed ?? true),
        @js($envDefaults ?? [])
    )"
    x-init="initData()"
    class="flex flex-col gap-lg">

    <x-page-header :title="lexicon('title_Setup_Wizard', 'MOWS Engine Setup Wizard')"
                   :subtitle="lexicon('desc_Setup_Wizard', 'Configure environment requirements, database connection, optional mail transport, thematic binding, and your Webmaster account.')"
                   icon="bi-sliders" />

    <x-tab type="panel"
           :title="lexicon('label_Setup_Progress', 'Installation Progress')"
           icon="bi-check2-circle">
        <div class="flex flex-row flex-wrap items-center gap-sm">
            <span x-show="step === 1">
                <x-badge type="pill" variant="info">
                    1. {{ lexicon('label_Setup_StepEnv', 'Environment') }}
                </x-badge>
            </span>
            <span x-show="step > 1" x-cloak>
                <x-badge type="pill" variant="success">
                    1. {{ lexicon('label_Setup_StepEnv', 'Environment') }}
                </x-badge>
            </span>

            <span x-show="step < 2">
                <x-badge type="pill" variant="muted">
                    2. {{ lexicon('label_Setup_StepDb', 'Database, Mail & .env') }}
                </x-badge>
            </span>
            <span x-show="step === 2" x-cloak>
                <x-badge type="pill" variant="info">
                    2. {{ lexicon('label_Setup_StepDb', 'Database, Mail & .env') }}
                </x-badge>
            </span>
            <span x-show="step > 2" x-cloak>
                <x-badge type="pill" variant="success">
                    2. {{ lexicon('label_Setup_StepDb', 'Database, Mail & .env') }}
                </x-badge>
            </span>

            <span x-show="step < 3">
                <x-badge type="pill" variant="muted">
                    3. {{ lexicon('label_Setup_StepAdmin', 'Skin, Governance & Webmaster') }}
                </x-badge>
            </span>
            <span x-show="step === 3" x-cloak>
                <x-badge type="pill" variant="info">
                    3. <span x-text="isRelinkMode ? '{{ addslashes(lexicon('label_Setup_StepRelink', 'Verify & Re-Link Webmaster')) }}' : '{{ addslashes(lexicon('label_Setup_StepAdmin', 'Skin, Governance & Webmaster')) }}'"></span>
                </x-badge>
            </span>
        </div>
    </x-tab>

    {{-- Step 1: Environment Readiness --}}
    <div x-show="step === 1" class="flex flex-col gap-md">
        <x-tab type="panel"
               :title="lexicon('label_Setup_Step1Title', 'Step 1: Server & PHP Readiness')"
               icon="bi-cpu">
               <x-table type="admin"
               :headers="[
                   lexicon('col_Setup_Check', 'Requirement'),
                   lexicon('col_common_Status', 'Status')
               ]"
               :emptyText="lexicon('msg_Setup_NoChecks', 'No checks available.')">
                    @foreach(($requirements ?? []) as $checkKey => $passed)
                        <x-table type="row">
                            <td class="p-3 font-bold text-h">
                                {{ $requirementLabels[$checkKey] ?? str_replace('_', ' ', ucfirst($checkKey)) }}
                            </td>
                            <td class="p-3">
                                <x-badge type="pill" :variant="$passed ? 'success' : 'danger'">
                                    {{ $passed ? lexicon('label_common_Ready', 'Ready') : lexicon('label_common_Missing', 'Missing / Unwritable') }}
                                </x-badge>
                            </td>
                        </x-table>
                    @endforeach
                </x-table>

            <div class="flex flex-row justify-end gap-sm pt-2">
                <x-button type="button"
                          variant="primary"
                          icon="bi-arrow-right"
                          x-bind:disabled="!allRequirementsPassed"
                          @click="nextStep(2)">
                    {{ lexicon('btn_Setup_Continue', 'Continue to Database Setup') }}
                </x-button>
            </div>
        </x-tab>
    </div>

    {{-- Step 2: Database, Application & Optional Mail Configuration --}}
    <div x-show="step === 2" x-cloak class="flex flex-col gap-md">
        <x-tab type="panel"
               :title="lexicon('label_Setup_Step2Title', 'Step 2: Database & Application Configuration')"
               icon="bi-database">
            <div class="grid grid-cols-1 md-grid-cols-2 gap-md">
                <x-metadata type="text"
                            name="app_name"
                            xModel="form.app_name"
                            :label="lexicon('label_Setup_AppName', 'Site / Unit Name')"
                            :required="true" />

                <x-metadata type="text"
                            name="app_url"
                            xModel="form.app_url"
                            :label="lexicon('label_Setup_AppUrl', 'Application URL')"
                            :required="true" />

                <x-metadata type="text"
                            name="app_timezone"
                            xModel="form.app_timezone"
                            :label="lexicon('label_Setup_AppTimezone', 'Application Timezone (IANA)')"
                            :placeholder="'e.g. Europe/London or UTC'" />

                <x-metadata type="text"
                            name="db_host"
                            xModel="form.db_host"
                            :label="lexicon('label_Setup_DbHost', 'Database Host')"
                            :required="true" />

                <x-metadata type="text"
                            name="db_port"
                            xModel="form.db_port"
                            :label="lexicon('label_Setup_DbPort', 'Database Port')"
                            :required="true" />

                <x-metadata type="text"
                            name="db_database"
                            xModel="form.db_database"
                            :label="lexicon('label_Setup_DbName', 'Database Name')"
                            :required="true" />

                <x-metadata type="text"
                            name="db_username"
                            xModel="form.db_username"
                            :label="lexicon('label_Setup_DbUser', 'Database Username')"
                            :required="true" />

                <div class="flex flex-col gap-xs">
                    <x-metadata type="password"
                                name="db_password"
                                xModel="form.db_password"
                                :label="lexicon('label_Setup_DbPassword', 'Database Password')" />
                    <span x-show="hasExistingDbPassword" x-cloak class="text-xs text-muted">
                        {{ lexicon('hint_Setup_ReuseDbPassword', 'An existing database password was detected in .env. Leave blank to reuse it.') }}
                    </span>
                </div>
            </div>

            {{-- Optional Mail Transport & Diagnostic Test Email --}}
            <div class="border-t-actions pt-4 mt-4">
                <x-tab type="accordion"
                :title="lexicon('label_Setup_MailSection', 'Optional Outbound Mail Configuration & Test')"
                icon="bi-envelope"
                :isOpen="false">
                    <div class="flex flex-col gap-md">
                        <div class="grid grid-cols-1 md-grid-cols-3 gap-md">
                            <x-metadata type="select"
                                        name="mail_mailer"
                                        xModel="form.mail_mailer"
                                        :label="lexicon('label_Setup_MailMailer', 'Mail Driver')">
                                <option value="phpmail">{{ lexicon('opt_Setup_MailPhpmail', 'PHP Native mail() (Shared Hosting)') }}</option>
                                <option value="smtp">{{ lexicon('opt_Setup_MailSmtp', 'SMTP Relay') }}</option>
                                <option value="log">{{ lexicon('opt_Setup_MailLog', 'Log Only (Testing / Local)') }}</option>
                            </x-metadata>

                            <x-metadata type="text"
                                        name="mail_from_address"
                                        xModel="form.mail_from_address"
                                        :label="lexicon('label_Setup_MailFromAddress', 'From Email Address')"
                                        :placeholder="'no-reply@example.com'" />

                            <x-metadata type="text"
                                        name="mail_from_name"
                                        xModel="form.mail_from_name"
                                        :label="lexicon('label_Setup_MailFromName', 'From Display Name')" />
                        </div>

                        <div x-show="form.mail_mailer === 'smtp'" x-cloak class="grid grid-cols-1 md-grid-cols-2 gap-md">
                            <x-metadata type="text"
                                        name="mail_host"
                                        xModel="form.mail_host"
                                        :label="lexicon('label_Setup_MailHost', 'SMTP Host')"
                                        :placeholder="'smtp-relay.brevo.com'" />

                            <x-metadata type="text"
                                        name="mail_port"
                                        xModel="form.mail_port"
                                        :label="lexicon('label_Setup_MailPort', 'SMTP Port')" />

                            <x-metadata type="select"
                                        name="mail_encryption"
                                        xModel="form.mail_encryption"
                                        :label="lexicon('label_Setup_MailEncryption', 'SMTP Encryption')">
                                <option value="tls">TLS (STARTTLS)</option>
                                <option value="ssl">SSL</option>
                                <option value="none">{{ lexicon('opt_common_None', 'None') }}</option>
                            </x-metadata>

                            <x-metadata type="text"
                                        name="mail_username"
                                        xModel="form.mail_username"
                                        :label="lexicon('label_Setup_MailUsername', 'SMTP Username')" />

                            <div class="flex flex-col gap-xs">
                                <x-metadata type="password"
                                            name="mail_password"
                                            xModel="form.mail_password"
                                            :label="lexicon('label_Setup_MailPassword', 'SMTP Password')" />
                                <span x-show="hasExistingMailPassword" x-cloak class="text-xs text-muted">
                                    {{ lexicon('hint_Setup_ReuseMailPassword', 'An existing mail password was detected in .env. Leave blank to reuse it.') }}
                                </span>
                            </div>
                        </div>

                        <div class="border-t-actions pt-4 flex flex-row flex-wrap items-end gap-sm">
                            <div class="flex-grow">
                                <x-metadata type="text"
                                            name="test_email"
                                            xModel="form.test_email"
                                            :label="lexicon('label_Setup_TestEmailRecipient', 'Diagnostic Test Email Recipient')"
                                            :placeholder="'you@example.com'" />
                            </div>
                            <x-button type="button"
                                      variant="secondary"
                                      icon="bi-envelope-check"
                                      x-bind:disabled="isTestingEmail"
                                      @click="sendTestEmail()">
                                <span x-show="!isTestingEmail">{{ lexicon('btn_Setup_SendTestEmail', 'Send Test Email') }}</span>
                                <span x-show="isTestingEmail" x-cloak>{{ lexicon('msg_Setup_SendingTestEmail', 'Sending...') }}</span>
                            </x-button>
                        </div>
                    </div>
                </x-tab>
            </div>

            <div class="flex flex-row justify-between gap-sm pt-4">
                <x-button type="button"
                          variant="secondary"
                          icon="bi-arrow-left"
                          @click="nextStep(1)">
                    {{ lexicon('btn_common_Back', 'Back') }}
                </x-button>

                <x-button type="button"
                          variant="success"
                          icon="bi-database-check"
                          x-bind:disabled="isSubmitting"
                          @click="submitDatabase()">
                    <span x-show="!isSubmitting">{{ lexicon('btn_Setup_RunMigrations', 'Test Connection & Migrate') }}</span>
                    <span x-show="isSubmitting" x-cloak>{{ lexicon('msg_Setup_Migrating', 'Migrating & Seeding...') }}</span>
                </x-button>
            </div>
        </x-tab>
    </div>

    {{-- Step 3: Skin Binding, Governance & Webmaster Account (or Host Transfer Re-Link) --}}
    <div x-show="step === 3" x-cloak class="flex flex-col gap-md">
        <x-tab type="panel"
               :title="lexicon('label_Setup_Step3Title', 'Step 3: Skin, Governance & Webmaster Account')"
               icon="bi-shield-lock">

            {{-- Host Transfer / Re-Link Mode Banner --}}
            <div x-show="isRelinkMode" x-cloak class="mb-4">
                <x-alert type="warning"
                         icon="bi-arrow-repeat"
                         :title="lexicon('label_Setup_RelinkModeTitle', 'Host Transfer / Re-Link Mode Active')">
                    {{ lexicon('msg_Setup_RelinkModeNotice', 'An existing MOWS database with a Webmaster account was detected. Your APP_KEY, Books, Skins, Table of Contents, and member records will be preserved. Enter your existing Webmaster email and password below to verify ownership and lock the installation.') }}
                </x-alert>
            </div>

            {{-- Fresh Install Fields --}}
            <div x-show="!isRelinkMode" class="flex flex-col gap-md">
                <div class="grid grid-cols-1 md-grid-cols-2 gap-md">
                    <x-metadata type="select"
                                name="skin_directory"
                                xModel="form.skin_directory"
                                :label="lexicon('label_Setup_Skin', 'Default Skin / Theme (Live Preview)')"
                                @change="previewSkin(form.skin_directory)">
                        @foreach(($availableSkins ?? ['default']) as $skinFolder)
                            <option value="{{ $skinFolder }}">{{ $skinFolder }}</option>
                        @endforeach
                    </x-metadata>
                    <div class="flex flex-col gap-xs">
                        <x-metadata type="select"
                                    name="default_locale"
                                    xModel="form.default_locale"
                                    :label="lexicon('label_Setup_DefaultLocale', 'Default Site Locale')">
                            <option value="gb">{{ lexicon('opt_Setup_LocaleGb', 'British English (gb)') }}</option>
                            <option value="us">{{ lexicon('opt_Setup_LocaleUs', 'American English (us)') }}</option>
                            <option value="auto">{{ lexicon('opt_Setup_LocaleAuto', 'Auto-Detect (Browser Default)') }}</option>
                        </x-metadata>
                        <span x-show="hasMatureLsv" x-cloak class="text-xs text-warning">
                            {{ lexicon('hint_Setup_AgeLocked18', 'Locked at 18+ while any L-S-V ceiling is set to 3.') }}
                        </span>
                    </div>
                    <x-metadata type="select"
                                name="minimum_joining_age"
                                xModel="form.minimum_joining_age"
                                :label="lexicon('label_Setup_MinimumJoiningAge', 'Minimum Joining Age')">
                        <option value="13" :disabled="hasMatureLsv">{{ lexicon('option_Config_Age13', '13+ (COPPA / GDPR Hard Floor)') }}</option>
                        <option value="16" :disabled="hasMatureLsv">{{ lexicon('option_Config_Age16', '16+ (UK / EU Digital Consent)') }}</option>
                        <option value="18">{{ lexicon('option_Config_Age18', '18+ (Adults Only)') }}</option>
                    </x-metadata>

                    <x-metadata type="text"
                                name="ai_policy_rating"
                                xModel="form.ai_policy_rating"
                                :label="lexicon('label_Setup_AiPolicyRating', 'Site R-S-V AI Policy Rating')"
                                :placeholder="'0-0-0'" />
                </div>

                <div class="grid grid-cols-1 md-grid-cols-3 gap-md">
                    <x-metadata type="select"
                                name="rating_language_max"
                                @change="syncMinimumAgeWithLsv()"
                                xModel="form.rating_language_max"
                                :label="lexicon('label_Setup_RatingL', 'Site L-S-V: Language Ceiling')">
                        <option value="0">0 — Clean / All Ages</option>
                        <option value="1">1 — Mild</option>
                        <option value="2">2 — Moderate</option>
                        <option value="3">3 — Mature / Explicit</option>
                    </x-metadata>

                    <x-metadata type="select"
                                name="rating_sex_max"
                                @change="syncMinimumAgeWithLsv()"
                                xModel="form.rating_sex_max"
                                :label="lexicon('label_Setup_RatingS', 'Site L-S-V: Romance / Sexual Ceiling')">
                        <option value="0">0 — None / All Ages</option>
                        <option value="1">1 — Mild / Fade to Black</option>
                        <option value="2">2 — Moderate</option>
                        <option value="3">3 — Mature / Explicit</option>
                    </x-metadata>

                    <x-metadata type="select"
                                name="rating_violence_max"
                                @change="syncMinimumAgeWithLsv()"
                                xModel="form.rating_violence_max"
                                :label="lexicon('label_Setup_RatingV', 'Site L-S-V: Violence Ceiling')">
                        <option value="0">0 — Minimal / Cartoon</option>
                        <option value="1">1 — Mild Action</option>
                        <option value="2">2 — Moderate Combat</option>
                        <option value="3">3 — Graphic / Mature</option>
                    </x-metadata>
                </div> 

                {{-- [FUTURE: 5.3B.6/7.11 | Feature Pack Presets] Render starting Feature Pack preset selector and pack_manifest.json hydration options here. --}}

                <div class="border-t-actions pt-4 grid grid-cols-1 md-grid-cols-2 gap-md">
                    <x-metadata type="text"
                                name="admin_name"
                                xModel="form.admin_name"
                                :label="lexicon('label_Setup_AdminName', 'Webmaster Display Name')"
                                :required="true" />

                    <x-metadata type="text"
                                name="admin_email"
                                xModel="form.admin_email"
                                :label="lexicon('label_Setup_AdminEmail', 'Webmaster Email Address')"
                                :required="true" />

                    <x-metadata type="password"
                                name="password"
                                xModel="form.password"
                                :label="lexicon('label_Setup_Password', 'Webmaster Password')"
                                :required="true" />

                    <x-metadata type="password"
                                name="password_confirmation"
                                xModel="form.password_confirmation"
                                :label="lexicon('label_Setup_PasswordConfirm', 'Confirm Password')"
                                :required="true" />
                </div>
            </div>

            {{-- Host Transfer / Re-Link Verification Fields --}}
            <div x-show="isRelinkMode" x-cloak class="grid grid-cols-1 md-grid-cols-2 gap-md">
                <x-metadata type="text"
                            name="relink_admin_email"
                            xModel="form.admin_email"
                            :label="lexicon('label_Setup_ExistingAdminEmail', 'Existing Webmaster Email Address')"
                            :required="true" />

                <x-metadata type="password"
                            name="relink_password"
                            xModel="form.password"
                            :label="lexicon('label_Setup_ExistingPassword', 'Existing Webmaster Password')"
                            :required="true" />
            </div>

            <div class="flex flex-row justify-between gap-sm pt-4">
                <x-button type="button"
                          variant="secondary"
                          icon="bi-arrow-left"
                          @click="nextStep(2)">
                    {{ lexicon('btn_common_Back', 'Back') }}
                </x-button>

                <x-button type="button"
                          variant="primary"
                          icon="bi-check-lg"
                          x-bind:disabled="isSubmitting"
                          @click="completeSetup()">
                    <span x-show="!isSubmitting"
                          x-text="isRelinkMode ? '{{ addslashes(lexicon('btn_Setup_CompleteRelink', 'Verify & Re-Link Installation')) }}' : '{{ addslashes(lexicon('btn_Setup_Complete', 'Complete Installation')) }}'"></span>
                    <span x-show="isSubmitting" x-cloak>{{ lexicon('msg_Setup_Finalising', 'Finalising Installation...') }}</span>
                </x-button>
            </div>
        </x-tab>
    </div>
</div>
@endsection