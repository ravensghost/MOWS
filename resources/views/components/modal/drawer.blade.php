{{-- resources/views/components/modal/drawer.blade.php --}}
@props([
    'show' => 'open',
    'closeExpression' => 'open = false',
    'resolvedWidth' => 'max-w-lg',
    'closeOnOutside' => true,
    'backdropClass' => '',
])

<template x-teleport="body">
    <div x-show="{{ $show }}"
         x-cloak
         x-trap.noscroll="{{ $show }}"
         @keydown.escape.window="{{ $closeExpression }}"
         class="fixed inset-0 z-100 flex flex-row justify-end bg-backdrop {{ $backdropClass }}"
         role="dialog"
         aria-modal="true">
        @if($closeOnOutside)
            <div class="flex-grow" @click="{{ $closeExpression }}"></div>
        @endif

        <div {{ $attributes->merge(['class' => "w-full {$resolvedWidth} h-screen bg-panel-body border-l-panel shadow-panel flex flex-col overflow-hidden"]) }}>
            @if(isset($top))
                <div class="bg-panel-header text-h border-b-panel p-panel-header bar-between">
                    <div class="cluster-sm font-bold text-h">{{ $top }}</div>
                    <x-button type="button" variant="ghost" size="sm" icon="bi-x-lg" @click="{{ $closeExpression }}" />
                </div>
            @endif

            <div class="p-panel-body flex-grow overflow-y-auto stack-md">
                {{ $slot }}
            </div>

            @if(isset($bottom))
                <div class="bg-panel-header border-t-actions p-panel-header flex flex-row flex-wrap items-center justify-end gap-sm">
                    {{ $bottom }}
                </div>
            @endif
        </div>
    </div>
</template>