{{-- resources/views/components/banner-display.blade.php --}}
@props([
    'src' => null,
    'title' => null,
    'href' => '/',
    'tooltip' => null,
    'alt' => null,
    'decorative' => false,
    'showBanner' => true,
    'showLogo' => true,
    'showTitle' => true,
])

@php
    $resolvedHref = function_exists('helper_url') ? helper_url((string) $href) : (string) $href;
    $resolvedAlt = $decorative ? '' : (string) ($alt ?? $title ?? config('app.name', 'MOWS Engine'));
@endphp

@if($showBanner)
    <header {{ $attributes->merge(['class' => 'bg-banner-image bg-panel-header border-b border-panel-border w-full']) }}>
        <div class="w-full max-w-site mx-auto px-4 py-4 flex items-center gap-4">
            <a href="{{ $resolvedHref }}"
               @if($tooltip)
                   title="{{ $tooltip }}"
                   aria-label="{{ $tooltip }}"
               @endif
               class="inline-flex items-center gap-3 no-underline group focus:outline-none">
                @if($showLogo && $src)
                    <img src="{{ $src }}"
                         alt="{{ $resolvedAlt }}"
                         @if($decorative) aria-hidden="true" @endif
                         class="h-12 w-auto object-contain shrink-0">
                @endif

                @if($showTitle && $title)
                    <span class="text-xl sm:text-2xl font-bold tracking-tight text-text-h group-hover:text-accent transition-colors">
                        {{ $title }}
                    </span>
                @endif
            </a>

            @if(! $slot->isEmpty())
                <div class="ms-auto flex items-center gap-2">
                    {{ $slot }}
                </div>
            @endif
        </div>
    </header>
@endif