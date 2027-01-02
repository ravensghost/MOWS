{{-- resources/views/components/page-header.blade.php --}}
@props([
    'title',
    'subtitle' => null,
    'icon' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-b border-panel-border pb-4 mb-6']) }}>
    <div class="flex items-start gap-3 min-w-0">
        @if($icon)
            <span class="shrink-0 inline-flex items-center justify-center size-10 rounded-lg bg-panel-header border border-panel-border text-accent">
                <i class="bi {{ $icon }} text-lg" aria-hidden="true"></i>
            </span>
        @endif

        <div class="min-w-0 text-start">
            <h1 class="text-2xl font-bold tracking-tight text-text-h truncate">
                {{ $title }}
            </h1>

            @if($subtitle)
                <p class="mt-1 text-sm text-text-muted leading-relaxed">
                    {{ $subtitle }}
                </p>
            @endif
        </div>
    </div>

    @if(isset($actions) && ! $actions->isEmpty())
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            {{ $actions }}
        </div>
    @endif
</div>