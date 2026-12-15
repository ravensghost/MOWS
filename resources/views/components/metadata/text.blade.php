{{-- resources/views/components/metadata/text.blade.php --}}
@props([
    'type' => 'text',
    'inputId' => null,
    'name' => '',
    'value' => '',
    'placeholder' => '',
    'prefix' => null,
    'xModel' => null,
    'required' => false,
    'autocomplete' => '',
    'tooltip' => '',
])

@if($prefix)
    <div class="flex flex-row flex-nowrap items-center bg-input border-input border-rounded overflow-hidden transition-colors hover-border-accent"
         @if($tooltip)
             x-tooltip="'{{ addslashes($tooltip) }}'"
             title="{{ $tooltip }}"
             aria-label="{{ $tooltip }}"
         @endif>
        <span class="px-2 text-sm text-muted bg-panel-header h-input flex items-center justify-center select-none">{{ $prefix }}</span>
        <input @if($inputId) id="{{ $inputId }}" @endif
               name="{{ $name }}"
               type="{{ $type }}"
               value="{{ $value }}"
               placeholder="{{ $placeholder }}"
               @if($required) required @endif
               @if($xModel) x-model="{{ $xModel }}" @endif
               @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif
               {{ $attributes->merge(['class' => 'w-full h-input p-input bg-transparent text-input border-none text-sm']) }}>
    </div>
@else
    <input @if($inputId) id="{{ $inputId }}" @endif
           name="{{ $name }}"
           type="{{ $type }}"
           value="{{ $value }}"
           placeholder="{{ $placeholder }}"
           @if($required) required @endif
           @if($xModel) x-model="{{ $xModel }}" @endif
           @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif
           @if($tooltip)
               x-tooltip="'{{ addslashes($tooltip) }}'"
               title="{{ $tooltip }}"
               aria-label="{{ $tooltip }}"
           @endif
           {{ $attributes->merge(['class' => 'w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent']) }}>
@endif