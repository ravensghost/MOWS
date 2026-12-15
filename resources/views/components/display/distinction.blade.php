{{-- resources/views/components/display/distinction.blade.php --}}
@props([
    'sandbox' => false,
    'label' => null,
])

@if($sandbox && !$label)
    <span class="text-xs font-bold text-muted uppercase text-wider">
        {{ lexicon('label_Distinctions_LivePreview', 'Live Distinction Preview') }}
    </span>
@endif

<div {{ $attributes->merge(['class' => 'flex items-center justify-center p-3 drop-shadow-badge w-full']) }}>
    {{ $slot }}
</div>