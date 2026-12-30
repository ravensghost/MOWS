{{-- resources/views/components/date.blade.php --}}
@props([
    'type' => 'system',
    'primary' => null,
    'secondary' => null,
    'tooltip' => null,
    'iso' => null,
    'format' => 'd M Y H:i',
])

@php
    $normalisedIso = null;
    $resolvedPrimary = $primary;
    $parsedCarbon = null;

    if ($iso instanceof \DateTimeInterface) {
        $parsedCarbon = \Illuminate\Support\Carbon::instance($iso);
        $normalisedIso = $parsedCarbon->toIso8601String();
    } elseif (is_string($iso) && trim($iso) !== '') {
        $rawIso = trim($iso);

        try {
            $parsedCarbon = \Illuminate\Support\Carbon::parse($rawIso);
            $normalisedIso = $parsedCarbon->toIso8601String();
        } catch (\Throwable) {
            // Fallback: replace a single space between date and time with 'T' for Safari/WebKit parity
            $normalisedIso = preg_replace('/^(\d{4}-\d{2}-\d{2})\s+(\d{2}:\d{2}(?::\d{2})?)$/', '$1T$2', $rawIso);
        }
    }

    // Apply per-user timezone preference on system dates when a parseable timestamp is available
    if ($parsedCarbon !== null && $type === 'system') {
        $authUser = auth()->user();
        $userTimezone = ($authUser && method_exists($authUser, 'getAttr'))
            ? trim((string) $authUser->getAttr('timezone', ''))
            : '';

        if ($userTimezone !== '' && in_array($userTimezone, \DateTimeZone::listIdentifiers(), true)) {
            $localCarbon = $parsedCarbon->copy()->setTimezone($userTimezone);
            $normalisedIso = $localCarbon->toIso8601String();

            if ($resolvedPrimary === null || trim((string) $resolvedPrimary) === '') {
                $resolvedPrimary = $localCarbon->format($format).' '.$localCarbon->format('T');
            }
        } elseif ($resolvedPrimary === null || trim((string) $resolvedPrimary) === '') {
            $resolvedPrimary = $parsedCarbon->format($format);
        }
    }
@endphp

@switch($type)
    @case('narrative')
        <x-date.narrative
            :primary="$resolvedPrimary"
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
            :primary="$resolvedPrimary"
            :secondary="$secondary"
            :tooltip="$tooltip"
            :iso="$normalisedIso"
            {{ $attributes }}>
            {{ $slot }}
        </x-date.system>
@endswitch