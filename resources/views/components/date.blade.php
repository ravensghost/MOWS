{{-- resources/views/components/date.blade.php --}}
@props([
    'type' => 'system',
    'primary' => null,
    'secondary' => null,
    'tooltip' => null,
    'iso' => null,
])

@php
    $normalisedIso = null;

    if ($iso instanceof \DateTimeInterface) {
        $normalisedIso = $iso->format(\DateTimeInterface::ATOM);
    } elseif (is_string($iso) && trim($iso) !== '') {
        $rawIso = trim($iso);

        try {
            $normalisedIso = \Illuminate\Support\Carbon::parse($rawIso)->toIso8601String();
        } catch (\Throwable) {
            // Fallback: replace a single space between date and time with 'T' for Safari/WebKit parity
            $normalisedIso = preg_replace('/^(\d{4}-\d{2}-\d{2})\s+(\d{2}:\d{2}(?::\d{2})?)$/', '$1T$2', $rawIso);
        }
    }
@endphp

@switch($type)
    @case('narrative')
        <x-date.narrative
            :primary="$primary"
            :secondary="$secondary"
            :tooltip="$tooltip"
            :iso="$normalisedIso"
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
            :iso="$normalisedIso"
            {{ $attributes }}>
            {{ $slot }}
        </x-date.system>
@endswitch