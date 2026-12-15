{{-- resources/views/components/badge/distinction.blade.php --}}
@props([
    'distinction' => null,
    'distinctionTitle' => 'Distinction',
    'distinctionSynopsis' => null,
    'distinctionBaseColour' => '#1a1a1aFF',
    'midLayerMode' => 'css',
    'midLayerAsset' => null,
    'midLayerModifier' => '',
    'midLayerHue' => null,
    'topLayerMode' => 'image',
    'topLayerAsset' => null,
    'topLayerModifier' => '',
    'topLayerHue' => null,
    'skin' => 'default',
    'reactive' => false,
    'tooltip' => '',
])

@php
    $dTitle = $distinction->distinction_title ?? $distinctionTitle;
    $dSynopsis = $distinction->distinction_synopsis ?? $distinction->distinction_description ?? $distinctionSynopsis;
    $dBase = $distinction->distinction_base_colour ?? $distinctionBaseColour;
    $dMidMode = $distinction->mid_layer_mode ?? $midLayerMode;
    $dMidAsset = $distinction->mid_layer_asset ?? $midLayerAsset;
    $dMidMod = $distinction->mid_layer_modifier ?? $midLayerModifier;
    $dMidHue = $distinction->mid_layer_hue ?? $midLayerHue;
    $dTopMode = $distinction->top_layer_mode ?? $topLayerMode;
    $dTopAsset = $distinction->top_layer_asset ?? $topLayerAsset;
    $dTopMod = $distinction->top_layer_modifier ?? $topLayerModifier;
    $dTopHue = $distinction->top_layer_hue ?? $topLayerHue;

    $resolvedMidClass = $dMidMod
        ? (str_starts_with($dMidMod, 'distinction-ml-') ? $dMidMod : 'distinction-ml-' . $dMidMod)
        : '';
    $resolvedTopClass = $dTopMod
        ? (str_starts_with($dTopMod, 'distinction-tl-') ? $dTopMod : 'distinction-tl-' . $dTopMod)
        : '';
    $dTooltip = $tooltip ?: ($dSynopsis ? $dSynopsis . ' (' . $dTitle . ')' : $dTitle);
@endphp

<div @if(!$reactive && $dTooltip)
         x-tooltip="'{{ addslashes($dTooltip) }}'"
         title="{{ $dTooltip }}"
         aria-label="{{ $dTooltip }}"
     @endif
     x-data="{ midImgError: false, topImgError: false }"
     {{ $attributes->merge(['class' => 'ui-distinction-badge relative inline-block flex items-center justify-center drop-shadow-badge select-none overflow-hidden border-rounded shadow-panel w-24 h-12']) }}
     @if($reactive)
         :style="`--badge-base: ${modals.distinction.distinction_base_colour || '#1a1a1aFF'}; --badge-mid-color: ${modals.distinction.mid_layer_hue || '#1a1a1aFF'}; --badge-top-color: ${modals.distinction.top_layer_hue || '#ffffffFF'};`"
     @else
         :style="`--badge-base: {{ $dBase }}; --badge-mid-color: {{ $dMidHue ?: $dBase }}; --badge-top-color: {{ $dTopHue ?: '#ffffffFF' }};`"
     @endif>
    @if($slot->isNotEmpty())
        {{ $slot }}
    @elseif($reactive)
        {{-- Reactive Middle Layer --}}
        <div class="ui-distinction-layer ui-distinction-layer-mid absolute inset-0 w-full h-full z-10 block"
             x-show="modals.distinction.mid_layer_mode === 'css' && modals.distinction.mid_layer_modifier"
             :class="modals.distinction.mid_layer_modifier && modals.distinction.mid_layer_modifier.startsWith('distinction-ml-') ? modals.distinction.mid_layer_modifier : (modals.distinction.mid_layer_modifier ? 'distinction-ml-' + modals.distinction.mid_layer_modifier : '')"></div>
        <img x-show="midImageUrl !== '' && !midImgError"
             :src="midImageUrl"
             x-on:load="midImgError = false"
             x-on:error="if (midImageUrl) midImgError = true"
             class="ui-distinction-layer ui-distinction-layer-mid absolute inset-0 w-full h-full z-10 object-contain"
             alt="{{ lexicon('label_distinctions_MidLayerAlt', 'Middle Distinction Layer') }}">

        {{-- Reactive Top Layer --}}
        <div class="ui-distinction-layer ui-distinction-layer-top absolute inset-0 w-full h-full z-20 block"
             x-show="modals.distinction.top_layer_mode === 'css' && modals.distinction.top_layer_modifier"
             :class="modals.distinction.top_layer_modifier && modals.distinction.top_layer_modifier.startsWith('distinction-tl-') ? modals.distinction.top_layer_modifier : (modals.distinction.top_layer_modifier ? 'distinction-tl-' + modals.distinction.top_layer_modifier : '')"></div>
        <img x-show="topImageUrl !== '' && !topImgError"
             :src="topImageUrl"
             x-on:load="topImgError = false"
             x-on:error="if (topImageUrl) topImgError = true"
             class="ui-distinction-layer ui-distinction-layer-top absolute inset-0 w-full h-full z-20 object-contain"
             alt="{{ lexicon('label_distinctions_TopLayerAlt', 'Top Distinction Layer') }}">
    @else
        {{-- Static Middle Layer --}}
        @if($dMidMode === 'image' && $dMidAsset)
            <img src="/skins/{{ $skin }}/images/distinctions/{{ rawurlencode($dMidAsset) }}"
                 x-show="!midImgError"
                 x-on:error="midImgError = true"
                 class="ui-distinction-layer ui-distinction-layer-mid absolute inset-0 w-full h-full z-10 object-contain"
                 alt="{{ $dTitle }}">
        @elseif($dMidMode === 'css' && $resolvedMidClass)
            <div class="ui-distinction-layer ui-distinction-layer-mid absolute inset-0 w-full h-full z-10 block {{ $resolvedMidClass }}"></div>
        @endif

        {{-- Static Top Layer --}}
        @if($dTopMode === 'image' && $dTopAsset)
            <img src="/skins/{{ $skin }}/images/distinctions/{{ rawurlencode($dTopAsset) }}"
                 x-show="!topImgError"
                 x-on:error="topImgError = true"
                 class="ui-distinction-layer ui-distinction-layer-top absolute inset-0 w-full h-full z-20 object-contain"
                 alt="{{ $dTopAsset }}">
        @elseif($dTopMode === 'css' && $resolvedTopClass)
            <div class="ui-distinction-layer ui-distinction-layer-top absolute inset-0 w-full h-full z-20 block {{ $resolvedTopClass }}"></div>
        @endif
    @endif
</div>