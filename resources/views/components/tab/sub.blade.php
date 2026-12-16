{{-- resources/views/components/tab/sub.blade.php --}}
@props([
    'title' => '',
    'icon' => null,
    'layout' => 'col',
    'sortable' => false,
    'sortableUrl' => null,
    'sortField' => 'sort_order',
])

@php
    $bodyLayoutClass = strtolower(trim((string) $layout)) === 'row'
        ? 'bar-between w-full'
        : 'stack-sm w-full';
@endphp

<div {{ $attributes->merge(['class' => 'bg-panel-sub border-panel border-rounded p-3 stack-sm w-full']) }}>
    @if($title || $sortable || isset($top))
        <div class="bar-between">
            @if($title || $sortable)
                <span class="text-xs font-bold text-h uppercase text-wider cluster-xs">
                    @if($sortable)
                        <i class="bi bi-grip-vertical text-muted cursor-pointer"
                           data-sortable-handle
                           aria-hidden="true"></i>
                    @endif
                    @if($icon)
                        <i class="bi {{ $icon }} text-accent" aria-hidden="true"></i>
                    @endif
                    @if($title)
                        <span>{{ $title }}</span>
                    @endif
                </span>
            @endif
            @if(isset($top))
                <div class="cluster-sm">
                    {{ $top }}
                </div>
            @endif
        </div>
    @endif
    <div @if($sortableUrl) x-data="sortableHelper(@js($sortableUrl), @js($sortField))" @endif
         class="{{ $bodyLayoutClass }}">
        {{ $slot }}
    </div>
</div>