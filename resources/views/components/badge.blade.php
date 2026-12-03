{{-- resources/views/components/badge.blade.php --}}
@props([
    'type' => null,
    'variant' => 'primary',
    'size' => 'md',
    'icon' => null,
    'tooltip' => '',
    'distinction' => null,
    'insignia' => null,
    'rating' => null,
    'languageRatings' => null,
    'sexRatings' => null,
    'violenceRatings' => null,
    'distinctionTitle' => 'Distinction',
    'distinctionSynopsis' => null,
    'distinctionBaseColour' => '#1a1a1aFF',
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
    'skin' => 'default',
    'reactive' => false,
])

@php
    if ($type === null) {
        if ($languageRatings !== null || $sexRatings !== null || $violenceRatings !== null || $rating !== null) {
            $type = 'ai-rating';
        } elseif ($distinction !== null || $attributes->has('distinctionTitle') || $attributes->has('distinctionBaseColour')) {
            $type = 'distinction';
        } elseif ($insignia !== null || $reactive || $insigniaCatalogue !== '') {
            $type = 'insignia';
        } else {
            $type = 'pill';
        }
    }

    $variantClasses = match(strtolower((string) $variant)) {
        'info'                => 'bg-badge-info text-accent border-info',
        'success', 'active'   => 'bg-badge-success text-success border-success',
        'warning'             => 'bg-badge-warning text-warning border-warning',
        'danger'              => 'bg-badge-danger text-danger-light border-danger',
        'muted', 'completed', 'planned' => 'bg-panel-sub text-muted border-panel',
        default               => 'bg-badge-primary text-accent border-accent',
    };
@endphp

@switch($type)
    @case('distinction')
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
                :class="modals.distinction.mid_layer_modifier && (modals.distinction.mid_layer_modifier.startsWith('distinction-ml-') || modals.distinction.mid_layer_modifier.startsWith('distinction-ml-')) ? modals.distinction.mid_layer_modifier : (modals.distinction.mid_layer_modifier ? 'distinction-ml-' + modals.distinction.mid_layer_modifier : '')"></div>
            <img x-show="midImageUrl !== '' && !midImgError"
                :src="midImageUrl"
                x-on:load="midImgError = false"
                x-on:error="if (midImageUrl) midImgError = true"
                class="ui-distinction-layer ui-distinction-layer-mid absolute inset-0 w-full h-full z-10 object-contain"
                alt="{{ lexicon('label_distinctions_MidLayerAlt', 'Middle Distinction Layer') }}">

            {{-- Reactive Top Layer --}}
            <div class="ui-distinction-layer ui-distinction-layer-top absolute inset-0 w-full h-full z-20 block"
                x-show="modals.distinction.top_layer_mode === 'css' && modals.distinction.top_layer_modifier"
                :class="modals.distinction.top_layer_modifier && (modals.distinction.top_layer_modifier.startsWith('distinction-tl-') || modals.distinction.top_layer_modifier.startsWith('distinction-tl-')) ? modals.distinction.top_layer_modifier : (modals.distinction.top_layer_modifier ? 'distinction-tl-' + modals.distinction.top_layer_modifier : '')"></div>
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
    @break

    @case('insignia')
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
                    @if($iTopMode === 'image' && $iTopAsset)
                    <img src="/images/insignia/{{ rawurlencode($insigniaCatalogue) }}/{{ rawurlencode($iTopAsset) }}"
                             x-show="!topImgError"
                             x-on:error="topImgError = true"
                             class="absolute inset-0 w-full h-full z-20 block object-contain object-right pr-2 drop-shadow-badge"
                             alt="{{ $iTopAsset }}">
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
        @break

    @case('ai-rating')
        @if($languageRatings !== null || $sexRatings !== null || $violenceRatings !== null)
            @php
                $resolvedLanguageRatings = $languageRatings ?? [];
                $resolvedSexRatings = $sexRatings ?? [];
                $resolvedViolenceRatings = $violenceRatings ?? [];
            @endphp
            <x-tab type="accordion" :title="lexicon('label_WriteChapter_ToggleRatings', 'Toggle Content Ratings (L-S-V)')" :open="false">
                <div class="grid grid-cols-1 lg-grid-cols-3 gap-lg">
                    <x-metadata type="select"
                                id="content_tier_l"
                                name="content_tier_l"
                                :label="lexicon('label_WriteChapter_LanguageRating', 'Language (L) Rating')"
                                :tooltip="lexicon('tooltip_WriteChapter_LanguageRating', 'Select the language maturity rating for this folio')"
                                required>
                        <option value="">{{ lexicon('label_WriteChapter_OptSelectRating', '-- Select Rating --') }}</option>
                        @foreach($resolvedLanguageRatings as $tier)
                            <option value="{{ $tier->tier_level }}">{{ $tier->tier_label }}</option>
                        @endforeach
                    </x-metadata>

                    <x-metadata type="select"
                                id="content_tier_s"
                                name="content_tier_s"
                                :label="lexicon('label_WriteChapter_SexRating', 'Sex (S) Rating')"
                                :tooltip="lexicon('tooltip_WriteChapter_SexRating', 'Select the sexual content maturity rating for this folio')"
                                required>
                        <option value="">{{ lexicon('label_WriteChapter_OptSelectRating', '-- Select Rating --') }}</option>
                        @foreach($resolvedSexRatings as $tier)
                            <option value="{{ $tier->tier_level }}">{{ $tier->tier_label }}</option>
                        @endforeach
                    </x-metadata>

                    <x-metadata type="select"
                                id="content_tier_v"
                                name="content_tier_v"
                                :label="lexicon('label_WriteChapter_ViolenceRating', 'Violence (V) Rating')"
                                :tooltip="lexicon('tooltip_WriteChapter_ViolenceRating', 'Select the violence maturity rating for this folio')"
                                required>
                        <option value="">{{ lexicon('label_WriteChapter_OptSelectRating', '-- Select Rating --') }}</option>
                        @foreach($resolvedViolenceRatings as $tier)
                            <option value="{{ $tier->tier_level }}">{{ $tier->tier_label }}</option>
                        @endforeach
                    </x-metadata>
                </div>
            </x-tab>
        @else
            @php
                $activeRating = $rating ?? (function_exists('ai_rating') ? ai_rating() : 'R0-S0-V0');
            @endphp
            <span @if($tooltip)
                      x-tooltip="'{{ addslashes($tooltip) }}'"
                      title="{{ $tooltip }}"
                      aria-label="{{ $tooltip }}"
                  @endif
                  {{ $attributes->merge(['class' => 'inline-block p-badge border-rounded-pill text-xs font-bold uppercase text-wider whitespace-nowrap leading-none bg-badge-info text-accent border-info']) }}>
                @if($icon)
                    <i class="bi {{ $icon }}"></i>
                @endif
                <span>{{ $slot->isNotEmpty() ? $slot : $activeRating }}</span>
            </span>
        @endif
        @break

    @case('pill')
    @default
        <span @if($tooltip)
                  x-tooltip="'{{ addslashes($tooltip) }}'"
                  title="{{ $tooltip }}"
                  aria-label="{{ $tooltip }}"
              @endif
              {{ $attributes->merge(['class' => "inline-block p-badge border-rounded-pill text-xs font-bold uppercase text-wider whitespace-nowrap leading-none {$variantClasses}"]) }}>
            @if($icon)
                <i class="bi {{ $icon }}"></i>
            @endif
            {{ $slot }}
        </span>
@endswitch