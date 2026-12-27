{{-- resources/views/layouts/partials/footer.blade.php --}}
@php
    $resolvedSiteTitle = $siteTitle ?? config('app.name', 'MOWS Engine');
    $resolvedGlobalSkin = $globalSkinName ?? ($activeSkin?->binding_title ?? $activeSkin?->directory_name ?? 'default');
    $resolvedUserSkin = ($userSkinName ?? null) ?: lexicon('label_ThematicBindings_StatusGlobalDefault', 'Global Default');
    $resolvedFooterSegments = $footerSegments ?? [];

    $sd = function_exists('world_date') ? world_date(now()) : now()->format('Y-m-d');
    $mappedReal = function_exists('real_date') ? real_date($sd) : now()->format('M d, Y');
@endphp

<footer data-global-sync="footer" class="bg-panel-header border-t-panel p-4 mt-auto w-full">
    <div class="w-full max-w-container mx-auto px-container bar-between">
        {{-- Identity, Dates, Server Time, Locale, Skins & Session Status --}}
        <span class="text-sm text-muted cluster-xs">
            <span>&copy; {{ date('Y') }} {{ lexicon('public_label_SiteTitle', $resolvedSiteTitle) }}</span>
            <span>|</span>
            <span>
                {{ lexicon('public_label_PoweredBy', 'Powered by') }}
                <span class="font-bold text-h">MOWS</span>
                v{{ config('app.version', '1.0.0') }}
            </span>
            <span>|</span>
            <span class="cluster-xs"
                  x-tooltip="'{{ addslashes(lexicon('tooltip_common_ServerTime', 'Current Server Date & Time')) }}'"
                  title="{{ lexicon('tooltip_common_ServerTime', 'Current Server Date & Time') }}">
                <i class="bi bi-calendar3" aria-hidden="true"></i>
                <span>{{ now()->format('M d, Y H:i T') }}</span>
            </span>
            <span>/</span>
            <span class="font-bold text-h cluster-xs">
                <i class="bi bi-stars" aria-hidden="true"></i>
                <span>{{ $sd }}</span>
            </span>
            <span>/</span>
            <span class="cluster-xs">
                <i class="bi bi-clock-history" aria-hidden="true"></i>
                <span>{{ $mappedReal }}</span>
            </span>
            <span>|</span>
            <span x-tooltip="'{{ addslashes(lexicon('tooltip_common_ActiveLanguage', 'Active Display Language')) }}'"
                  title="{{ lexicon('tooltip_common_ActiveLanguage', 'Active Display Language') }}">
                {{ lexicon('label_common_Language', 'Lang:') }} {{ strtoupper(app()->getLocale()) }}
            </span>
            <span>|</span>
            <span x-tooltip="'{{ addslashes(lexicon('tooltip_common_ActiveSkins', 'Global Default Skin & User Selected Skin')) }}'"
                  title="{{ lexicon('tooltip_common_ActiveSkins', 'Global Default Skin & User Selected Skin') }}">
                {{ lexicon('label_common_GlobalSkin', 'Global Skin:') }}
                <span class="font-bold text-h">{{ $resolvedGlobalSkin }}</span>
                /
                {{ lexicon('label_common_UserSkin', 'User Skin:') }}
                <span class="font-bold text-h">{{ $resolvedUserSkin }}</span>
            </span>
            <span>|</span>
            <span>
                @auth
                    {{ lexicon('label_common_User', 'User:') }}
                    <span class="font-bold text-h">{{ auth()->user()->name }}</span>
                @else
                    {{ lexicon('label_common_Status', 'Status:') }}
                    {{ lexicon('label_common_Guest', 'Guest') }}
                @endauth
            </span>
        </span>

        {{-- Shared-Hosting Asset & Query Monitor (APP_DEBUG Only — Injected Live by TrackBookHits) --}}
        @if(config('app.debug'))
            {!! \App\Http\Middleware\TrackBookHits::PLACEHOLDER !!}
        @endif

        {{-- Footer Legal, Attribution & PackBridgeService::footerSegments Links --}}
        <span class="text-sm text-muted cluster-xs">
            <x-link href="/terms"
                variant="muted"
                :tooltip="lexicon('tooltip_common_ViewTerms', 'View Terms of Service')">
                {{ lexicon('public_label_TermsOfService', 'Terms of Service') }}
            </x-link>
            <span>|</span>
            <x-link href="/privacy"
                variant="muted"
                :tooltip="lexicon('tooltip_common_ViewPrivacy', 'View Privacy Policy')">
                {{ lexicon('public_label_PrivacyPolicy', 'Privacy Policy') }}
            </x-link>
            <span>|</span>
            <x-link href="/credits"
                variant="muted"
                :tooltip="lexicon('tooltip_common_ViewCredits', 'View Site Credits')">
                {{ lexicon('public_label_Credits', 'Credits') }}
            </x-link>

            @foreach($resolvedFooterSegments as $segment)
                @if(! empty($segment['view']))
                    <span>|</span>
                    @include($segment['view'], $segment['data'] ?? [])
                @elseif(! empty($segment['href']) && ! empty($segment['label']))
                    <span>|</span>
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