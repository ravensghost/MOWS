{{-- resources/views/layouts/app.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @stack('meta')

    <!-- Lexicon-Integrated Book Title with Fallback -->
    <title>@hasSection('title') @yield('title') - {{ config('app.name', 'MOWS') }} @else {{ config('app.name', 'MOWS') }} @endif</title>

    @php
        $currentSkin = $activeSkin?->directory_name ?? ($skinSettings['active_skin'] ?? 'default');
        $themeCssPath = public_path('skins/' . $currentSkin . '/css/theme.css');
        $themeVersion = file_exists($themeCssPath) ? filemtime($themeCssPath) : time();

        $baseInsigniaCssPath = public_path('css/insignia.css');
        $baseDistinctionsCssPath = public_path('css/distinctions.css');
        $skinInsigniaCssPath = public_path('skins/' . $currentSkin . '/css/insignia.css');
        $skinDistinctionsCssPath = public_path('skins/' . $currentSkin . '/css/distinctions.css');
    @endphp

    <!-- Dynamic Skin Favicon -->
    <link rel="icon" type="image/png" href="{{ asset('skins/' . $currentSkin . '/images/site/favicon.png') }}">

    <!-- Skin CSS (Ready to uncomment when building is complete) -->
    <!-- <link rel="stylesheet" href="{{ asset('skins/' . $currentSkin . '/css/theme.css') }}?v={{ $themeVersion }}"> -->

    <!-- Vite handles 3rd-party vendor styles & core CSS/JS -->
    @vite([
        'resources/css/app.css',
        'resources/js/app.js',
    ])

    {{-- [FUTURE: Track 1 | Full-Page 7-Slot Grid & PackBridgeService] Render PackBridgeService::headAssets socket here (replacing hardcoded insignia.css and distinctions.css links when rpg_simming is extracted). --}}
    <!-- Global Badge & Insignia Base Stylesheets -->
    @if(file_exists($baseInsigniaCssPath))
        <link rel="stylesheet" href="{{ asset('css/insignia.css') }}?v={{ filemtime($baseInsigniaCssPath) }}">
    @endif
    @if(file_exists($baseDistinctionsCssPath))
        <link rel="stylesheet" href="{{ asset('css/distinctions.css') }}?v={{ filemtime($baseDistinctionsCssPath) }}">
    @endif

    <!-- Optional Active Skin Badge & Insignia Overrides -->
    @if(file_exists($skinInsigniaCssPath))
        <link rel="stylesheet" href="{{ asset('skins/' . $currentSkin . '/css/insignia.css') }}?v={{ filemtime($skinInsigniaCssPath) }}">
    @endif
    @if(file_exists($skinDistinctionsCssPath))
        <link rel="stylesheet" href="{{ asset('skins/' . $currentSkin . '/css/distinctions.css') }}?v={{ filemtime($skinDistinctionsCssPath) }}">
    @endif

    <!-- Dynamic Skin Dependencies (Fonts, Icons, etc.) -->
    @if(!empty($activeSkin?->custom_head_injection))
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
        @if(!empty($emergencySessionActive))
            <div class="w-full max-w-container mx-auto px-container pt-4">
                <x-alert type="warning"
                    icon="bi-shield-exclamation"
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

        @if(auth()->user()?->requiresPasswordChange())
            <div class="w-full max-w-container mx-auto px-container pt-4">
                <x-alert type="warning"
                    icon="bi-key-fill"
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
    @endauth

    {{-- [FUTURE: Track 1 | Full-Page 7-Slot Grid] Move header, nav, and footer partials into <x-grid-wrapper> reserved shell slots under the Strict No-Fallback Rule. --}}
    <div class="min-h-screen flex flex-col">
        @includeIf('layouts.partials.header')
        @includeFirst(['layouts.partials.table_of_contents', 'layouts.partials.navigation'])

        <main class="w-full max-w-container mx-auto px-container pt-6 pb-4 flex-grow mb-lg mt-lg">
            @yield('content')
        </main>
    </div>

    @includeIf('layouts.partials.footer')
    @includeIf('layouts.partials.alerts')

    {{-- [FUTURE: Track 1 | PackBridgeService] Render PackBridgeService::globalOverlays socket here (replacing hardcoded correspondence and folio modals when Packages are extracted). --}}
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
                $requestedAuthView = in_array(session('open_auth_modal'), ['login', 'register', 'forgot'], true)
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