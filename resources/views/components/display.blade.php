{{-- resources/views/components/display.blade.php --}}
@props([
    'type' => null,
    'sandbox' => false,
    'label' => null,
    'modalKey' => 'insignia',
    'baseLayer' => '#1a1a1aFF',
    'divisionColour' => null,
    'url' => null,
    'alt' => '',
    'href' => null,
    'lightbox' => false,
    'gallery' => null,
])

@php
    $resolvedDeptColour = $divisionColour ?? '#ffffffFF';

    if ($type === null) {
        if ($url !== null) {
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

<div {{ $attributes->merge(['class' => $wrapperClass]) }}>
    @if($sandbox && $label)
        <span class="text-xs font-bold text-muted uppercase text-wider">{{ $label }}</span>
    @endif

    @switch($type)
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
                :url="$url"
                :alt="$alt"
                :href="$href"
                :lightbox="$lightbox"
                :gallery="$gallery" />
            @break

        @case('portrait')
            <x-display.portrait
                :url="$url"
                :alt="$alt"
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

        @case('badge')
        @default
            <x-display.badge>{{ $slot }}</x-display.badge>
    @endswitch
</div>