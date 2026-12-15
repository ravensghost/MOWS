{{-- resources/views/components/metadata/chronological.blade.php --}}
@props([
    'inputId' => null,
    'name' => '',
    'value' => '',
    'placeholder' => '',
    'xModel' => null,
    'required' => false,
    'tooltip' => '',
    'inUniverseDate' => null,
    'mappedRealDate' => null,
])

<div class="flex flex-col gap-xs w-full">
    <input @if($inputId) id="{{ $inputId }}" @endif
           type="text"
           name="{{ $name }}"
           value="{{ $value }}"
           placeholder="{{ $placeholder }}"
           data-flatpickr
           @if($xModel) x-model="{{ $xModel }}" @endif
           @if($required) required @endif
           @if($tooltip)
               x-tooltip="'{{ addslashes($tooltip) }}'"
               title="{{ $tooltip }}"
               aria-label="{{ $tooltip }}"
           @endif
           {{ $attributes->merge(['class' => 'w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent']) }}>
    @if($inUniverseDate || $mappedRealDate)
        <div class="flex flex-row flex-wrap items-center justify-between gap-xs text-xs text-muted">
            @if($inUniverseDate)
                <span>{{ $inUniverseDate }}</span>
            @endif
            @if($mappedRealDate)
                <span>{{ $mappedRealDate }}</span>
            @endif
        </div>
    @endif
</div>