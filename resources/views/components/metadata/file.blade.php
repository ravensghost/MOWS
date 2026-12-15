{{-- resources/views/components/metadata/file.blade.php --}}
@props([
    'inputId' => null,
    'name' => '',
    'required' => false,
    'tooltip' => '',
])

<input @if($inputId) id="{{ $inputId }}" @endif
       type="file"
       name="{{ $name }}"
       @if($required) required @endif
       @if($tooltip)
           x-tooltip="'{{ addslashes($tooltip) }}'"
           title="{{ $tooltip }}"
           aria-label="{{ $tooltip }}"
       @endif
       {{ $attributes->merge(['class' => 'w-full p-input bg-input text-input-file border-input border-rounded text-sm file-input-engine']) }}>