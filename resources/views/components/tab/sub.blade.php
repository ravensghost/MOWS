{{-- resources/views/components/tab/sub.blade.php --}}
@props([
    'title' => '',
    'icon' => null,
    'sortable' => false,
    'sortableUrl' => null,
    'sortField' => 'sort_order',
])

<div {{ $attributes->merge(['class' => 'bg-panel-sub border-panel border-rounded p-3 flex flex-col gap-sm w-full']) }}>
    @if($title || $sortable || isset($top))
        <div class="flex flex-row flex-wrap justify-between items-center gap-sm">
            @if($title || $sortable)
                <span class="text-xs font-bold text-h uppercase text-wider flex flex-row items-center gap-xs">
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
                <div class="flex flex-row flex-wrap items-center gap-sm">
                    {{ $top }}
                </div>
            @endif
        </div>
    @endif
    <div @if($sortableUrl) x-data="sortableHelper(@js($sortableUrl), @js($sortField))" @endif
         class="flex flex-col gap-sm w-full">
        {{ $slot }}
    </div>
</div>