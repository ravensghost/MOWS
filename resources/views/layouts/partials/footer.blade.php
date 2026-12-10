{{-- resources/views/layouts/partials/footer.blade.php --}}
@php
    $globalSkinName = $activeSkin?->binding_title ?? $activeSkin?->directory_name ?? 'Default';
    $userSkinName = auth()->check() && !empty(auth()->user()->selected_skin)
        ? auth()->user()->selected_skin
        : lexicon('label_ThematicBindings_StatusGlobalDefault', 'Global Default');
@endphp

<footer data-global-sync="footer" class="bg-panel-header border-t-panel p-4 mt-auto w-full">
    <div class="w-full max-w-container mx-auto px-container flex flex-row flex-wrap items-center justify-between gap-md">
        {{-- Identity, Dates, Server Time, Locale, Skins & Session Status --}}
        <span class="text-sm text-muted flex flex-row flex-wrap items-center gap-xs">
            <span>
                &copy; {{ date('Y') }} {{ lexicon('public_label_SiteTitle', $siteTitle ?? config('app.name', 'MOWS')) }}
            </span>
            <span>|</span>
            <span>
                {{ lexicon('public_label_PoweredBy', 'Powered by') }}
                <span class="font-bold text-h">MOWS</span>
                v{{ config('app.version', '1.0.0') }}
            </span>
            <span>|</span>
            <span x-tooltip="'{{ addslashes(lexicon('tooltip_common_ServerTime', 'Current Server Date & Time')) }}'"
                  title="{{ lexicon('tooltip_common_ServerTime', 'Current Server Date & Time') }}">
                📅 {{ now()->format('M d, Y H:i T') }}
            </span>
            <span>/</span>
            @php
                $sd = function_exists('world_date') ? world_date(now()) : now()->format('Y-m-d');
                $mappedReal = function_exists('real_date') ? real_date($sd) : now()->format('M d, Y');
            @endphp
            <span class="font-bold text-h">⭐ {{ $sd }}</span>
            <span>/</span>
            <span>🎮 {{ $mappedReal }}</span>
            <span>|</span>
            <span x-tooltip="'{{ addslashes(lexicon('tooltip_common_ActiveLanguage', 'Active Display Language')) }}'"
                  title="{{ lexicon('tooltip_common_ActiveLanguage', 'Active Display Language') }}">
                {{ lexicon('label_common_Language', 'Lang:') }} {{ strtoupper(app()->getLocale()) }}
            </span>
            <span>|</span>
            <span x-tooltip="'{{ addslashes(lexicon('tooltip_common_ActiveSkins', 'Global Default Skin & User Selected Skin')) }}'"
                  title="{{ lexicon('tooltip_common_ActiveSkins', 'Global Default Skin & User Selected Skin') }}">
                {{ lexicon('label_common_GlobalSkin', 'Global Skin:') }}
                <span class="font-bold text-h">{{ $globalSkinName }}</span>
                /
                {{ lexicon('label_common_UserSkin', 'User Skin:') }}
                <span class="font-bold text-h">{{ $userSkinName }}</span>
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

        {{-- InfinityFree Asset & Hit Monitor (APP_DEBUG Only) --}}
        @if(config('app.debug'))
            @php
                $hitData = session('debug_hits', [
                    'queries' => 0,
                    'css' => 0,
                    'js' => 0,
                    'images' => 0,
                    'total_hits' => 1,
                ]);
            @endphp
            <span class="text-sm text-warning font-mono cursor-pointer"
                  x-tooltip="'{{ addslashes(lexicon('tooltip_common_HitMonitor', 'InfinityFree Asset & Hit Monitor')) }}'"
                  title="{{ lexicon('tooltip_common_HitMonitor', 'InfinityFree Asset & Hit Monitor') }}"
                  aria-label="{{ lexicon('tooltip_common_HitMonitor', 'InfinityFree Asset & Hit Monitor') }}">
                ⚡ {{ lexicon('label_common_EstHits', 'Est. Hits:') }}
                <span class="font-bold">{{ $hitData['total_hits'] ?? 1 }}</span>
                (Q: {{ $hitData['queries'] ?? 0 }} | CSS: {{ $hitData['css'] ?? 0 }} | JS: {{ $hitData['js'] ?? 0 }} | Img: {{ $hitData['images'] ?? $hitData['img'] ?? 0 }}) |
                {{ lexicon('label_common_LoadTime', 'Load:') }} {{ defined('LARAVEL_START') ? number_format((microtime(true) - LARAVEL_START), 2) : '0.00' }}s
            </span>
        @endif

        {{-- Dynamic Module Page Links --}}
        <span class="text-sm text-muted flex flex-row flex-wrap items-center gap-xs">
            <a href="/terms"
               class="text-muted hover-text-h no-underline transition-colors"
               x-tooltip="'{{ addslashes(lexicon('tooltip_common_ViewTerms', 'View Terms of Service')) }}'"
               title="{{ lexicon('tooltip_common_ViewTerms', 'View Terms of Service') }}">
                {{ lexicon('public_label_TermsOfService', 'Terms of Service') }}
            </a>
            <span>|</span>
            <a href="/privacy"
               class="text-muted hover-text-h no-underline transition-colors"
               x-tooltip="'{{ addslashes(lexicon('tooltip_common_ViewPrivacy', 'View Privacy Policy')) }}'"
               title="{{ lexicon('tooltip_common_ViewPrivacy', 'View Privacy Policy') }}">
                {{ lexicon('public_label_PrivacyPolicy', 'Privacy Policy') }}
            </a>
            <span>|</span>
            <a href="/credits"
               class="text-muted hover-text-h no-underline transition-colors"
               x-tooltip="'{{ addslashes(lexicon('tooltip_common_ViewCredits', 'View Site Credits')) }}'"
               title="{{ lexicon('tooltip_common_ViewCredits', 'View Site Credits') }}">
                {{ lexicon('public_label_Credits', 'Credits') }}
            </a>
        </span>
    </div>
</footer>