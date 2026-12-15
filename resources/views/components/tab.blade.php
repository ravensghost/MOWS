{{-- resources/views/components/tab.blade.php --}}
@props([
    'type' => null,
    'title' => '',
    'icon' => null,
    'open' => false,
    'expanded' => null,
    'activeTab' => null,
    'tabs' => [],
    'headerClass' => '',
    'volume' => null,
    'book' => null,
    'isLoose' => false,
    'tooltip' => null,
])

@php
    $volumeItem = $volume ?? $book;
    $isOpen = $expanded !== null ? (bool) $expanded : (bool) $open;
    $resolvedType = $type ?? ($volumeItem ? 'volume' : 'accordion');
@endphp

@switch($resolvedType)
    @case('sub')
        <x-tab.sub :title="$title" :icon="$icon" {{ $attributes->except('headerClass') }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
        </x-tab.sub>
        @break

    @case('panel')
        <x-tab.panel :title="$title" :icon="$icon" :header-class="$headerClass" {{ $attributes->except('headerClass') }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
        </x-tab.panel>
        @break

    @case('tabs')
        <x-tab.tabs :active-tab="$activeTab" :tabs="$tabs" :header-class="$headerClass" {{ $attributes->except('headerClass') }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
        </x-tab.tabs>
        @break

    @case('volume')
        <x-tab.volume :volume="$volumeItem" :is-open="$isOpen" :is-loose="$isLoose" :tooltip="$tooltip" {{ $attributes->except('headerClass') }}>
            {{ $slot }}
        </x-tab.volume>
        @break

    @case('accordion')
    @default
        <x-tab.accordion :title="$title" :icon="$icon" :is-open="$isOpen" :header-class="$headerClass" :tooltip="$tooltip" {{ $attributes->except('headerClass') }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
        </x-tab.accordion>
@endswitch