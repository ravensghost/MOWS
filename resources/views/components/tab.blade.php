{{-- resources/views/components/tab.blade.php --}}
@props([
    'type' => 'accordion',
    'title' => '',
    'icon' => null,
    'layout' => 'col',
    'open' => false,
    'isOpen' => null,
    'expanded' => null,
    'activeTab' => null,
    'tabs' => [],
    'headerClass' => '',
    'tooltip' => null,
    'sortable' => false,
    'sortableUrl' => null,
    'sortField' => 'sort_order',
])

@php
    $resolvedOpen = $isOpen !== null
        ? (bool) $isOpen
        : ($expanded !== null ? (bool) $expanded : (bool) $open);
    $resolvedType = $type ?: 'accordion';
@endphp

@switch($resolvedType)
    @case('sub')
        <x-tab.sub
            :title="$title"
            :icon="$icon"
            :layout="$layout"
            :sortable="(bool) $sortable"
            :sortable-url="$sortableUrl"
            :sort-field="$sortField"
            {{ $attributes->except('headerClass') }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
        </x-tab.sub>
        @break

    @case('panel')
        <x-tab.panel
            :title="$title"
            :icon="$icon"
            :header-class="$headerClass"
            :sortable="(bool) $sortable"
            :sortable-url="$sortableUrl"
            :sort-field="$sortField"
            {{ $attributes->except('headerClass') }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
        </x-tab.panel>
        @break

    @case('tabs')
        <x-tab.tabs
            :active-tab="$activeTab"
            :tabs="$tabs"
            :header-class="$headerClass"
            :sortable="(bool) $sortable"
            :sortable-url="$sortableUrl"
            :sort-field="$sortField"
            {{ $attributes->except('headerClass') }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
        </x-tab.tabs>
        @break

    @case('accordion')
    @default
        <x-tab.accordion
            :title="$title"
            :icon="$icon"
            :is-open="$resolvedOpen"
            :header-class="$headerClass"
            :tooltip="$tooltip"
            :sortable="(bool) $sortable"
            :sortable-url="$sortableUrl"
            :sort-field="$sortField"
            {{ $attributes->except('headerClass') }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
        </x-tab.accordion>
@endswitch