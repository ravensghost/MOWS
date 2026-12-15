{{-- resources/views/components/empty.blade.php --}}
@props([
    'type' => 'collection',
    'icon' => null,
    'message' => null,
])

@switch($type)
    @case('search')
        <x-empty.search :icon="$icon" :message="$message" {{ $attributes }}>{{ $slot }}</x-empty.search>
        @break

    @case('loading')
        <x-empty.loading :icon="$icon" :message="$message" {{ $attributes }}>{{ $slot }}</x-empty.loading>
        @break

    @case('collection')
    @default
        <x-empty.collection :icon="$icon" :message="$message" {{ $attributes }}>{{ $slot }}</x-empty.collection>
@endswitch