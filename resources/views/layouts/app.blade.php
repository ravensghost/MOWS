{{-- resources/views/layouts/app.blade.php --}}
@php
    $resolvedSkin = $currentSkin ?? 'default';
    $resolvedSiteTitle = $siteTitle ?? config('app.name', 'MOWS Engine');
    $runtimeFontsCssPath = public_path('fonts/fonts.css');
    $baseInsigniaCssPath = public_path('css/insignia.css');
    $baseDistinctionsCssPath = public_path('css/distinctions.css');
    $skinInsigniaCssPath = public_path('skins/' . $resolvedSkin . '/css/insignia.css');
    $skinDistinctionsCssPath = public_path('skins/' . $resolvedSkin . '/css/distinctions.css');
    $skinThemeCssPath = public_path('skins/' . $resolvedSkin . '/css/theme.css');

    // Resolve bidirectional locale direction and reading mode
    $resolvedTextDirection = isset($activeTextDirection) && $activeTextDirection instanceof \App\Enums\TextDirection
        ? $activeTextDirection->value
        : \App\Enums\TextDirection::Ltr->value;

    $resolvedReadingWritingMode = (string) ($readingWritingMode ?? 'horizontal-tb');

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

        $userWritingMode = strtolower(trim((string) $authUser->getAttr('reading_writing_mode', '')));
        if (in_array($userWritingMode, ['horizontal-tb', 'vertical-rl'], true)) {
            $resolvedReadingWritingMode = $userWritingMode;
        }
    }

    $label = static fn (string $key, string $fallback): string => trans()->has($key) ? __($key) : $fallback;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      dir="{{ $resolvedTextDirection }}"
      data-reading-writing-mode="{{ $resolvedReadingWritingMode }}"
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

    {{-- Runtime-writable font stylesheet (allows Starter Packs & conlang_studio to append @font-face rules without Vite) --}}
    @if(file_exists($runtimeFontsCssPath))
        <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}?v={{ filemtime($runtimeFontsCssPath) }}">
    @endif

    {{-- Auto-built Skin Variables (@layer skin — never hand-coded) --}}
    @if(file_exists($skinThemeCssPath))
        <link rel="stylesheet" href="{{ asset('skins/' . $resolvedSkin . '/css/theme.css') }}?v={{ filemtime($skinThemeCssPath) }}">
    @endif

    {{-- Vite handles Tailwind CSS v4, Flux Free, and core JS --}}
    @vite([
        'resources/css/app.css',
        'resources/js/app.js',
    ])

    @livewireStyles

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
<body class="bg-body text-text-p font-sans min-h-screen flex flex-col"
      data-i18n-success="{{ $label('common.success', 'Success!') }}"
      data-i18n-error="{{ $label('common.error', 'Error') }}"
      data-i18n-confirm="{{ $label('common.confirm', 'Yes, proceed') }}"
      data-i18n-cancel="{{ $label('common.cancel', 'Cancel') }}"
      data-i18n-network-error="{{ $label('common.network_error', 'An unexpected network error occurred.') }}"
      data-i18n-please-wait="{{ $label('common.please_wait', 'Please wait...') }}"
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
            <div class="w-full max-w-site mx-auto px-4 pt-4">
                <x-warning-alert
                    icon="bi-shield-exclamation"
                    :title="$label('auth.emergency_session_active', 'Break-Glass Emergency Webmaster Session Active')">
                    {{ $label('auth.emergency_session_banner', 'Temporary Webmaster privileges are active for this session only.') }}
                    ({{ $emergencySessionRemainingMinutes ?? 30 }} {{ $label('common.minutes_remaining', 'min remaining') }})

                    <x-slot:actions>
                        <x-button href="/admin/users"
                                  variant="secondary"
                                  size="sm"
                                  icon="bi-people"
                                  :tooltip="$label('auth.open_user_management', 'Open User Management to restore Webmaster roles')">
                            {{ $label('admin.users', 'User Management') }}
                        </x-button>

                        <form action="{{ route('auth.emergency.end') }}" method="POST" class="inline-block">
                            @csrf
                            <x-button type="submit"
                                      variant="danger"
                                      size="sm"
                                      icon="bi-shield-x"
                                      :tooltip="$label('auth.end_emergency_session_tooltip', 'Immediately revoke temporary emergency Webmaster privileges')">
                                {{ $label('auth.end_emergency_session', 'End Emergency Session') }}
                            </x-button>
                        </form>
                    </x-slot:actions>
                </x-warning-alert>
            </div>
        @endif

        @if($requiresPasswordChange)
            <div class="w-full max-w-site mx-auto px-4 pt-4">
                <x-warning-alert
                    icon="bi-key-fill"
                    :title="$label('auth.password_change_required', 'Temporary Password Active — Update Required')">
                    {{ $label('auth.force_password_change_banner', 'An administrator issued a temporary password for your account. Please set a new private password on your Dashboard before navigating elsewhere.') }}

                    @unless(request()->routeIs('dashboard'))
                        <x-slot:actions>
                            <x-button href="{{ route('dashboard') }}"
                                      variant="primary"
                                      size="sm"
                                      icon="bi-person-lock"
                                      :tooltip="$label('auth.go_to_dashboard_password', 'Open your Dashboard to update your password')">
                                {{ $label('auth.update_password_now', 'Update Password') }}
                            </x-button>
                        </x-slot:actions>
                    @endunless
                </x-warning-alert>
            </div>
        @endif

        @if($requiresMfaEnrolment)
            <div class="w-full max-w-site mx-auto px-4 pt-4">
                <x-danger-alert
                    icon="bi-shield-exclamation"
                    :title="$label('auth.mfa_required_title', 'Multi-Factor Authentication Required')">
                    {{ $label('auth.mfa_enrolment_required', 'Your role requires Multi-Factor Authentication. Please enrol an authenticator app (TOTP) or a WebAuthn passkey on your Dashboard before continuing.') }}

                    @unless(request()->routeIs('dashboard'))
                        <x-slot:actions>
                            <x-button href="{{ route('dashboard') }}"
                                      variant="primary"
                                      size="sm"
                                      icon="bi-shield-lock"
                                      :tooltip="$label('auth.go_to_dashboard_mfa', 'Open your Dashboard to set up a passkey or authenticator app')">
                                {{ $label('auth.setup_mfa_now', 'Set Up MFA') }}
                            </x-button>
                        </x-slot:actions>
                    @endunless
                </x-danger-alert>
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

    {{-- [FUTURE: Track 2 | correspondence_studio & writing_studio] Mount correspondence and folio modals via PackBridgeService::globalOverlays upon physical extraction. --}}

    @guest
        <x-auth-modal />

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

    @livewireScripts
    @stack('scripts')
</body>
</html>