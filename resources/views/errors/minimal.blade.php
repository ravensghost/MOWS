{{-- resources/views/errors/minimal.blade.php --}}
@php
    $safeLexicon = static function (string $key, string $fallback): string {
        try {
            return function_exists('lexicon') ? (string) lexicon($key, $fallback) : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    };

    $appName = 'MOWS';
    try {
        $appName = (string) config('app.name', 'MOWS');
    } catch (\Throwable) {
        $appName = 'MOWS';
    }

    $currentSkin = 'default';
    $customHeadInjection = '';
    try {
        $currentSkin = $activeSkin?->directory_name ?? ($skinSettings['active_skin'] ?? 'default');
        $customHeadInjection = (string) ($activeSkin?->custom_head_injection ?? '');
    } catch (\Throwable) {
        $currentSkin = 'default';
    }

    $statusCode = trim($__env->yieldContent('code', '500'));
    $pageTitle = trim($__env->yieldContent('title', 'Error'));
    $pageMessage = trim($__env->yieldContent('message', 'An unexpected error occurred.'));

    $diagnostic = request()?->attributes?->get('error_diagnostic');
    $errorId = is_array($diagnostic) ? ($diagnostic['error_id'] ?? null) : null;

    $showAdminTrace = false;
    try {
        if (in_array($statusCode, ['500', '503'], true) && is_array($diagnostic)) {
            $diagService = app(\App\Services\ErrorDiagnosticsService::class);
            $showAdminTrace = $diagService->hasValidAdminDiagCookie(request());
        }
    } catch (\Throwable) {
        $showAdminTrace = false;
    }

    $viteAvailable = false;
    try {
        $viteAvailable = is_file(public_path('build/manifest.json')) || is_file(public_path('hot'));
    } catch (\Throwable) {
        $viteAvailable = false;
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale() ?: 'en') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    @stack('meta')

    <title>{{ $pageTitle }} ({{ $statusCode }}) - {{ $appName }}</title>

    @if(is_file(public_path('skins/' . $currentSkin . '/images/site/favicon.png')))
        <link rel="icon" type="image/png" href="{{ asset('skins/' . $currentSkin . '/images/site/favicon.png') }}">
    @endif

    @if($viteAvailable)
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif

    @if(is_file(public_path('skins/' . $currentSkin . '/css/theme.css')))
        <link rel="stylesheet" href="{{ asset('skins/' . $currentSkin . '/css/theme.css') }}">
    @endif

    @if($customHeadInjection !== '')
        {!! $customHeadInjection !!}
    @endif
</head>
<body class="bg-body text-p font-base min-h-screen flex flex-col items-center justify-center p-6">
    <div class="w-full max-w-lg mx-auto">
        <div class="bg-panel-body border-panel border-rounded shadow-panel overflow-hidden flex flex-col w-full">
            <div class="bg-panel-header text-h border-b-panel p-panel-header flex flex-row flex-wrap justify-between items-center gap-md">
                <span class="font-bold text-h flex flex-row items-center gap-sm">
                    <i class="bi bi-exclamation-octagon text-accent"></i>
                    <span>{{ $statusCode }} — {{ $pageTitle }}</span>
                </span>
                @if($errorId)
                    <span class="inline-block p-badge border-rounded-pill text-xs font-bold uppercase text-wider bg-badge-warning text-warning border-warning font-mono">
                        {{ $errorId }}
                    </span>
                @endif
            </div>

            <div class="p-panel-body flex flex-col items-center justify-center gap-md text-center">
                <span class="text-4xl font-bold text-accent font-mono">{{ $statusCode }}</span>
                <p class="text-sm text-p m-0">{{ $pageMessage }}</p>

                @if($errorId)
                    <p class="text-xs text-muted m-0">
                        {{ $safeLexicon('msg_common_ErrorReferenceHint', 'If this problem persists, please quote Reference ID') }}
                        <span class="font-mono font-bold text-h">{{ $errorId }}</span>.
                    </p>
                @endif

                <div class="border-t-actions pt-4 w-full flex flex-row flex-wrap items-center justify-center gap-sm">
                    @hasSection('actions')
                        @yield('actions')
                    @else
                        <a href="/" class="flex flex-row items-center justify-center gap-xs font-bold border-rounded cursor-pointer p-btn text-sm shadow-btn bg-primary text-h border-accent no-underline">
                            <i class="bi bi-house-door"></i>
                            <span>{{ $safeLexicon('btn_common_ReturnHome', 'Return Home') }}</span>
                        </a>
                    @endif
                </div>

                @if($showAdminTrace && is_array($diagnostic))
                    <details class="w-full text-left bg-panel-sub border-panel border-rounded p-3">
                        <summary class="text-xs font-bold text-accent uppercase text-wider cursor-pointer select-none">
                            {{ $safeLexicon('label_Diagnostics_AdminTrace', 'Admin Diagnostic Trace (Redacted)') }}
                        </summary>

                        <div class="flex flex-col gap-xs mt-2 text-xs font-mono text-p">
                            <div><span class="text-muted">Ref:</span> {{ $diagnostic['error_id'] ?? '' }}</div>
                            <div><span class="text-muted">Exception:</span> {{ $diagnostic['exception'] ?? '' }}</div>
                            <div><span class="text-muted">Message:</span> {{ $diagnostic['message'] ?? '' }}</div>
                            <div><span class="text-muted">Location:</span> {{ $diagnostic['file'] ?? '' }}:{{ $diagnostic['line'] ?? 0 }}</div>
                            <div><span class="text-muted">Request:</span> {{ $diagnostic['method'] ?? '' }} {{ $diagnostic['path'] ?? '' }}</div>
                            <div><span class="text-muted">Timestamp:</span> {{ $diagnostic['timestamp'] ?? '' }}</div>

                            @if(!empty($diagnostic['trace']))
                                <pre class="bg-body border-panel border-rounded p-3 text-xs font-mono text-muted overflow-x-auto m-0">{{ $diagnostic['trace'] }}</pre>
                            @endif
                        </div>
                    </details>
                @endif
            </div>
        </div>
    </div>
</body>
</html>