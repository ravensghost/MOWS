{{-- resources/views/components/modal/drawer.blade.php --}}
@props([
    'show' => 'open',
    'closeExpression' => 'open = false',
    'resolvedWidth' => 'max-w-lg',
    'closeOnOutside' => true,
    'backdropClass' => '',
    'persistKey' => null,
])

@php
    $persistKeyValue = is_string($persistKey) && trim($persistKey) !== ''
        ? trim($persistKey)
        : null;
    $showExpression = trim((string) $show);
    $canPersistShow = $persistKeyValue !== null
        && preg_match('/^[a-zA-Z_$][a-zA-Z0-9_$.]*$/', $showExpression) === 1;
@endphp

<template x-teleport="body">
    <div x-show="{{ $show }}"
        x-cloak
        x-trap.noscroll="{{ $show }}"
        @keydown.escape.window="{{ $closeExpression }}"
        @if($canPersistShow)
            x-data="{ drawerPersistedOpen: $persist(false).as('{{ addslashes($persistKeyValue) }}') }"
            x-init="if (drawerPersistedOpen) { {{ $showExpression }} = true; } $watch('{{ addslashes($showExpression) }}', (value) => { drawerPersistedOpen = Boolean(value); });"
        @endif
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
                    <x-button type="button"
                        variant="ghost"
                        size="sm"
                        icon="bi-x-lg"
                        :tooltip="lexicon('tooltip_common_CloseModal', 'Close Modal')"
                        @click="{{ $closeExpression }}" />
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