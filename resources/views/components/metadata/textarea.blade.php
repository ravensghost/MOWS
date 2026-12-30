{{-- resources/views/components/metadata/textarea.blade.php --}}
@props([
    'inputId' => null,
    'name' => '',
    'value' => '',
    'placeholder' => '',
    'xModel' => null,
    'required' => false,
    'dictation' => false,
    'tooltip' => '',
])

@if($dictation)
    <div x-data="{ isListening: false, canDictate: Boolean(window.VoiceDictation && window.VoiceDictation.isSupported()) }"
         class="stack-xs w-full">
        <div x-show="canDictate" x-cloak class="flex flex-row justify-end">
            <x-button type="button"
                variant="ghost"
                size="sm"
                icon="bi-mic"
                :tooltip="lexicon('tooltip_common_VoiceDictation', 'Dictate text using your browser microphone (100% local, zero AI)')"
                @click="window.VoiceDictation.toggle($refs.dictationTarget, { onStateChange: (state) => { isListening = state; } })">
                <span x-show="!isListening">{{ lexicon('btn_common_Dictate', 'Dictate') }}</span>
                <span x-show="isListening" x-cloak class="text-danger font-bold">{{ lexicon('btn_common_StopDictation', 'Listening...') }}</span>
            </x-button>
        </div>

        <textarea x-ref="dictationTarget"
            @if($inputId) id="{{ $inputId }}" @endif
            name="{{ $name }}"
            placeholder="{{ $placeholder }}"
            @if($xModel) x-model="{{ $xModel }}" @endif
            @if($required) required @endif
            @if($tooltip)
                x-tooltip="'{{ addslashes($tooltip) }}'"
                title="{{ $tooltip }}"
                aria-label="{{ $tooltip }}"
            @endif
            {{ $attributes->merge(['class' => 'w-full p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent min-h-48']) }}>{{ $slot->isNotEmpty() ? $slot : $value }}</textarea>
    </div>
@else
    <textarea @if($inputId) id="{{ $inputId }}" @endif
        name="{{ $name }}"
        placeholder="{{ $placeholder }}"
        @if($xModel) x-model="{{ $xModel }}" @endif
        @if($required) required @endif
        @if($tooltip)
            x-tooltip="'{{ addslashes($tooltip) }}'"
            title="{{ $tooltip }}"
            aria-label="{{ $tooltip }}"
        @endif
        {{ $attributes->merge(['class' => 'w-full p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent min-h-48']) }}>{{ $slot->isNotEmpty() ? $slot : $value }}</textarea>
@endif