{{-- resources/views/components/alert/danger.blade.php --}}
@props([
    'title' => null,
    'icon' => null,
    'dismissible' => false,
    'persistKey' => null,
])

{{-- Critical `danger` alerts never persist dismissal into localStorage. --}}
<div role="alert"
    @if($dismissible) x-data="{ dismissed: false }" x-show="!dismissed" x-cloak @endif
    {{ $attributes->merge(['class' => 'bg-badge-danger border-danger border-rounded p-4 flex flex-row flex-wrap items-start justify-between gap-md w-full']) }}>
    <div class="flex flex-row items-start gap-sm flex-grow">
        <i class="bi {{ $icon ?? 'bi-exclamation-octagon' }} text-danger-light text-lg flex-shrink-0" aria-hidden="true"></i>
        <div class="flex flex-col gap-xs flex-grow">
            @if($title)
                <span class="font-bold text-sm text-danger-light">{{ $title }}</span>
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