{{-- resources/views/components/display/progress.blade.php --}}
@props([
    'value' => 0,
    'max' => 100,
    'label' => null,
    'variant' => 'primary',
    'showPercent' => true,
])

@php
    $safeMax = max(1, (float) $max);
    $safeValue = max(0, min($safeMax, (float) $value));
    $percent = round(($safeValue / $safeMax) * 100, 1);
    $barClass = match ($variant) {
        'success' => 'bg-success',
        'warning' => 'bg-warning',
        'danger'  => 'bg-danger',
        default   => 'bg-primary',
    };
@endphp

<div {{ $attributes->merge(['class' => 'stack-xs w-full']) }}>
    @if($label || $showPercent)
        <div class="bar-between">
            @if($label)
                <span class="text-xs font-bold text-h">{{ $label }}</span>
            @endif
            @if($showPercent)
                <span class="text-xs font-mono text-muted">{{ $percent }}%</span>
            @endif
        </div>
    @endif

    <div class="w-full bg-panel-sub border-panel border-rounded-pill overflow-hidden h-3"
         role="progressbar"
         aria-valuenow="{{ $safeValue }}"
         aria-valuemin="0"
         aria-valuemax="{{ $safeMax }}">
        <div class="{{ $barClass }} h-full transition-all"
             x-data="{ pct: {{ $percent }} }"
             x-bind:style="'width: ' + pct + '%'"></div>
    </div>
</div>