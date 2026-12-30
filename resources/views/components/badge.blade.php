{{-- resources/views/components/badge.blade.php --}}
@props([
    'type' => null,
    'variant' => 'primary',
    'size' => 'md',
    'icon' => null,
    'tooltip' => '',
    'distinction' => null,
    'award' => null,
    'insignia' => null,
    'rank' => null,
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
    $resolvedDistinction = $distinction ?? $award;
    $resolvedInsignia = $insignia ?? $rank;

    if ($type === null) {
        if ($languageRatings !== null || $sexRatings !== null ||$violenceRatings !== null || $rating !== null) {$type = 'ai-rating';
        } elseif ($resolvedDistinction !== null ||$attributes->has('distinctionTitle') || $attributes->has('distinctionBaseColour')) {$type = 'distinction';
        } elseif ($resolvedInsignia !== null ||$reactive || $insigniaCatalogue !== '') {$type = 'insignia';
        } else {
            $type = 'pill';
        }
    }
@endphp

@switch($type)
    @case('distinction')
        <x-badge.distinction
            :distinction="$resolvedDistinction"
            :distinction-title="$distinctionTitle"
            :distinction-synopsis="$distinctionSynopsis"
            :distinction-base-colour="$distinctionBaseColour"
            :mid-layer-mode="$midLayerMode"
            :mid-layer-asset="$midLayerAsset"
            :mid-layer-modifier="$midLayerModifier"
            :mid-layer-hue="$midLayerHue"
            :top-layer-mode="$topLayerMode"
            :top-layer-asset="$topLayerAsset"
            :top-layer-modifier="$topLayerModifier"
            :top-layer-hue="$topLayerHue"
            :skin="$skin"
            :reactive="$reactive"
            :tooltip="$tooltip"
            {{ $attributes }}>
            {{ $slot }}
        </x-badge.distinction>
        @break

    @case('insignia')
        <x-badge.insignia
            :insignia="$resolvedInsignia"
            :insignia-catalogue="$insigniaCatalogue"
            :base-layer="$baseLayer"
            :division-colour="$divisionColour"
            :mid-layer-mode="$midLayerMode"
            :mid-layer-asset="$midLayerAsset"
            :mid-layer-modifier="$midLayerModifier"
            :mid-layer-hue="$midLayerHue"
            :top-layer-mode="$topLayerMode"
            :top-layer-asset="$topLayerAsset"
            :top-layer-modifier="$topLayerModifier"
            :top-layer-hue="$topLayerHue"
            :reactive="$reactive"
            :tooltip="$tooltip"
            {{ $attributes }}>
            {{ $slot }}
        </x-badge.insignia>
        @break

    @case('ai-rating')
        <x-badge.ai-rating
            :rating="$rating"
            :language-ratings="$languageRatings"
            :sex-ratings="$sexRatings"
            :violence-ratings="$violenceRatings"
            :icon="$icon"
            :tooltip="$tooltip"
            {{ $attributes }}>
            {{ $slot }}
        </x-badge.ai-rating>
        @break

    @case('pill')
        <x-badge.pill
            :variant="$variant"
            :size="$size"
            :icon="$icon"
            :tooltip="$tooltip"
            {{ $attributes }}>
            {{ $slot }}
        </x-badge.pill>
        @break

    @default
        @php
            $packBadgeView = null;
            foreach (app(\App\Services\PackBridgeService::class)->getProviders('ComponentViewProvider') as $provider) {
                if (method_exists($provider, 'resolveComponentView')) {
                    $candidate = $provider->resolveComponentView('badge', (string) $type);
                    if (is_string($candidate) && $candidate !== '' && view()->exists($candidate)) {
                        $packBadgeView = $candidate;
                        break;
                    }
                }
            }
        @endphp
        @if($packBadgeView)
            @include($packBadgeView, ['variant' => $variant, 'size' => $size, 'icon' => $icon, 'tooltip' => $tooltip, 'slot' => $slot, 'attributes' => $attributes])
        @else
            <x-badge.pill
                :variant="$variant"
                :size="$size"
                :icon="$icon"
                :tooltip="$tooltip"
                {{ $attributes }}>
                {{ $slot }}
            </x-badge.pill>
        @endif
@endswitch