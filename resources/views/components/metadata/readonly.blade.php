{{-- resources/views/components/metadata/readonly.blade.php --}}
@props([
    'label' => '',
    'value' => '',
    'tooltip' => '',
])

<div @if($tooltip)
         x-tooltip="'{{ addslashes($tooltip) }}'"
         title="{{ $tooltip }}"
         aria-label="{{ $tooltip }}"
     @endif
     {{ $attributes->merge(['class' => 'flex flex-col gap-xs w-full']) }}>
    @if($label)
        <span class="text-xs font-bold text-muted uppercase text-wider">{{ $label }}</span>
    @endif
    <div class="text-sm text-p">
        {{ $slot->isNotEmpty() ? $slot : ($value !== '' ? $value : '—') }}
    </div>
</div>