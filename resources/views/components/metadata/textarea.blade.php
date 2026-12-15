{{-- resources/views/components/metadata/textarea.blade.php --}}
@props([
    'inputId' => null,
    'name' => '',
    'value' => '',
    'placeholder' => '',
    'xModel' => null,
    'required' => false,
    'tooltip' => '',
])

<textarea @if($inputId) id="{{ $inputId }}" @endif
          name="{{ $name }}"
          placeholder="{{ $placeholder }}"
          @if($xModel) x-model="{{ $xModel }}" @endif
          @if($required) required @endif
          @if($tooltip)
              x-tooltip="'{{ addslashes($tooltip) }}'"
              title="{{ $tooltip }}"
              aria-label="{{ $tooltip }}"
          @endif
          {{ $attributes->merge(['class' => 'w-full p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent min-h-48']) }}>{{ $slot->isNotEmpty() ? $slot : $value }}</textarea>