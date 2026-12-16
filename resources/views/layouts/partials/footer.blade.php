{{-- resources/views/layouts/partials/footer.blade.php --}}
@php
    $siteTitle = ! empty($globalSettings['site_title'])
        ? $globalSettings['site_title']
        : config('app.name', 'MOWS');
    $globalSkinName = $activeSkin?->binding_title ?? $activeSkin?->directory_name ?? 'Default';
    $userSkinName = auth()->check() && ! empty(auth()->user()->selected_skin)
        ? auth()->user()->selected_skin
        : lexicon('label_ThematicBindings_StatusGlobalDefault', 'Global Default');

    $sd = function_exists('world_date') ? world_date(now()) : now()->format('Y-m-d');
    $mappedReal = function_exists('real_date') ? real_date($sd) : now()->format('M d, Y');

    $serverTimeTip = lexicon('tooltip_common_ServerTime', 'Current Server Date & Time');
    $activeLangTip = lexicon('tooltip_common_ActiveLanguage', 'Active Display Language');
    $activeSkinsTip = lexicon('tooltip_common_ActiveSkins', 'Global Default Skin & User Selected Skin');
    $termsTip = lexicon('tooltip_common_ViewTerms', 'View Terms of Service');
    $privacyTip = lexicon('tooltip_common_ViewPrivacy', 'View Privacy Policy');
    $creditsTip = lexicon('tooltip_common_ViewCredits', 'View Site Credits');
@endphp

<footer data-global-sync="footer" class="bg-panel-header border-t-panel p-4 mt-auto w-full">
    <div class="w-full max-w-container mx-auto px-container flex flex-row flex-wrap items-center justify-between gap-md">
        {{-- Identity, Dates, Server Time, Locale, Skins & Session Status --}}
        <span class="text-sm text-muted flex flex-row flex-wrap items-center gap-xs">
            <span>
                &copy; {{ date('Y') }} {{ lexicon('public_label_SiteTitle', $siteTitle) }}
            </span>
            <span>|</span>
            <span>
                {{ lexicon('public_label_PoweredBy', 'Powered by') }}
                <span class="font-bold text-h">MOWS</span>
                v{{ config('app.version', '1.0.0') }}
            </span>
            <span>|</span>
            <span class="flex flex-row items-center gap-xs"
                  x-tooltip="'{{ addslashes($serverTimeTip) }}'"
                  title="{{ $serverTimeTip }}">
                <i class="bi bi-calendar3" aria-hidden="true"></i>
                <span>{{ now()->format('M d, Y H:i T') }}</span>
            </span>
            <span>/</span>
            <span class="font-bold text-h flex flex-row items-center gap-xs">
                <i class="bi bi-stars" aria-hidden="true"></i>
                <span>{{ $sd }}</span>
            </span>
            <span>/</span>
            <span class="flex flex-row items-center gap-xs">
                <i class="bi bi-clock-history" aria-hidden="true"></i>
                <span>{{ $mappedReal }}</span>
            </span>
            <span>|</span>
            <span x-tooltip="'{{ addslashes($activeLangTip) }}'"
                  title="{{ $activeLangTip }}">
                {{ lexicon('label_common_Language', 'Lang:') }} {{ strtoupper(app()->getLocale()) }}
            </span>
            <span>|</span>
            <span x-tooltip="'{{ addslashes($activeSkinsTip) }}'"
                  title="{{ $activeSkinsTip }}">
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

        {{-- Shared-Hosting Asset & Query Monitor (APP_DEBUG Only — Injected Live by TrackBookHits) --}}
        @if(config('app.debug'))
            {!! \App\Http\Middleware\TrackBookHits::PLACEHOLDER !!}
        @endif

        {{-- Footer Legal & Attribution Links --}}
        <span class="text-sm text-muted flex flex-row flex-wrap items-center gap-xs">
            <a href="/terms"
               class="text-muted hover-text-h no-underline transition-colors"
               x-tooltip="'{{ addslashes($termsTip) }}'"
               title="{{ $termsTip }}">
                {{ lexicon('public_label_TermsOfService', 'Terms of Service') }}
            </a>
            <span>|</span>
            <a href="/privacy"
               class="text-muted hover-text-h no-underline transition-colors"
               x-tooltip="'{{ addslashes($privacyTip) }}'"
               title="{{ $privacyTip }}">
                {{ lexicon('public_label_PrivacyPolicy', 'Privacy Policy') }}
            </a>
            <span>|</span>
            <a href="/credits"
               class="text-muted hover-text-h no-underline transition-colors"
               x-tooltip="'{{ addslashes($creditsTip) }}'"
               title="{{ $creditsTip }}">
                {{ lexicon('public_label_Credits', 'Credits') }}
            </a>
        </span>
    </div>
</footer>