{{-- resources/views/components/empty-state.blade.php --}}
@props([
    'title' => null,
    'message' => null,
    'icon' => 'bi-inbox',
])

<div {{ $attributes->merge(['class' => 'rounded-lg border border-dashed border-panel-border bg-panel-sub p-8 text-center flex flex-col items-center justify-center gap-2']) }}>
    @if($icon)
        <div class="inline-flex items-center justify-center size-12 rounded-full bg-panel-header border border-panel-border text-text-muted mb-1">
            <i class="bi {{ $icon }} text-xl" aria-hidden="true"></i>
        </div>
    @endif

    @if($title)
        <h3 class="text-base font-semibold text-text-h">
            {{ $title }}
        </h3>
    @endif

    @if($message)
        <p class="text-sm text-text-muted max-w-md">
            {{ $message }}
        </p>
    @endif

    @if(! $slot->isEmpty())
        <div class="mt-2">
            {{ $slot }}
        </div>
    @endif

    @if(isset($actions) && ! $actions->isEmpty())
        <div class="mt-3 flex flex-wrap items-center justify-center gap-2">
            {{ $actions }}
        </div>
    @endif
</div>