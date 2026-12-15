{{-- resources/views/components/metadata/checkbox.blade.php --}}
@props([
    'inputId' => null,
    'name' => '',
    'value' => '',
    'label' => '',
    'xModel' => null,
    'required' => false,
    'tooltip' => '',
])

<input @if($inputId) id="{{ $inputId }}" @endif
       type="checkbox"
       name="{{ $name }}"
       value="{{ $value !== '' ? $value : '1' }}"
       @if($xModel) x-model="{{ $xModel }}" @endif
       @if($required) required @endif
       @if($tooltip)
           x-tooltip="'{{ addslashes($tooltip) }}'"
           title="{{ $tooltip }}"
           aria-label="{{ $tooltip }}"
       @endif
       {{ $attributes->merge(['class' => 'w-4 h-4 m-0 bg-input border-input border-rounded-sm grid items-center justify-center checkbox-engine cursor-pointer']) }}>
@if($label)
    <label @if($inputId) for="{{ $inputId }}" @endif class="text-sm text-p cursor-pointer">{{ $label }}</label>
@endif