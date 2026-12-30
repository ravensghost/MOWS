{{-- resources/views/components/display/image.blade.php --}}
@props([
    'url' => null,
    'alt' => '',
    'decorative' => false,
    'href' => null,
    'lightbox' => false,
    'gallery' => null,
])

@php
    $fallbackAlt = $decorative
        ? ''
        : (trim((string) $alt) !== '' ? trim((string) $alt) : lexicon('label_common_Image', 'Image'));
@endphp

@if($url)
    @if($href)
        <a href="{{ $href }}"
           class="block w-full overflow-hidden border-rounded relative flex items-center justify-center"
           @if($fallbackAlt !== '')
               aria-label="{{ $fallbackAlt }}"
               title="{{ $fallbackAlt }}"
               x-tooltip="'{{ addslashes($fallbackAlt) }}'"
           @endif>
            <img src="{{ $url }}"
                 alt="{{ $fallbackAlt }}"
                 @if($decorative) aria-hidden="true" @endif
                 {{ $attributes->merge(['class' => 'w-full h-auto object-cover border-rounded border-panel block']) }}>
        </a>
    @elseif($lightbox)
        <a href="{{ $url }}"
           class="glightbox block w-full overflow-hidden border-rounded relative flex items-center justify-center drop-shadow-badge"
           @if($gallery) data-gallery="{{ $gallery }}" @endif
           @if($fallbackAlt !== '')
               data-glightbox="title: {{ $fallbackAlt }}"
               aria-label="{{ $fallbackAlt }}"
               title="{{ $fallbackAlt }}"
               x-tooltip="'{{ addslashes($fallbackAlt) }}'"
           @endif>
            <img src="{{ $url }}"
                 alt="{{ $fallbackAlt }}"
                 @if($decorative) aria-hidden="true" @endif
                 {{ $attributes->merge(['class' => 'w-full h-auto object-cover border-rounded border-panel block']) }}>
        </a>
    @else
        <img src="{{ $url }}"
             alt="{{ $fallbackAlt }}"
             @if($decorative) aria-hidden="true" @endif
             {{ $attributes->merge(['class' => 'w-full h-auto object-cover border-rounded border-panel block']) }}>
    @endif
@else
    <x-empty type="collection"
        icon="bi-image"
        :message="lexicon('msg_common_ImageNotConfigured', 'No image URL has been configured.')" />
@endif