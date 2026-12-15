{{-- resources/views/components/tab/sub.blade.php --}}
@props([
    'title' => '',
    'icon' => null,
])

<div {{ $attributes->merge(['class' => 'bg-panel-sub border-panel border-rounded p-3 flex flex-col gap-sm w-full']) }}>
    @if($title || isset($top))
        <div class="flex flex-row flex-wrap justify-between items-center gap-sm">
            @if($title)
                <span class="text-xs font-bold text-h uppercase text-wider flex flex-row items-center gap-xs">
                    @if($icon)
                        <i class="bi {{ $icon }} text-accent" aria-hidden="true"></i>
                    @endif
                    <span>{{ $title }}</span>
                </span>
            @endif
            @if(isset($top))
                <div class="flex flex-row flex-wrap items-center gap-sm">
                    {{ $top }}
                </div>
            @endif
        </div>
    @endif
    <div class="flex flex-col gap-sm w-full">
        {{ $slot }}
    </div>
</div>