{{-- resources/views/layouts/app.blade.php --}}
@php
    $resolvedSkin = $currentSkin ?? 'default';
    $resolvedSiteTitle = $siteTitle ?? config('app.name', 'MOWS Engine');
    $runtimeFontsCssPath = public_path('fonts/fonts.css');
    $baseInsigniaCssPath = public_path('css/insignia.css');
    $baseDistinctionsCssPath = public_path('css/distinctions.css');
    $skinInsigniaCssPath = public_path('skins/' . $resolvedSkin . '/css/insignia.css');
    $skinDistinctionsCssPath = public_path('skins/' . $resolvedSkin . '/css/distinctions.css');

    // Project per-user display & low-vision accessibility preferences onto <html> (zero extra SQL queries, zero inline styles)
    $resolvedHtmlAttributes = is_array($htmlAttributes ?? null) ? $htmlAttributes : [];
    $authUser = auth()->user();

    if ($authUser && method_exists($authUser, 'getAttr')) {
        $uiFontScale = trim((string) $authUser->getAttr('ui_font_scale', '100'));
        if (in_array($uiFontScale, ['112.5', '125', '150'], true)) {
            $resolvedHtmlAttributes['data-ui-font-scale'] = $uiFontScale;
        }

        if ($authUser->getAttr('compact_chrome', '0') === '1') {
            $resolvedHtmlAttributes['data-compact-chrome'] = '1';
        }

        if ($authUser->getAttr('high_visibility_focus', '0') === '1') {
            $resolvedHtmlAttributes['data-high-visibility-focus'] = '1';
        }

        if ($authUser->getAttr('disable_alert_tinting', '0') === '1') {
            $resolvedHtmlAttributes['data-disable-alert-tinting'] = '1';
        }

        $readingFont = trim((string) $authUser->getAttr('reading_font', ''));
        if ($readingFont !== '') {
            $resolvedHtmlAttributes['data-reading-font'] = $readingFont;
        }

        $shellColourMode = strtolower(trim((string) $authUser->getAttr('shell_colour_mode', 'auto')));
        if (in_array($shellColourMode, ['light', 'dark'], true)) {
            $resolvedHtmlAttributes['data-shell-colour-mode'] = $shellColourMode;
        }
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    @foreach($resolvedHtmlAttributes as $attrName => $attrValue)
        {{ $attrName }}="{{ $attrValue }}"
    @endforeach>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @stack('meta')

    <title>@hasSection('title') @yield('title') - {{ $resolvedSiteTitle }} @else {{ $resolvedSiteTitle }} @endif</title>

    <link rel="icon" type="image/png" href="{{ asset('skins/' . $resolvedSkin . '/images/site/favicon.png') }}">

    {{-- Vite handles 3rd-party vendor styles & core CSS/JS --}}
    @vite([
        'resources/css/app.css',
        'resources/js/app.js',
    ])

    {{-- Runtime-writable font stylesheet (allows font_pack & conlang_studio to append @font-face rules without Vite) --}}
    @if(file_exists($runtimeFontsCssPath))
        <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}?v={{ filemtime($runtimeFontsCssPath) }}">
    @endif

    {{-- PackBridgeService::headAssets Socket --}}
    @foreach($headAssets ?? [] as $asset)
        @if(($asset['type'] ?? '') === 'stylesheet' && ! empty($asset['href']))
            <link rel="stylesheet" href="{{ $asset['href'] }}">
        @elseif(($asset['type'] ?? '') === 'script' && ! empty($asset['src']))
            <script src="{{ $asset['src'] }}" defer></script>
        @endif
    @endforeach

    {{-- [FUTURE: Track 2 | rpg_simming] Move insignia.css & distinctions.css into PackBridgeService::headAssets upon physical extraction. --}}
    @if(file_exists($baseInsigniaCssPath))
        <link rel="stylesheet" href="{{ asset('css/insignia.css') }}?v={{ filemtime($baseInsigniaCssPath) }}">
    @endif
    @if(file_exists($baseDistinctionsCssPath))
        <link rel="stylesheet" href="{{ asset('css/distinctions.css') }}?v={{ filemtime($baseDistinctionsCssPath) }}">
    @endif
    @if(file_exists($skinInsigniaCssPath))
        <link rel="stylesheet" href="{{ asset('skins/' . $resolvedSkin . '/css/insignia.css') }}?v={{ filemtime($skinInsigniaCssPath) }}">
    @endif
    @if(file_exists($skinDistinctionsCssPath))
        <link rel="stylesheet" href="{{ asset('skins/' . $resolvedSkin . '/css/distinctions.css') }}?v={{ filemtime($skinDistinctionsCssPath) }}">
    @endif

    @if(! empty($activeSkin?->custom_head_injection))
        {!! $activeSkin->custom_head_injection !!}
    @endif
</head>
<body class="bg-body text-p font-base min-h-screen flex flex-col"
    data-swal-success="{{ lexicon('label_common_Success', 'Success!') }}"
    data-i18n-success="{{ lexicon('label_common_Success', 'Success!') }}"
    data-i18n-error="{{ lexicon('label_common_Error', 'Error') }}"
    data-i18n-confirm="{{ lexicon('btn_common_Confirm', 'Yes, proceed') }}"
    data-i18n-cancel="{{ lexicon('btn_common_Cancel', 'Cancel') }}"
    data-i18n-network-error="{{ lexicon('msg_common_NetworkError', 'An unexpected network error occurred.') }}"
    data-i18n-please-wait="{{ lexicon('msg_common_PleaseWait', 'Please wait...') }}"
    data-client-error-reporting="{{ in_array(strtolower(trim((string) ($globalSettings['client_error_reporting_enabled'] ?? '0'))), ['1', 'true', 'yes', 'enabled', 'on'], true) ? '1' : '0' }}">

    @auth
        @php
            $authenticatedUser = auth()->user();
            $requiresPasswordChange = $authenticatedUser?->requiresPasswordChange() ?? false;
            $requiresMfaEnrolment = empty($emergencySessionActive)
                && ! $requiresPasswordChange
                && $authenticatedUser instanceof \App\Models\User
                && app(\App\Services\TotpMfaService::class)->userRequiresMfaEnrolment($authenticatedUser);
        @endphp

        @if(! empty($emergencySessionActive))
            <div class="w-full max-w-container mx-auto px-container pt-4">
                <x-alert type="warning"
                    icon="bi-shield-exclamation"
                    :lock-state="true"
                    :title="lexicon('label_Security_EmergencySessionActive', 'Break-Glass Emergency Webmaster Session Active')">
                    {{ lexicon('msg_Security_EmergencySessionBanner', 'Temporary Webmaster privileges are active for this session only.') }}
                    ({{ $emergencySessionRemainingMinutes ?? 30 }} {{ lexicon('label_common_MinutesRemaining', 'min remaining') }})

                    <x-slot:actions>
                        <x-button href="{{ route('admin.users.index') }}"
                            variant="secondary"
                            size="sm"
                            icon="bi-people"
                            :tooltip="lexicon('tooltip_Security_OpenUserManagement', 'Open User Management to restore Webmaster roles')">
                            {{ lexicon('admin_label_Users', 'User Management') }}
                        </x-button>

                        <x-meta :action="route('auth.emergency.end')"
                            method="POST"
                            class="w-auto">
                            <x-button type="submit"
                                variant="danger"
                                size="sm"
                                icon="bi-shield-x"
                                :tooltip="lexicon('tooltip_Security_EndEmergencySession', 'Immediately revoke temporary emergency Webmaster privileges')">
                                {{ lexicon('btn_Security_EndEmergencySession', 'End Emergency Session') }}
                            </x-button>
                        </x-meta>
                    </x-slot:actions>
                </x-alert>
            </div>
        @endif

        @if($requiresPasswordChange)
            <div class="w-full max-w-container mx-auto px-container pt-4">
                <x-alert type="warning"
                    icon="bi-key-fill"
                    :lock-state="true"
                    :title="lexicon('label_Security_PasswordChangeRequired', 'Temporary Password Active — Update Required')">
                    {{ lexicon('msg_Security_ForcePasswordChangeBanner', 'An administrator issued a temporary password for your account. Please set a new private password on your Dashboard before navigating elsewhere.') }}

                    @unless(request()->routeIs('dashboard'))
                        <x-slot:actions>
                            <x-button href="{{ route('dashboard') }}"
                                variant="primary"
                                size="sm"
                                icon="bi-person-lock"
                                :tooltip="lexicon('tooltip_Security_GoToDashboardPassword', 'Open your Dashboard to update your password')">
                                {{ lexicon('btn_Security_UpdatePasswordNow', 'Update Password') }}
                            </x-button>
                        </x-slot:actions>
                    @endunless
                </x-alert>
            </div>
        @endif

        @if($requiresMfaEnrolment)
            <div class="w-full max-w-container mx-auto px-container pt-4">
                <x-alert type="danger"
                    icon="bi-shield-exclamation"
                    :lock-state="true"
                    :title="lexicon('label_Security_MfaRequiredBannerTitle', 'Multi-Factor Authentication Required')">
                    {{ lexicon('msg_Security_MfaEnrolmentRequired', 'Your role requires Multi-Factor Authentication. Please enrol an authenticator app (TOTP) or a WebAuthn passkey on your Dashboard before continuing.') }}

                    @unless(request()->routeIs('dashboard'))
                        <x-slot:actions>
                            <x-button href="{{ route('dashboard') }}"
                                variant="primary"
                                size="sm"
                                icon="bi-shield-lock"
                                :tooltip="lexicon('tooltip_Security_GoToDashboardMfa', 'Open your Dashboard to set up a passkey or authenticator app')">
                                {{ lexicon('btn_Security_SetupMfaNow', 'Set Up MFA') }}
                            </x-button>
                        </x-slot:actions>
                    @endunless
                </x-alert>
            </div>
        @endif
    @endauth

    {{-- Full-Page 7-Slot Grid Mount Point (Strict No-Fallback Rule: zero hardcoded shell includes) --}}
    @yield('content')

    {{-- Global Position-Fixed Overlays --}}
    @includeIf('layouts.partials.alerts')

    {{-- PackBridgeService::globalOverlays Socket --}}
    @foreach($globalOverlays ?? [] as $overlay)
        @if(! empty($overlay['view']))
            @include($overlay['view'], $overlay['data'] ?? [])
        @endif
    @endforeach

    {{-- [FUTURE: Track 2 | correspondence_studio & writing_studio] Move correspondence and folio modals into PackBridgeService::globalOverlays upon physical extraction. --}}
    @auth
        <x-modal type="correspondence"
            :myCharacters="$myCharacters ?? collect()"
            :users="$users ?? collect()"
            :characters="$characters ?? collect()"
            :threads="$threads ?? collect()" />

        <x-modal type="folio"
            :activeBooks="$activeBooks ?? collect()"
            :allCharacters="$allCharacters ?? collect()"
            :languageRatings="$languageRatings ?? collect()"
            :sexRatings="$sexRatings ?? collect()"
            :violenceRatings="$violenceRatings ?? collect()" />
    @endauth

    @guest
        <x-modal type="auth" />

        @if(session('open_auth_modal'))
            @php
                $requestedAuthView = in_array(session('open_auth_modal'), ['login', 'register', 'forgot', 'mfa'], true)
                    ? session('open_auth_modal')
                    : 'login';
            @endphp
            <div x-data
                x-init="$nextTick(() => $dispatch('open-auth', { view: '{{ $requestedAuthView }}' }))"></div>
        @endif
    @endguest

    @stack('scripts')
</body>
</html>