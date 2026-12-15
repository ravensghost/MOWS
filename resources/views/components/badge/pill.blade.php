{{-- resources/views/components/badge/pill.blade.php --}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'icon' => null,
    'tooltip' => '',
])

@php
    $variantClasses = match(strtolower((string)$variant)) {
        'info' => 'bg-badge-info text-accent border-info',
        'success', 'active' => 'bg-badge-success text-success border-success',
        'warning' => 'bg-badge-warning text-warning border-warning',
        'danger' => 'bg-badge-danger text-danger-light border-danger',
        'muted', 'completed', 'planned' => 'bg-panel-sub text-muted border-panel',
        default => 'bg-badge-primary text-accent border-accent',
    };
@endphp

<span @if($tooltip)
          x-tooltip="'{{ addslashes($tooltip) }}'"
          title="{{ $tooltip }}"
          aria-label="{{ $tooltip }}"
      @endif
      {{ $attributes->merge(['class' => "inline-block p-badge border-rounded-pill text-xs font-bold uppercase text-wider whitespace-nowrap leading-none {$variantClasses}"]) }}>
    @if($icon)
        <i class="bi {{ $icon }}" aria-hidden="true"></i>
    @endif
    {{ $slot }}
</span>