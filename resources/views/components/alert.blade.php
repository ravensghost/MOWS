{{-- resources/views/components/alert.blade.php --}}
@props([
    'type' => 'info',
    'title' => null,
    'icon' => null,
    'dismissible' => false,
    'stateKey' => null,
    'lockState' => false,
])

@php
    $resolvedType = strtolower(trim((string) ($type ?: 'info')));
    $isDismissible = (bool) $dismissible;
    $isStateLocked = (bool) $lockState;
    $cleanStateKey = is_string($stateKey) ? trim($stateKey) : '';

    // Never persist dismissal on critical `danger` or `:lock-state="true"` alerts
    $persistKey = ($isDismissible && ! $isStateLocked && $resolvedType !== 'danger' && $cleanStateKey !== '')
        ? 'alert_dismissed:'.$cleanStateKey
        : null;
@endphp

@switch($resolvedType)
    @case('warning')
        <x-alert.warning
            :title="$title"
            :icon="$icon"
            :dismissible="$isDismissible"
            :persist-key="$persistKey"
            {{ $attributes }}>
            @if(isset($actions))
                <x-slot:actions>{{ $actions }}</x-slot:actions>
            @endif
            {{ $slot }}
        </x-alert.warning>
        @break

    @case('danger')
        <x-alert.danger
            :title="$title"
            :icon="$icon"
            :dismissible="$isDismissible"
            :persist-key="null"
            {{ $attributes }}>
            @if(isset($actions))
                <x-slot:actions>{{ $actions }}</x-slot:actions>
            @endif
            {{ $slot }}
        </x-alert.danger>
        @break

    @case('success')
        <x-alert.success
            :title="$title"
            :icon="$icon"
            :dismissible="$isDismissible"
            :persist-key="$persistKey"
            {{ $attributes }}>
            @if(isset($actions))
                <x-slot:actions>{{ $actions }}</x-slot:actions>
            @endif
            {{ $slot }}
        </x-alert.success>
        @break

    @case('info')
    @default
        <x-alert.info
            :title="$title"
            :icon="$icon"
            :dismissible="$isDismissible"
            :persist-key="$persistKey"
            {{ $attributes }}>
            @if(isset($actions))
                <x-slot:actions>{{ $actions }}</x-slot:actions>
            @endif
            {{ $slot }}
        </x-alert.info>
@endswitch