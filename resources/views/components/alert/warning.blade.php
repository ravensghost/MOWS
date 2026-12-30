{{-- resources/views/components/alert/warning.blade.php --}}
@props([
    'title' => null,
    'icon' => null,
    'dismissible' => false,
    'persistKey' => null,
])

@php
    $persistKeyValue = is_string($persistKey) && trim($persistKey) !== ''
        ? trim($persistKey)
        : null;
@endphp

<div role="alert"
    @if($dismissible)
        @if($persistKeyValue !== null)
            x-data="{ dismissed: $persist(false).as('{{ addslashes($persistKeyValue) }}') }"
        @else
            x-data="{ dismissed: false }"
        @endif
        x-show="!dismissed"
        x-cloak
    @endif
    {{ $attributes->merge(['class' => 'bg-badge-warning border-warning border-rounded p-4 flex flex-row flex-wrap items-start justify-between gap-md w-full']) }}>
    <div class="flex flex-row items-start gap-sm flex-grow">
        <i class="bi {{ $icon ?? 'bi-exclamation-triangle' }} text-warning text-lg flex-shrink-0" aria-hidden="true"></i>
        <div class="flex flex-col gap-xs flex-grow">
            @if($title)
                <span class="font-bold text-sm text-warning">{{ $title }}</span>
            @endif
            @if($slot->isNotEmpty())
                <div class="text-sm text-p">{{ $slot }}</div>
            @endif
        </div>
    </div>

    @if(isset($actions) || $dismissible)
        <div class="flex flex-row flex-wrap items-center gap-sm flex-shrink-0">
            @if(isset($actions))
                {{ $actions }}
            @endif
            @if($dismissible)
                <x-button type="button"
                    variant="ghost"
                    size="sm"
                    icon="bi-x-lg"
                    :tooltip="lexicon('tooltip_common_DismissAlert', 'Dismiss notice')"
                    @click="dismissed = true" />
            @endif
        </div>
    @endif
</div>