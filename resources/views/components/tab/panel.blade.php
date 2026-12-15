{{-- resources/views/components/tab/panel.blade.php --}}
@props([
    'title' => '',
    'icon' => null,
    'headerClass' => '',
])

<div {{ $attributes->merge(['class' => 'bg-panel-body border-panel border-rounded shadow-panel overflow-hidden flex flex-col w-full']) }}>
    @if($title || isset($top))
        <div class="bg-panel-header text-h border-b-panel p-panel-header flex flex-row flex-wrap justify-between items-center gap-md {{ $headerClass }}">
            <div class="flex flex-row flex-wrap items-center gap-sm">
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
    <div class="p-panel-body flex flex-col gap-md flex-grow">
        {{ $slot }}
    </div>
</div>