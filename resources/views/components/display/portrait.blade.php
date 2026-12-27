{{-- resources/views/components/display/portrait.blade.php --}}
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
        : (trim((string) $alt) !== '' ? trim((string) $alt) : lexicon('label_common_PersonaPortrait', 'Persona Portrait'));
@endphp

@if($url)
    @if($href)
        <a href="{{ $href }}"
           class="block overflow-hidden border-rounded relative flex items-center justify-center"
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
           class="glightbox block overflow-hidden border-rounded relative flex items-center justify-center drop-shadow-badge"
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
        icon="bi-person-bounding-box"
        :message="lexicon('msg_common_NoPortraitAvailable', 'No portrait available.')" />
@endif