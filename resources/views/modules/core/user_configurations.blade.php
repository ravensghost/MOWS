{{-- resources/views/modules/core/user_configurations.blade.php --}}
{{--
@ModuleManifest({
    "module_title": "User Configurations",
    "description": "Per-user skin, language, reading font, timezone, accessibility, notification, and panel-state preferences.",
    "icon": "bi-sliders",
    "fields": {
        "title": { "type": "text", "label": "Module Title", "default": "User Configurations" }
    }
})
--}}
@php
    $authUser = auth()->user();
    $rawTitle = trim((string) ($moduleSettings['title'] ?? ''));
    $moduleTitle = $rawTitle !== ''
        ? $rawTitle
        : lexicon('label_UserConfig_ModuleTitle', 'User Configurations');

    $configService = app(\App\Services\ConfigurationService::class);
    $themeGovernance = strtolower(trim((string) $configService->get('theme_governance', 'user_choice')));
    $canChooseSkin = $themeGovernance === 'user_choice';

    // Prefer hydrator-supplied active skins when available; fall back to a single indexed read so new skins appear immediately
    $activeSkins = $hydratedData['active_skins'] ?? null;
    if ($authUser && ! ($activeSkins instanceof \Illuminate\Support\Collection) && ! is_array($activeSkins)) {
        $activeSkins = \App\Models\ThematicBinding::query()
            ->where('is_active', true)
            ->orderBy('binding_title')
            ->get(['directory_name', 'binding_title']);
    }
    $activeSkins = collect($activeSkins ?? []);

    $installedLocales = $hydratedData['installed_locales'] ?? app(\App\Services\LexiconService::class)->installedLocales();
    $installedLocales = is_array($installedLocales) && $installedLocales !== [] ? array_values(array_unique($installedLocales)) : ['gb'];

    $installedFonts = \Illuminate\Support\Facades\Cache::rememberForever('fonts_manifest', static function (): array {
        $jsonPath = public_path('fonts/fonts.json');
        if (\Illuminate\Support\Facades\File::exists($jsonPath)) {
            $decoded = json_decode(\Illuminate\Support\Facades\File::get($jsonPath), true);
            if (is_array($decoded)) {
                return array_values(array_filter(array_map('strval', $decoded)));
            }
        }

        return ['Inter', 'Open Dyslexic'];
    });
    $installedFonts = is_array($installedFonts) ? $installedFonts : ['Inter', 'Open Dyslexic'];

    $timezones = \DateTimeZone::listIdentifiers();

    $selectedSkin = $authUser ? trim((string) $authUser->getAttr('selected_skin', '')) : '';
    $selectedShellMode = $authUser ? strtolower(trim((string) $authUser->getAttr('shell_colour_mode', 'auto'))) : 'auto';
    $selectedLocale = $authUser ? strtolower(trim((string) $authUser->getAttr('lexicon_version', ''))) : '';
    $selectedFont = $authUser ? trim((string) $authUser->getAttr('reading_font', '')) : '';
    $selectedTimezone = $authUser ? trim((string) $authUser->getAttr('timezone', '')) : '';
    $selectedFontScale = $authUser ? trim((string) $authUser->getAttr('ui_font_scale', '100')) : '100';
    $selectedWidthOverride = $authUser ? strtolower(trim((string) $authUser->getAttr('container_width_override', 'default'))) : 'default';
    $selectedTabState = $authUser ? strtolower(trim((string) $authUser->getAttr('tab_default_state', 'default'))) : 'default';

    $compactChrome = $authUser && $authUser->getAttr('compact_chrome', '0') === '1';
    $highVisibilityFocus = $authUser && $authUser->getAttr('high_visibility_focus', '0') === '1';
    $disableAlertTinting = $authUser && $authUser->getAttr('disable_alert_tinting', '0') === '1';

    $notifyOnsite = $authUser && $authUser->getAttr('notifications_onsite_enabled', '1') === '1';
    $notifyEmail = $authUser && $authUser->getAttr('notifications_email_enabled', '1') === '1';
    $notifyPbem = $authUser && $authUser->getAttr('notifications_pbem_enabled', '0') === '1';

    $canBypassShield = $authUser && $authUser->can('bypass_content_shield');
    $contentShieldBypass = $authUser && (bool) $authUser->content_shield_bypass;

    $packSettingsSections = $authUser
        ? app(\App\Services\PackBridgeService::class)->resolveUserSettingsSections($authUser)
        : [];
    $gdprExportEnabled = app(\App\Services\GdprExportService::class)->isEnabled();
@endphp

@guest
    <x-tab type="panel" :title="$moduleTitle" icon="bi-sliders">
        <x-alert type="info" :lock-state="true">
            {{ lexicon('msg_UserConfig_SignInRequired', 'Please sign in to manage your personal preferences and accessibility settings.') }}
        </x-alert>
    </x-tab>
@else
    <div class="stack-md w-full">
        <x-tab type="accordion"
            :title="$moduleTitle"
            icon="bi-sliders"
            :open="true"
            state-key="core_user_configurations">
            <x-meta type="default"
                id="user-configurations-form"
                :action="route('profile.configurations.update')"
                method="PATCH">

                {{-- 1. Appearance, Language, Typography & Timezone --}}
                <x-tab type="sub"
                    :title="lexicon('label_UserConfig_AppearanceAndLocale', 'Appearance, Language & Timezone')"
                    icon="bi-palette">
                    <div class="cols-2">
                        @if($canChooseSkin)
                            <x-metadata type="select"
                                id="user_cfg_selected_skin"
                                name="selected_skin"
                                :label="lexicon('label_UserConfig_PreferredSkin', 'Preferred Skin / Theme')"
                                :tooltip="lexicon('tooltip_UserConfig_PreferredSkin', 'Choose your personal visual theme from active installed skins')">
                                <option value="" @selected($selectedSkin === '')>
                                    {{ lexicon('opt_UserConfig_SiteDefaultSkin', 'Site Global Default') }}
                                </option>
                                @foreach($activeSkins as $skin)
                                    @php
                                        $skinDir = is_array($skin) ? (string) ($skin['directory_name'] ?? '') : (string) ($skin->directory_name ?? '');
                                        $skinTitle = is_array($skin) ? (string) ($skin['binding_title'] ?? $skinDir) : (string) ($skin->binding_title ?? $skinDir);
                                    @endphp
                                    @if($skinDir !== '')
                                        <option value="{{ $skinDir }}" @selected($selectedSkin === $skinDir)>
                                            {{ $skinTitle }}
                                        </option>
                                    @endif
                                @endforeach
                            </x-metadata>
                        @else
                            <x-metadata type="readonly"
                                :label="lexicon('label_UserConfig_PreferredSkin', 'Preferred Skin / Theme')">
                                {{ lexicon('msg_UserConfig_SkinLockedBySite', 'Managed globally by the site Webmaster.') }}
                            </x-metadata>
                        @endif

                        <x-metadata type="select"
                            id="user_cfg_shell_colour_mode"
                            name="shell_colour_mode"
                            :label="lexicon('label_UserConfig_ShellColourMode', 'Light / Dark Mode Preference')"
                            :tooltip="lexicon('tooltip_UserConfig_ShellColourMode', 'Select whether paired skins follow your system preference, light mode, or dark mode')">
                            <option value="auto" @selected($selectedShellMode === 'auto')>
                                {{ lexicon('opt_UserConfig_ModeAuto', 'Auto (Follow System)') }}
                            </option>
                            <option value="light" @selected($selectedShellMode === 'light')>
                                {{ lexicon('opt_UserConfig_ModeLight', 'Light') }}
                            </option>
                            <option value="dark" @selected($selectedShellMode === 'dark')>
                                {{ lexicon('opt_UserConfig_ModeDark', 'Dark') }}
                            </option>
                        </x-metadata>

                        <x-metadata type="select"
                            id="user_cfg_lexicon_version"
                            name="lexicon_version"
                            :label="lexicon('label_UserConfig_PreferredLocale', 'Preferred Language / Locale')"
                            :tooltip="lexicon('tooltip_UserConfig_PreferredLocale', 'Choose your interface language from locales installed on this server')">
                            <option value="" @selected($selectedLocale === '')>
                                {{ lexicon('opt_UserConfig_SiteDefaultLocale', 'Site Default Language') }}
                            </option>
                            @foreach($installedLocales as $localeCode)
                                @php $cleanCode = strtolower(trim((string) $localeCode)); @endphp
                                <option value="{{ $cleanCode }}" @selected($selectedLocale === $cleanCode)>
                                    {{ strtoupper($cleanCode) }}
                                </option>
                            @endforeach
                        </x-metadata>

                        <x-metadata type="select"
                            id="user_cfg_reading_font"
                            name="reading_font"
                            :label="lexicon('label_UserConfig_ReadingFont', 'Preferred Reading Font')"
                            :tooltip="lexicon('tooltip_UserConfig_ReadingFont', 'Select a self-hosted typeface (such as Open Dyslexic) for comfortable reading')"
                            x-init="window.Select && window.Select.init($el, { create: false })">
                            <option value="" @selected($selectedFont === '')>
                                {{ lexicon('opt_UserConfig_DefaultFont', 'Skin Default Font') }}
                            </option>
                            @foreach($installedFonts as $fontFamily)
                                <option value="{{ $fontFamily }}" @selected($selectedFont === $fontFamily)>
                                    {{ $fontFamily }}
                                </option>
                            @endforeach
                        </x-metadata>
                    </div>

                    <x-metadata type="select"
                        id="user_cfg_timezone"
                        name="timezone"
                        :label="lexicon('label_UserConfig_Timezone', 'Preferred Timezone')"
                        :tooltip="lexicon('tooltip_UserConfig_Timezone', 'Convert real-world system dates and schedules into your local timezone')"
                        x-init="window.Select && window.Select.init($el, { create: false })">
                        <option value="" @selected($selectedTimezone === '')>
                            {{ lexicon('opt_UserConfig_ServerDefaultTimezone', 'Server Default Timezone') }} ({{ config('app.timezone', 'UTC') }})
                        </option>
                        @foreach($timezones as $tz)
                            <option value="{{ $tz }}" @selected($selectedTimezone === $tz)>
                                {{ $tz }}
                            </option>
                        @endforeach
                    </x-metadata>
                </x-tab>

                {{-- 2. Accessibility, Display Scaling & Panel Persistence --}}
                <x-tab type="sub"
                    :title="lexicon('label_UserConfig_AccessibilityAndDisplay', 'Accessibility, Display & Panel Behaviour')"
                    icon="bi-universal-access-circle">
                    <div class="cols-3">
                        <x-metadata type="select"
                            id="user_cfg_ui_font_scale"
                            name="ui_font_scale"
                            :label="lexicon('label_UserConfig_UiFontScale', 'UI Font Scale')"
                            :tooltip="lexicon('tooltip_UserConfig_UiFontScale', 'Scale interface typography for distance or low-vision reading')">
                            <option value="100" @selected($selectedFontScale === '100')>
                                {{ lexicon('opt_UserConfig_Scale100', '100% (Default)') }}
                            </option>
                            <option value="112.5" @selected($selectedFontScale === '112.5')>
                                {{ lexicon('opt_UserConfig_Scale112', '112.5% (Medium)') }}
                            </option>
                            <option value="125" @selected($selectedFontScale === '125')>
                                {{ lexicon('opt_UserConfig_Scale125', '125% (Large)') }}
                            </option>
                            <option value="150" @selected($selectedFontScale === '150')>
                                {{ lexicon('opt_UserConfig_Scale150', '150% (Extra Large)') }}
                            </option>
                        </x-metadata>

                        <x-metadata type="select"
                            id="user_cfg_container_width_override"
                            name="container_width_override"
                            :label="lexicon('label_UserConfig_ContainerWidth', 'Layout Width Override')"
                            :tooltip="lexicon('tooltip_UserConfig_ContainerWidth', 'Override page container width unless a page is width-locked')">
                            <option value="default" @selected($selectedWidthOverride === 'default')>
                                {{ lexicon('opt_UserConfig_WidthDefault', 'Page Default') }}
                            </option>
                            <option value="full" @selected($selectedWidthOverride === 'full')>
                                {{ lexicon('opt_UserConfig_WidthFull', 'Always Full Width') }}
                            </option>
                            <option value="boxed" @selected($selectedWidthOverride === 'boxed')>
                                {{ lexicon('opt_UserConfig_WidthBoxed', 'Always Boxed') }}
                            </option>
                        </x-metadata>

                        <x-metadata type="select"
                            id="user_cfg_tab_default_state"
                            name="tab_default_state"
                            :label="lexicon('label_UserConfig_TabDefaultState', 'Accordion & Tab Default State')"
                            :tooltip="lexicon('tooltip_UserConfig_TabDefaultState', 'Choose how accordions, tabs, and navigation groups open across the platform')">
                            <option value="default" @selected($selectedTabState === 'default')>
                                {{ lexicon('opt_UserConfig_TabDefault', 'Page Default') }}
                            </option>
                            <option value="open" @selected($selectedTabState === 'open')>
                                {{ lexicon('opt_UserConfig_TabOpen', 'Always Open') }}
                            </option>
                            <option value="closed" @selected($selectedTabState === 'closed')>
                                {{ lexicon('opt_UserConfig_TabClosed', 'Always Closed') }}
                            </option>
                            <option value="remember" @selected($selectedTabState === 'remember')>
                                {{ lexicon('opt_UserConfig_TabRemember', 'Remember Last State') }}
                            </option>
                        </x-metadata>
                    </div>

                    <div class="stack-sm">
                        <x-tab type="sub" layout="row">
                            <div class="stack-xs">
                                <span class="text-xs font-bold text-h">{{ lexicon('label_UserConfig_CompactChrome', 'Compact Header & Toolbar Chrome') }}</span>
                                <span class="text-xs text-muted">{{ lexicon('msg_UserConfig_CompactChromeHint', 'Reduces vertical padding on headers and action bars whilst preserving readable text and click targets.') }}</span>
                            </div>
                            <x-metadata type="hidden" name="compact_chrome" value="0" />
                            <x-metadata type="checkbox"
                                id="user_cfg_compact_chrome"
                                name="compact_chrome"
                                value="1"
                                :checked="$compactChrome"
                                :tooltip="lexicon('tooltip_UserConfig_CompactChrome', 'Toggle compact vertical chrome padding')" />
                        </x-tab>

                        <x-tab type="sub" layout="row">
                            <div class="stack-xs">
                                <span class="text-xs font-bold text-h">{{ lexicon('label_UserConfig_HighVisFocus', 'High-Visibility Focus Outlines') }}</span>
                                <span class="text-xs text-muted">{{ lexicon('msg_UserConfig_HighVisFocusHint', 'Applies a thicker, high-contrast keyboard focus ring across buttons, links, and form fields.') }}</span>
                            </div>
                            <x-metadata type="hidden" name="high_visibility_focus" value="0" />
                            <x-metadata type="checkbox"
                                id="user_cfg_high_visibility_focus"
                                name="high_visibility_focus"
                                value="1"
                                :checked="$highVisibilityFocus"
                                :tooltip="lexicon('tooltip_UserConfig_HighVisFocus', 'Toggle enhanced focus outlines')" />
                        </x-tab>

                        <x-tab type="sub" layout="row">
                            <div class="stack-xs">
                                <span class="text-xs font-bold text-h">{{ lexicon('label_UserConfig_DisableAlertTinting', 'Disable Alert Lighting & Ambient Pulses') }}</span>
                                <span class="text-xs text-muted">{{ lexicon('msg_UserConfig_DisableAlertTintingHint', 'Keep a static, untinted reading view even when site-wide ambient condition lighting is active.') }}</span>
                            </div>
                            <x-metadata type="hidden" name="disable_alert_tinting" value="0" />
                            <x-metadata type="checkbox"
                                id="user_cfg_disable_alert_tinting"
                                name="disable_alert_tinting"
                                value="1"
                                :checked="$disableAlertTinting"
                                :tooltip="lexicon('tooltip_UserConfig_DisableAlertTinting', 'Opt out of ambient condition colour washes and pulse animations')" />
                        </x-tab>
                    </div>
                </x-tab>

                {{-- 3. Notification Opt-Ins & Content Governance --}}
                <x-tab type="sub"
                    :title="lexicon('label_UserConfig_NotificationsAndContent', 'Notifications & Content Governance')"
                    icon="bi-bell">
                    <div class="stack-sm">
                        <x-tab type="sub" layout="row">
                            <div class="stack-xs">
                                <span class="text-xs font-bold text-h">{{ lexicon('label_UserConfig_NotifyOnsite', 'On-Site Alerts') }}</span>
                                <span class="text-xs text-muted">{{ lexicon('msg_UserConfig_NotifyOnsiteHint', 'Receive on-site notification badges and alert indicators whilst signed in.') }}</span>
                            </div>
                            <x-metadata type="hidden" name="notifications_onsite_enabled" value="0" />
                            <x-metadata type="checkbox"
                                id="user_cfg_notifications_onsite_enabled"
                                name="notifications_onsite_enabled"
                                value="1"
                                :checked="$notifyOnsite"
                                :tooltip="lexicon('tooltip_UserConfig_NotifyOnsite', 'Toggle on-site alerts')" />
                        </x-tab>

                        <x-tab type="sub" layout="row">
                            <div class="stack-xs">
                                <span class="text-xs font-bold text-h">{{ lexicon('label_UserConfig_NotifyEmail', 'Email Notifications') }}</span>
                                <span class="text-xs text-muted">{{ lexicon('msg_UserConfig_NotifyEmailHint', 'Allow the platform to send account notices and subscribed updates to your email address.') }}</span>
                            </div>
                            <x-metadata type="hidden" name="notifications_email_enabled" value="0" />
                            <x-metadata type="checkbox"
                                id="user_cfg_notifications_email_enabled"
                                name="notifications_email_enabled"
                                value="1"
                                :checked="$notifyEmail"
                                :tooltip="lexicon('tooltip_UserConfig_NotifyEmail', 'Toggle email notification delivery')" />
                        </x-tab>

                        <x-tab type="sub" layout="row">
                            <div class="stack-xs">
                                <span class="text-xs font-bold text-h">{{ lexicon('label_UserConfig_NotifyPbem', 'PBEM / Mailing List Delivery') }}</span>
                                <span class="text-xs text-muted">{{ lexicon('msg_UserConfig_NotifyPbemHint', 'Opt in to mailing list dispatch relays when enabled by the community.') }}</span>
                            </div>
                            <x-metadata type="hidden" name="notifications_pbem_enabled" value="0" />
                            <x-metadata type="checkbox"
                                id="user_cfg_notifications_pbem_enabled"
                                name="notifications_pbem_enabled"
                                value="1"
                                :checked="$notifyPbem"
                                :tooltip="lexicon('tooltip_UserConfig_NotifyPbem', 'Toggle PBEM mailing list preferences')" />
                        </x-tab>

                        @if($canBypassShield)
                        <x-tab type="sub" layout="row">
                            <div class="stack-xs">
                                <span class="text-xs font-bold text-h">{{ lexicon('label_Profile_ContentShieldBypass', 'Auto-Bypass Mature Content Shield') }}</span>
                                <span class="text-xs text-muted">{{ lexicon('msg_Profile_ContentShieldHint', 'Automatically reveal mature content without clicking warning gates.') }}</span>
                            </div>
                            <x-metadata type="hidden" name="content_shield_bypass" value="0" />
                            <x-metadata type="checkbox"
                                id="user_cfg_content_shield_bypass"
                                name="content_shield_bypass"
                                value="1"
                                :checked="$contentShieldBypass"
                                :tooltip="lexicon('tooltip_Profile_ContentShieldBypass', 'Toggle automatic bypass of mature content warning shields')" />
                        </x-tab>
                    @endif
                </div>
            </x-tab>

            <x-slot:bottom>
                <x-button type="submit"
                    variant="primary"
                    icon="bi-save"
                    :tooltip="lexicon('tooltip_UserConfig_SavePreferences', 'Save your personal preferences and accessibility settings')">
                    {{ lexicon('btn_common_SaveChanges', 'Save Changes') }}
                </x-button>
            </x-slot:bottom>
        </x-meta>
    </x-tab>

    {{-- Self-Service GDPR Data Portability Export (ZIP) --}}
    <x-tab type="accordion"
        :title="lexicon('label_UserConfig_GdprExportTitle', 'Export My Data & Stories (GDPR Portability)')"
        icon="bi-file-earmark-zip"
        :open="false"
        state-key="core_user_gdpr_export">
        <div class="stack-md">
            <span class="text-sm text-muted block">
                {{ lexicon('msg_UserConfig_GdprExportDescription', 'Download a portable ZIP archive containing your account details, preferences, non-secret security summary, owned Personae, authored Folios, and data from active Feature Packs. Password hashes, TOTP secrets, backup codes, and passkey keys are never included.') }}
            </span>

            @if(! $gdprExportEnabled)
                <x-alert type="warning"
                    icon="bi-lock-fill"
                    :lock-state="true"
                    :title="lexicon('label_Security_DemoModeNoticeTitle', 'Disabled in Demo Mode')">
                    {{ lexicon('msg_UserConfig_GdprExportDemoDisabled', 'Self-service data export is disabled in Demo Mode.') }}
                </x-alert>
            @else
                <x-meta type="default"
                    id="gdpr-export-form"
                    :action="route('profile.export')"
                    method="POST"
                    :ajax="false">
                    <x-slot:bottom>
                        <x-button type="submit"
                            variant="primary"
                            icon="bi-download"
                            :tooltip="lexicon('tooltip_UserConfig_DownloadGdprZip', 'Compile and download your personal data and stories as a ZIP archive')">
                            {{ lexicon('btn_UserConfig_DownloadGdprZip', 'Export My Data & Stories (.zip)') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            @endif
        </div>
    </x-tab>

    {{-- Package-Injected Preference Accordions (PackBridgeService::UserSettingsSectionProvider) --}}
    @foreach($packSettingsSections as $section)
        <x-tab type="accordion"
            :title="$section['title']"
            :icon="$section['icon']"
            :open="(bool) ($section['open'] ?? false)"
            :state-key="'user_config_pack:'.$section['id']">
            @include($section['view'], $section['data'] ?? [])
        </x-tab>
    @endforeach
</div>
@endguest