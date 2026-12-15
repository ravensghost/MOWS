{{-- resources/views/components/badge/insignia.blade.php --}}
@props([
    'insignia' => null,
    'insigniaCatalogue' => '',
    'baseLayer' => '#1a1a1aFF',
    'divisionColour' => '#ffffffFF',
    'midLayerMode' => 'css',
    'midLayerAsset' => null,
    'midLayerModifier' => '',
    'midLayerHue' => null,
    'topLayerMode' => 'image',
    'topLayerAsset' => null,
    'topLayerModifier' => '',
    'topLayerHue' => null,
    'reactive' => false,
    'tooltip' => '',
])

@php
    $iTitle = $insignia->insignia_title ?? lexicon('tooltip_common_Characterinsignia', 'Character insignia');
    $iMidMode = $insignia->mid_layer_mode ?? $midLayerMode;
    $iMidAsset = $insignia->mid_layer_asset ?? $midLayerAsset;
    $iMidMod = $insignia->mid_layer_modifier ?? $midLayerModifier;
    $iMidHue = $insignia->mid_layer_hue ?? $midLayerHue;
    $iTopMode = $insignia->top_layer_mode ?? $topLayerMode;
    $iTopAsset = $insignia->top_layer_asset ?? $topLayerAsset;
    $iTopMod = $insignia->top_layer_modifier ?? $topLayerModifier;
    $iTopHue = $insignia->top_layer_hue ?? $topLayerHue;
    $badgeTooltip = $tooltip ?: $iTitle;
@endphp

<div @if(!$reactive && $badgeTooltip)
         x-tooltip="'{{ addslashes($badgeTooltip) }}'"
         title="{{ $badgeTooltip }}"
         aria-label="{{ $badgeTooltip }}"
     @endif
     x-data="{ midImgError: false, topImgError: false }"
     {{ $attributes->merge(['class' => 'ui-insignia-badge relative inline-block flex items-center justify-center drop-shadow-badge select-none overflow-hidden border-rounded shadow-panel w-48 h-12 scale-75 origin-left']) }}
     @if($reactive)
         :style="`--badge-dept: ${modals.insignia.division_colour || defaultDivisionColour}; --badge-base: ${baseLayer}; --badge-mid-color: ${modals.insignia.mid_layer_hue || baseLayer}; --badge-top-color: ${modals.insignia.top_layer_hue || baseLayer};`"
     @else
         :style="`--badge-dept: {{ $divisionColour }}; --badge-base: {{ $baseLayer }}; --badge-mid-color: {{ $iMidHue ?: $baseLayer }}; --badge-top-color: {{ $iTopHue ?: $baseLayer }};`"
     @endif>
    @if($slot->isNotEmpty())
        {{ $slot }}
    @else
        <div class="layer-texture absolute inset-0 w-full h-full z-0 block"></div>
        <div class="layer-fade absolute inset-0 w-full h-full z-0 block"></div>

        @if($reactive)
            <div class="layer-shaped absolute inset-0 w-full h-full z-10 block"
                 x-show="modals.insignia.mid_layer_mode === 'css' && modals.insignia.mid_layer_modifier"
                 :class="modals.insignia.mid_layer_modifier"></div>

            <img x-show="midImageUrl !== '' && !imageError.mid"
                 :src="midImageUrl"
                 x-on:load="imageError.mid = false"
                 x-on:error="if (midImageUrl) imageError.mid = true"
                 class="absolute inset-0 w-full h-full z-10 block object-cover"
                 alt="{{ lexicon('label_insignias_MidLayerAlt', 'Middle insignia Layer') }}">

            <div class="layer-top-css absolute inset-0 w-full h-full z-20 block"
                 x-show="modals.insignia.top_layer_mode === 'css' && modals.insignia.top_layer_modifier"
                 :class="modals.insignia.top_layer_modifier"></div>

            <img x-show="topImageUrl !== '' && !imageError.top"
                 :src="topImageUrl"
                 x-on:load="imageError.top = false"
                 x-on:error="if (topImageUrl) imageError.top = true"
                 class="absolute inset-0 w-full h-full z-20 block object-contain object-right pr-2 drop-shadow-badge"
                 alt="{{ lexicon('label_insignias_TopLayerAlt', 'Top insignia Layer') }}">
        @else
            @if($iMidMode === 'image' && $iMidAsset)
                <img src="/images/insignia/{{ rawurlencode($insigniaCatalogue) }}/{{ rawurlencode($iMidAsset) }}"
                     x-show="!midImgError"
                     x-on:error="midImgError = true"
                     class="absolute inset-0 w-full h-full z-10 block object-cover"
                     alt="{{ $iMidAsset }}">
            @elseif($iMidMode === 'css' && !empty($iMidMod))
                <div class="layer-shaped absolute inset-0 w-full h-full z-10 block {{ $iMidMod }}"></div>
            @endif

            @if($iTopMode === 'image' && $iTopAsset)
                <img src="/images/insignia/{{ rawurlencode($insigniaCatalogue) }}/{{ rawurlencode($iTopAsset) }}"
                     x-show="!topImgError"
                     x-on:error="topImgError = true"
                     class="absolute inset-0 w-full h-full z-20 block object-contain object-right pr-2 drop-shadow-badge"
                     alt="{{ $iTopAsset }}">
            @elseif($iTopMode === 'css' && !empty($iTopMod))
                <div class="layer-top-css absolute inset-0 w-full h-full z-20 block {{ $iTopMod }}"></div>
            @endif
        @endif
    @endif
</div>