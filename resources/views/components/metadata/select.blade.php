{{-- resources/views/components/metadata/select.blade.php --}}
@props([
    'inputId' => null,
    'name' => '',
    'xModel' => null,
    'required' => false,
    'tooltip' => '',
])

<select @if($inputId) id="{{ $inputId }}" @endif
        name="{{ $name }}"
        @if($xModel) x-model="{{ $xModel }}" @endif
        @if($required) required @endif
        @if($tooltip)
            x-tooltip="'{{ addslashes($tooltip) }}'"
            title="{{ $tooltip }}"
            aria-label="{{ $tooltip }}"
        @endif
        {{ $attributes->merge(['class' => 'w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent']) }}>
    {{ $slot }}
</select>