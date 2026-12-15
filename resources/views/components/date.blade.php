{{-- resources/views/components/date.blade.php --}}
@props([
    'type' => 'system',
    'primary' => null,
    'secondary' => null,
    'tooltip' => null,
    'iso' => null,
])

@switch($type)
    @case('narrative')
        <x-date.narrative
            :primary="$primary"
            :secondary="$secondary"
            :tooltip="$tooltip"
            :iso="$iso"
            {{ $attributes }}>
            {{ $slot }}
        </x-date.narrative>
        @break

    @case('system')
    @default
        <x-date.system
            :primary="$primary"
            :secondary="$secondary"
            :tooltip="$tooltip"
            :iso="$iso"
            {{ $attributes }}>
            {{ $slot }}
        </x-date.system>
@endswitch