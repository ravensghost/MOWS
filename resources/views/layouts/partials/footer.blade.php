{{-- resources/views/layouts/partials/footer.blade.php --}}
@php
    $resolvedSiteTitle = (string) ($siteTitle ?? config('app.name', 'MOWS Engine'));
    $resolvedGlobalSkin = (string) ($globalSkinName ?? ($activeSkin?->binding_title ?? $activeSkin?->directory_name ?? 'default'));
    $resolvedUserSkin = (string) (($userSkinName ?? null) ?: (trans()->has('common.global_default') ? __('common.global_default') : 'Global Default'));
    $resolvedFooterSegments = $footerSegments ?? [];

    $sd = function_exists('world_date') ? world_date(now()) : now()->format('Y-m-d');
    $mappedReal = function_exists('real_date') ? real_date($sd) : now()->format('M d, Y');

    $label = static fn (string $key, string $fallback): string => trans()->has($key) ? __($key) : $fallback;
@endphp

<footer data-global-sync="footer" class="bg-panel-header border-t border-panel-border p-4 mt-auto w-full">
    <div class="w-full max-w-site mx-auto px-4 flex flex-wrap items-center justify-between gap-4">
        {{-- Identity, Dates, Server Time, Locale, Skins & Session Status --}}
        <span class="text-sm text-text-muted flex flex-wrap items-center gap-x-2 gap-y-1">
            <span>&copy; {{ date('Y') }} {{ $resolvedSiteTitle }}</span>
            <span aria-hidden="true">|</span>
            <span>
                {{ $label('common.powered_by', 'Powered by') }}
                <span class="font-bold text-text-h">MOWS</span>
                v{{ config('app.version', '1.0.0') }}
            </span>
            <span aria-hidden="true">|</span>
            <span class="inline-flex items-center gap-1"
                  x-tooltip="'{{ addslashes($label('common.tooltip_server_time', 'Current Server Date & Time')) }}'"
                  title="{{ $label('common.tooltip_server_time', 'Current Server Date & Time') }}">
                <i class="bi bi-calendar3" aria-hidden="true"></i>
                <span>{{ now()->format('M d, Y H:i T') }}</span>
            </span>
            <span aria-hidden="true">/</span>
            <span class="font-bold text-text-h inline-flex items-center gap-1">
                <i class="bi bi-stars" aria-hidden="true"></i>
                <span>{{ $sd }}</span>
            </span>
            <span aria-hidden="true">/</span>
            <span class="inline-flex items-center gap-1">
                <i class="bi bi-clock-history" aria-hidden="true"></i>
                <span>{{ $mappedReal }}</span>
            </span>
            <span aria-hidden="true">|</span>
            <span x-tooltip="'{{ addslashes($label('common.tooltip_active_language', 'Active Display Language')) }}'"
                  title="{{ $label('common.tooltip_active_language', 'Active Display Language') }}">
                {{ $label('common.language_short', 'Lang:') }} {{ strtoupper(app()->getLocale()) }}
            </span>
            <span aria-hidden="true">|</span>
            <span x-tooltip="'{{ addslashes($label('common.tooltip_active_skins', 'Global Default Skin & User Selected Skin')) }}'"
                  title="{{ $label('common.tooltip_active_skins', 'Global Default Skin & User Selected Skin') }}">
                {{ $label('common.global_skin', 'Global Skin:') }}
                <span class="font-bold text-text-h">{{ $resolvedGlobalSkin }}</span>
                /
                {{ $label('common.user_skin', 'User Skin:') }}
                <span class="font-bold text-text-h">{{ $resolvedUserSkin }}</span>
            </span>
            <span aria-hidden="true">|</span>
            <span>
                @auth
                    {{ $label('common.user', 'User:') }}
                    <span class="font-bold text-text-h">{{ auth()->user()->name }}</span>
                @else
                    {{ $label('common.status', 'Status:') }}
                    {{ $label('common.guest', 'Guest') }}
                @endauth
            </span>
        </span>

        {{-- Shared-Hosting Asset & Query Monitor (APP_DEBUG Only — Injected Live by TrackBookHits) --}}
        @if(config('app.debug'))
            {!! \App\Http\Middleware\TrackBookHits::PLACEHOLDER !!}
        @endif

        {{-- Footer Legal, Attribution & PackBridgeService::footerSegments Links --}}
        <span class="text-sm text-text-muted flex flex-wrap items-center gap-x-2 gap-y-1">
            <x-link href="/terms"
                    variant="muted"
                    :tooltip="$label('common.tooltip_terms', 'View Terms of Service')">
                {{ $label('common.terms_of_service', 'Terms of Service') }}
            </x-link>
            <span aria-hidden="true">|</span>
            <x-link href="/privacy"
                    variant="muted"
                    :tooltip="$label('common.tooltip_privacy', 'View Privacy Policy')">
                {{ $label('common.privacy_policy', 'Privacy Policy') }}
            </x-link>
            <span aria-hidden="true">|</span>
            <x-link href="/credits"
                    variant="muted"
                    :tooltip="$label('common.tooltip_credits', 'View Site Credits')">
                {{ $label('common.credits', 'Credits') }}
            </x-link>

            @foreach($resolvedFooterSegments as $segment)
                @if(! empty($segment['view']))
                    <span aria-hidden="true">|</span>
                    @include($segment['view'], $segment['data'] ?? [])
                @elseif(! empty($segment['href']) && ! empty($segment['label']))
                    <span aria-hidden="true">|</span>
                    <x-link :href="$segment['href']"
                            variant="muted"
                            :external="(bool) ($segment['external'] ?? false)"
                            :tooltip="$segment['tooltip'] ?? $segment['label']">
                        {{ $segment['label'] }}
                    </x-link>
                @endif
            @endforeach
        </span>
    </div>
</footer>