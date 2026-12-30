{{-- resources/views/components/date/system.blade.php --}}
@props([
    'primary' => null,
    'secondary' => null,
    'tooltip' => null,
    'iso' => null,
])

<span @if($tooltip)
          x-tooltip="'{{ addslashes($tooltip) }}'"
          title="{{ $tooltip }}"
          aria-label="{{ $tooltip }}"
      @endif
      {{ $attributes->merge(['class' => 'inline-flex flex-col gap-xs']) }}>
    <time @if($iso) datetime="{{ $iso }}" @endif class="text-sm text-p">
        {{ $slot->isNotEmpty() ? $slot : $primary }}
    </time>
    @if($secondary)
        <span class="text-xs text-muted">{{ $secondary }}</span>
    @endif
</span>