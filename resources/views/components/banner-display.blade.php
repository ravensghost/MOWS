{{-- resources/views/components/link.blade.php --}}
@props([
    'href' => '#',
    'variant' => 'default',
    'icon' => null,
    'tooltip' => null,
    'external' => false,
])

@php
    $resolvedHref = function_exists('helper_url') ? helper_url((string) $href) : (string) $href;

    $variantClasses = match ($variant) {
        'nav' => 'text-text-muted text-input-muted hover:text-text-h transition-colors',
        'muted' => 'text-text-muted text-muted hover:text-text-h transition-colors',
        'accent' => 'text-accent hover:underline font-medium',
        default => 'text-accent hover:underline',
    };
@endphp

<a href="{{ $resolvedHref }}"
   @if($external) target="_blank" rel="noopener noreferrer" @endif
   @if($tooltip)
       title="{{ $tooltip }}"
       aria-label="{{ $tooltip }}"
       x-tooltip="'{{ addslashes($tooltip) }}'"
   @endif
   {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 no-underline ' . $variantClasses]) }}>
    @if($icon)
        <i class="bi {{ $icon }}" aria-hidden="true"></i>
    @endif
    <span>{{ $slot }}</span>
</a>