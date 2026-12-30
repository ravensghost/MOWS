{{-- resources/views/components/metadata/range.blade.php --}}
@props([
    'inputId' => null,
    'name' => '',
    'value' => 50,
    'min' => 0,
    'max' => 100,
    'step' => 1,
    'xModel' => null,
    'tooltip' => '',
])

<div class="cluster-sm w-full"
     @if(!$xModel) x-data="{ rangeVal: {{ is_numeric($value) ? $value : $min }} }" @endif>
    <input @if($inputId) id="{{ $inputId }}" @endif
        type="range"
        name="{{ $name }}"
        min="{{ $min }}"
        max="{{ $max }}"
        step="{{ $step }}"
        @if($xModel) x-model="{{ $xModel }}" @else x-model="rangeVal" value="{{ $value }}" @endif
        @if($tooltip)
            x-tooltip="'{{ addslashes($tooltip) }}'"
            title="{{ $tooltip }}"
            aria-label="{{ $tooltip }}"
        @endif
        {{ $attributes->merge(['class' => 'w-full cursor-pointer']) }}>

    <span class="text-xs font-mono text-accent whitespace-nowrap"
          x-text="{{ $xModel ?: 'rangeVal' }}"></span>
</div>