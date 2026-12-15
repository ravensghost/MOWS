{{-- resources/views/components/tab/accordion.blade.php --}}
@props([
    'title' => '',
    'icon' => null,
    'isOpen' => false,
    'headerClass' => '',
    'tooltip' => null,
])

@php
    $toggleTooltip = $tooltip ?? lexicon('tooltip_common_TogglePanel', 'Click to expand or collapse panel');
@endphp

<div {{ $attributes->merge(['class' => 'bg-panel-body border-panel border-rounded shadow-panel overflow-hidden flex flex-col w-full']) }}
     x-data="{ expanded: @js($isOpen) }">
    <div class="bg-panel-header text-h border-b-panel p-panel-header flex flex-row flex-wrap justify-between items-center gap-md cursor-pointer select-none transition-colors hover-bg-panel-hover {{ $headerClass }}"
         @click="expanded = !expanded"
         x-tooltip="'{{ addslashes($toggleTooltip) }}'"
         title="{{ $toggleTooltip }}"
         aria-label="{{ $toggleTooltip }}">
        <div class="flex flex-row flex-wrap items-center gap-sm">
            <span class="text-xs text-muted" x-text="expanded ? '▼' : '▶'"></span>
            @if($icon)
                <i class="bi {{ $icon }} text-accent" aria-hidden="true"></i>
            @endif
            <span class="font-bold text-h">{{ $title }}</span>
        </div>
        @if(isset($top))
            <div class="flex flex-row flex-wrap items-center gap-sm" @click.stop>
                {{ $top }}
            </div>
        @endif
    </div>
    <div x-show="expanded" x-collapse x-cloak class="p-panel-body flex flex-col gap-md flex-grow">
        {{ $slot }}
    </div>
</div>