{{-- resources/views/components/tab/panel.blade.php --}}
@props([
    'title' => '',
    'icon' => null,
    'headerClass' => '',
    'sortable' => false,
    'sortableUrl' => null,
    'sortField' => 'sort_order',
])

<div {{ $attributes->merge(['class' => 'bg-panel-body border-panel border-rounded shadow-panel overflow-hidden flex flex-col w-full']) }}>
    @if($title || $sortable || isset($top))
        <div class="bg-panel-header text-h border-b-panel p-panel-header flex flex-row flex-wrap justify-between items-center gap-md {{ $headerClass }}">
            <div class="flex flex-row flex-wrap items-center gap-sm">
                @if($sortable)
                    <i class="bi bi-grip-vertical text-muted cursor-pointer"
                       data-sortable-handle
                       aria-hidden="true"></i>
                @endif
                @if($icon)
                    <i class="bi {{ $icon }} text-accent" aria-hidden="true"></i>
                @endif
                <span class="font-bold text-h">{{ $title }}</span>
            </div>
            @if(isset($top))
                <div class="flex flex-row flex-wrap items-center gap-sm">
                    {{ $top }}
                </div>
            @endif
        </div>
    @endif
    <div @if($sortableUrl) x-data="sortableHelper(@js($sortableUrl), @js($sortField))" @endif
         class="p-panel-body flex flex-col gap-md flex-grow">
        {{ $slot }}
    </div>
</div>