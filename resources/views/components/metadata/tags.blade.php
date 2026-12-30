{{-- resources/views/components/metadata/tags.blade.php --}}
@props([
    'inputId' => null,
    'name' => '',
    'value' => '',
    'placeholder' => '',
    'xModel' => null,
    'required' => false,
    'tooltip' => '',
])

<input @if($inputId) id="{{ $inputId }}" @endif
    type="text"
    name="{{ $name }}"
    value="{{ is_array($value) ? implode(', ', $value) : $value }}"
    placeholder="{{ $placeholder ?: lexicon('placeholder_common_CommaTags', 'Enter comma-separated tags...') }}"
    data-metadata-tags="true"
    @if($xModel) x-model="{{ $xModel }}" @endif
    @if($required) required @endif
    @if($tooltip)
        x-tooltip="'{{ addslashes($tooltip) }}'"
        title="{{ $tooltip }}"
        aria-label="{{ $tooltip }}"
    @endif
    {{ $attributes->merge(['class' => 'w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent']) }}>