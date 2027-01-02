{{-- resources/views/components/warning-alert.blade.php --}}
@props([
    'title' => null,
    'icon' => 'bi-exclamation-triangle-fill',
    'dismissible' => false,
])

<div role="alert" {{ $attributes->merge(['class' => 'relative rounded-lg border border-warning/30 bg-warning/10 p-4 text-text-p']) }}>
    <div class="flex items-start gap-3">
        <div class="shrink-0 text-warning mt-0.5">
            <i class="bi {{ $icon }} text-lg" aria-hidden="true"></i>
        </div>

        <div class="flex-1 min-w-0 text-sm leading-relaxed text-start">
            @if($title)
                <h5 class="font-semibold text-text-h mb-1">{{ $title }}</h5>
            @endif

            <div>{{ $slot }}</div>

            @if(isset($actions) && ! $actions->isEmpty())
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    {{ $actions }}
                </div>
            @endif
        </div>

        @if($dismissible)
            <button type="button"
                    @click="$el.closest('[role=alert]').remove()"
                    class="shrink-0 text-text-muted hover:text-text-h focus:outline-none"
                    aria-label="{{ trans()->has('common.dismiss') ? __('common.dismiss') : 'Dismiss' }}">
                <i class="bi bi-x-lg text-sm" aria-hidden="true"></i>
            </button>
        @endif
    </div>
</div>