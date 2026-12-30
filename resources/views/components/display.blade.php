{{-- resources/views/components/display.blade.php --}}
@props([
    'type' => null,
    'sandbox' => false,
    'label' => null,
    'modalKey' => 'insignia',
    'baseLayer' => '#1a1a1aFF',
    'divisionColour' => null,
    'url' => null,
    'src' => null,
    'alt' => '',
    'title' => null,
    'decorative' => false,
    'href' => null,
    'lightbox' => false,
    'gallery' => null,
    'tooltip' => '',
    'value' => 0,
    'max' => 100,
    'variant' => 'primary',
    'showPercent' => true,
    'items' => [],
    'emptyText' => null,
    'recipient' => '',
    'issuer' => null,
    'issuedAt' => null,
    'verificationCode' => null,
    'swatches' => [],
    'fontFamily' => null,
])

@php
    $resolvedUrl = $src ?? $url;
    $resolvedDeptColour = $divisionColour ?? '#ffffffFF';

    if ($type === null) {
        if ($resolvedUrl !== null) {
            $type = 'image';
        } elseif ($attributes->has('baseLayer') || $divisionColour !== null) {
            $type = 'insignia';
        } else {
            $type = 'badge';
        }
    }

    $wrapperClass = $sandbox
        ? 'bg-panel-sub border-dashed-panel border-rounded p-4 flex flex-col items-center justify-center gap-sm min-h-48 w-full'
        : 'flex flex-col items-center justify-center gap-xs w-full';
@endphp

@if($type === 'banner' && ! $sandbox)
    <x-display.banner
        :url="$resolvedUrl"
        :alt="$alt"
        :title="$title"
        :decorative="$decorative"
        :href="$href"
        :tooltip="$tooltip"
        {{ $attributes }}>
        {{ $slot }}
    </x-display.banner>
@else
    <div {{ $attributes->merge(['class' => $wrapperClass]) }}>
        @if($sandbox && $label)
            <span class="text-xs font-bold text-muted uppercase text-wider">{{ $label }}</span>
        @endif

        @switch($type)
            @case('banner')
                <x-display.banner
                    :url="$resolvedUrl"
                    :alt="$alt"
                    :title="$title"
                    :decorative="$decorative"
                    :href="$href"
                    :tooltip="$tooltip">
                    {{ $slot }}
                </x-display.banner>
                @break

            @case('insignia')
            @case('insignia-preview')
                <x-display.insignia
                    :sandbox="$sandbox"
                    :label="$label"
                    :modal-key="$modalKey"
                    :base-layer="$baseLayer"
                    :division-colour="$resolvedDeptColour" />
                @break

            @case('distinction')
                <x-display.distinction :sandbox="$sandbox" :label="$label">
                    {{ $slot }}
                </x-display.distinction>
                @break

            @case('image')
                <x-display.image
                    :url="$resolvedUrl"
                    :alt="$alt"
                    :decorative="$decorative"
                    :href="$href"
                    :lightbox="$lightbox"
                    :gallery="$gallery" />
                @break

            @case('portrait')
                <x-display.portrait
                    :url="$resolvedUrl"
                    :alt="$alt"
                    :decorative="$decorative"
                    :href="$href"
                    :lightbox="$lightbox"
                    :gallery="$gallery" />
                @break

            @case('richtext')
                <x-display.richtext>{{ $slot }}</x-display.richtext>
                @break

            @case('portrait-canvas')
                <x-display.portrait-canvas>{{ $slot }}</x-display.portrait-canvas>
                @break

            @case('pov-scene')
                <x-display.pov-scene>{{ $slot }}</x-display.pov-scene>
                @break

            @case('schematic-msd')
                <x-display.schematic-msd>{{ $slot }}</x-display.schematic-msd>
                @break

            @case('relationship-web')
                <x-display.relationship-web>{{ $slot }}</x-display.relationship-web>
                @break

            @case('progress')
                <x-display.progress
                    :value="$value"
                    :max="$max"
                    :label="$label"
                    :variant="$variant"
                    :show-percent="$showPercent" />
                @break

            @case('timeline')
                <x-display.timeline
                    :items="$items"
                    :empty-text="$emptyText">{{ $slot }}</x-display.timeline>
                @break

            @case('certificate')
                <x-display.certificate
                    :title="$title ?? ''"
                    :recipient="$recipient"
                    :issuer="$issuer"
                    :issued-at="$issuedAt"
                    :verification-code="$verificationCode">{{ $slot }}</x-display.certificate>
                @break

            @case('style')
                <x-display.style
                    :title="$title ?? ''"
                    :swatches="$swatches"
                    :font-family="$fontFamily">{{ $slot }}</x-display.style>
                @break

            @case('badge')
                <x-display.badge>{{ $slot }}</x-display.badge>
                @break

            @default
                @php
                    $packDisplayView = null;
                    foreach (app(\App\Services\PackBridgeService::class)->getProviders('ComponentViewProvider') as $provider) {
                        if (method_exists($provider, 'resolveComponentView')) {
                            $candidate = $provider->resolveComponentView('display', (string) $type);
                            if (is_string($candidate) && $candidate !== '' && view()->exists($candidate)) {
                                $packDisplayView = $candidate;
                                break;
                            }
                        }
                    }
                @endphp
                @if($packDisplayView)
                    @include($packDisplayView, ['slot' => $slot, 'attributes' => $attributes, 'sandbox' => $sandbox, 'url' => $resolvedUrl, 'alt' => $alt, 'title' => $title])
                @else
                    <x-display.badge>{{ $slot }}</x-display.badge>
                @endif
        @endswitch
    </div>
@endif