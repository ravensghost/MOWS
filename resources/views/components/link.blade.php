{{-- resources/views/components/link.blade.php --}}
@props([
    'href' => '#',
    'variant' => 'default',
    'target' => null,
    'external' => false,
    'icon' => null,
    'tooltip' => '',
])

@php
    $resolvedTarget = $external ? '_blank' : $target;
    $isBlank = $resolvedTarget === '_blank';

    $variantClasses = match (strtolower(trim((string) $variant))) {
        'muted' => 'text-muted hover-text-h',
        'nav' => 'font-bold text-sm text-input-muted hover-text-accent',
        'brand' => 'flex flex-row items-center gap-md text-h',
        default => 'text-accent hover-text-h',
    };

    $iconLayoutClass = ($icon && strtolower(trim((string) $variant)) !== 'brand')
        ? 'cluster-xs'
        : '';

    $baseClasses = trim("no-underline transition-colors {$iconLayoutClass} {$variantClasses}");
    $resolvedTooltip = trim((string) $tooltip);
@endphp

<a href="{{ $href }}"
   @if($resolvedTarget) target="{{ $resolvedTarget }}" @endif
   @if($isBlank) rel="noopener noreferrer" @endif
   @if($resolvedTooltip !== '')
       x-tooltip="'{{ addslashes($resolvedTooltip) }}'"
       title="{{ $resolvedTooltip }}"
       aria-label="{{ $resolvedTooltip }}"
   @endif
   {{ $attributes->merge(['class' => $baseClasses]) }}>
    @if($icon)
        <i class="bi {{ $icon }}" aria-hidden="true"></i>
    @endif
    {{ $slot }}
</a>