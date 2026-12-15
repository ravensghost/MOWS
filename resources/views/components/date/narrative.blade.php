{{-- resources/views/components/date/narrative.blade.php --}}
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
    <span class="text-sm font-bold text-p">
        {{ $slot->isNotEmpty() ? $slot : $primary }}
    </span>
    @if($secondary)
        <time @if($iso) datetime="{{ $iso }}" @endif class="text-xs text-muted">
            {{ $secondary }}
        </time>
    @endif
</span>