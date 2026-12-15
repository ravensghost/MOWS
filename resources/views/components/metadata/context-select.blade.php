{{-- resources/views/components/metadata/context-select.blade.php --}}
@props([
    'inputId' => null,
    'name' => '',
    'value' => '',
    'xModel' => null,
    'required' => false,
    'bare' => false,
    'detailedLabels' => false,
    'tooltip' => '',
])

@php
    $contextName = $name ?: 'display_target';
    $contextValue = $value !== '' ? $value : 'BOTH';
@endphp

<select @if($inputId && !$bare) id="{{ $inputId }}" @endif
        name="{{ $contextName }}"
        @if($xModel) x-model="{{ $xModel }}" @endif
        @if($required) required @endif
        @if($tooltip)
            x-tooltip="'{{ addslashes($tooltip) }}'"
            title="{{ $tooltip }}"
            aria-label="{{ $tooltip }}"
        @endif
        {{ $attributes->merge(['class' => 'h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent' . ($bare ? '' : ' w-full')]) }}>
    @if($slot->isNotEmpty())
        {{ $slot }}
    @elseif($detailedLabels)
        <option value="BOTH" @selected($contextValue === 'BOTH')>{{ lexicon('label_Distinctions_OptBoth', 'BOTH (User & Character)') }}</option>
        <option value="IC" @selected($contextValue === 'IC')>{{ lexicon('label_Distinctions_OptIC', 'IC (Character Only)') }}</option>
        <option value="OOC" @selected($contextValue === 'OOC')>{{ lexicon('label_Distinctions_OptOOC', 'OOC (User Only)') }}</option>
    @else
        <option value="BOTH" @selected($contextValue === 'BOTH')>{{ lexicon('label_ChronologicalRegisters_OptBoth', 'BOTH') }}</option>
        <option value="IC" @selected($contextValue === 'IC')>{{ lexicon('label_ChronologicalRegisters_OptIcOnly', 'IC Only') }}</option>
        <option value="OOC" @selected($contextValue === 'OOC')>{{ lexicon('label_ChronologicalRegisters_OptOocOnly', 'OOC Only') }}</option>
    @endif
</select>