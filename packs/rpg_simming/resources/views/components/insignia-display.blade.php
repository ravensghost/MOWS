{{-- resources/views/components/display/insignia.blade.php --}}
@props([
    'sandbox' => false,
    'label' => null,
    'modalKey' => 'insignia',
    'baseLayer' => '#1a1a1aFF',
    'divisionColour' => '#ffffffFF',
])

@if($sandbox && !$label)
    <span class="text-xs font-bold text-muted uppercase text-wider">
        {{ lexicon('label_Insignia_LivePreview', 'Live Insignia Preview') }}
    </span>
@endif

<div {{ $attributes->merge(['class' => 'flex items-center justify-center p-3 drop-shadow-badge w-full']) }}>
    <x-badge type="insignia"
             :baseLayer="$baseLayer"
             :divisionColour="$divisionColour"
             :reactive="true" />
</div>

<div class="flex flex-col items-center gap-xs text-center">
    <span class="font-bold text-h text-sm" x-text="modals.{{ $modalKey }}.insignia_title || '{{ addslashes(lexicon('label_Insignia_PreviewTitlePlaceholder', 'Insignia Title')) }}'"></span>
    <span class="text-xs text-muted" x-text="modals.{{ $modalKey }}.abbreviated_title ? '(' + modals.{{ $modalKey }}.abbreviated_title + ')' : ''"></span>
</div>