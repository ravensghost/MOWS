{{-- resources/views/components/alert.blade.php --}}
@props([
    'type' => 'info',
    'title' => null,
    'icon' => null,
    'dismissible' => false,
])

@switch($type)
    @case('warning')
        <x-alert.warning :title="$title" :icon="$icon" :dismissible="$dismissible" {{ $attributes }}>
            @if(isset($actions))
                <x-slot:actions>{{ $actions }}</x-slot:actions>
            @endif
            {{ $slot }}
        </x-alert.warning>
        @break

    @case('danger')
        <x-alert.danger :title="$title" :icon="$icon" :dismissible="$dismissible" {{ $attributes }}>
            @if(isset($actions))
                <x-slot:actions>{{ $actions }}</x-slot:actions>
            @endif
            {{ $slot }}
        </x-alert.danger>
        @break

    @case('success')
        <x-alert.success :title="$title" :icon="$icon" :dismissible="$dismissible" {{ $attributes }}>
            @if(isset($actions))
                <x-slot:actions>{{ $actions }}</x-slot:actions>
            @endif
            {{ $slot }}
        </x-alert.success>
        @break

    @case('info')
    @default
        <x-alert.info :title="$title" :icon="$icon" :dismissible="$dismissible" {{ $attributes }}>
            @if(isset($actions))
                <x-slot:actions>{{ $actions }}</x-slot:actions>
            @endif
            {{ $slot }}
        </x-alert.info>
@endswitch