{{-- resources/views/components/display/banner.blade.php --}}
@props([
    'url' => null,
    'alt' => '',
    'title' => null,
    'decorative' => false,
    'href' => null,
    'tooltip' => '',
])

@php
    $resolvedTitle = trim((string) ($title ?? ''));
    $resolvedAlt = $decorative
        ? ''
        : (trim((string) $alt) !== '' ? trim((string) $alt) : ($resolvedTitle !== '' ? $resolvedTitle : lexicon('label_common_SiteBanner', 'Site Banner')));
    $resolvedTooltip = trim((string) $tooltip);
@endphp

<header {{ $attributes->merge(['class' => 'w-full bg-banner-image bg-banner-pos bg-cover bg-no-repeat border-b-panel relative overflow-hidden']) }}>
    <div class="w-full max-w-container mx-auto px-container py-1 bar-between relative z-10">
        @if($href)
            <x-link :href="$href" variant="brand" :tooltip="$resolvedTooltip">
                @if($url)
                    <img src="{{ $url }}"
                         alt="{{ $resolvedAlt }}"
                         @if($decorative) aria-hidden="true" @endif
                         class="h-logo w-auto object-contain block">
                @endif
                @if($resolvedTitle !== '')
                    <span class="text-2xl font-bold text-h shadow-text">{{ $resolvedTitle }}</span>
                @endif
            </x-link>
        @else
            <div class="flex flex-row items-center gap-md">
                @if($url)
                    <img src="{{ $url }}"
                         alt="{{ $resolvedAlt }}"
                         @if($decorative) aria-hidden="true" @endif
                         class="h-logo w-auto object-contain block">
                @endif
                @if($resolvedTitle !== '')
                    <span class="text-2xl font-bold text-h shadow-text">{{ $resolvedTitle }}</span>
                @endif
            </div>
        @endif

        @if($slot->isNotEmpty())
            <div class="cluster-sm">
                {{ $slot }}
            </div>
        @endif
    </div>
</header>