{{-- resources/views/components/metadata/hidden.blade.php --}}
@props([
    'inputId' => null,
    'name' => '',
    'value' => '',
    'xModel' => null,
])

<input @if($inputId) id="{{ $inputId }}" @endif
       type="hidden"
       name="{{ $name }}"
       value="{{ $value }}"
       @if($xModel) x-model="{{ $xModel }}" @endif
       {{ $attributes }}>