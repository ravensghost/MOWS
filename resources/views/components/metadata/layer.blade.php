{{-- resources/views/components/metadata/layer.blade.php --}}
@props([
    'modalKey' => 'insignia',
    'midShapes' => null,
    'topShapes' => null,
])

@php
    $resolvedMidShapes = $midShapes ?? [];
    $resolvedTopShapes = $topShapes ?? [];
@endphp

<div {{ $attributes->merge(['class' => 'grid grid-cols-1 md-grid-cols-2 gap-md w-full']) }}>
    {{-- Middle Layer Configuration --}}
    <div class="bg-panel-sub border-panel border-rounded p-4 flex flex-col gap-sm">
        <span class="text-sm font-bold text-h border-b-panel pb-2">
            {{ lexicon('label_Insignia_MidLayerConfig', 'Middle Layer (Background / Trim)') }}
        </span>

        <div class="flex flex-col gap-xs">
            <label class="text-xs font-bold text-input-muted uppercase text-wider">
                {{ lexicon('label_Insignia_MidLayerMode', 'Layer Mode') }}
            </label>
            <select name="mid_layer_mode"
                    x-model="modals.{{ $modalKey }}.mid_layer_mode"
                    class="w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent">
                <option value="css">{{ lexicon('label_Insignia_ModeCss', 'CSS Shape / Modifier') }}</option>
                <option value="image">{{ lexicon('label_Insignia_ModeImage', 'Image Asset') }}</option>
                <option value="none">{{ lexicon('label_common_None', 'None') }}</option>
            </select>
        </div>

        <div x-show="modals.{{ $modalKey }}.mid_layer_mode === 'css'" class="flex flex-col gap-sm">
            <div class="flex flex-col gap-xs">
                <label class="text-xs font-bold text-input-muted uppercase text-wider">
                    {{ lexicon('label_Insignia_MidLayerShape', 'CSS Shape Modifier') }}
                </label>
                <select name="mid_layer_modifier"
                        x-model="modals.{{ $modalKey }}.mid_layer_modifier"
                        class="w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent">
                    <option value="">{{ lexicon('label_common_SelectOption', 'Select Shape...') }}</option>
                    @foreach($resolvedMidShapes as $shapeKey => $shapeLabel)
                        <option value="{{ $shapeKey }}">{{ $shapeLabel }}</option>
                    @endforeach
                </select>
            </div>

            <x-colour-picker name="mid_layer_hue"
                             :label="lexicon('label_Insignia_MidLayerHue', 'Layer Hue (8-Digit Hex)')"
                             :xModel="'modals.' . $modalKey . '.mid_layer_hue'" />
        </div>

        <div x-show="modals.{{ $modalKey }}.mid_layer_mode === 'image'" class="flex flex-col gap-xs">
            <label class="text-xs font-bold text-input-muted uppercase text-wider">
                {{ lexicon('label_Insignia_MidLayerAsset', 'Middle Layer Image') }}
            </label>
            <select name="mid_layer_asset"
                    x-model="modals.{{ $modalKey }}.mid_layer_asset"
                    class="w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent">
                <option value="">{{ lexicon('label_common_SelectImage', 'Select Image...') }}</option>
                <template x-for="img in modals.{{ $modalKey }}.available_images" :key="'mid_' + img">
                    <option :value="img" :selected="img === modals.{{ $modalKey }}.mid_layer_asset" x-text="img"></option>
                </template>
            </select>
        </div>
    </div>

    {{-- Top Layer Configuration --}}
    <div class="bg-panel-sub border-panel border-rounded p-4 flex flex-col gap-sm">
        <span class="text-sm font-bold text-h border-b-panel pb-2">
            {{ lexicon('label_Insignia_TopLayerConfig', 'Top Layer (Pips / Bars / Insignia)') }}
        </span>

        <div class="flex flex-col gap-xs">
            <label class="text-xs font-bold text-input-muted uppercase text-wider">
                {{ lexicon('label_Insignia_TopLayerMode', 'Layer Mode') }}
            </label>
            <select name="top_layer_mode"
                    x-model="modals.{{ $modalKey }}.top_layer_mode"
                    class="w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent">
                <option value="image">{{ lexicon('label_Insignia_ModeImage', 'Image Asset') }}</option>
                <option value="css">{{ lexicon('label_Insignia_ModeCss', 'CSS Shape / Modifier') }}</option>
                <option value="none">{{ lexicon('label_common_None', 'None') }}</option>
            </select>
        </div>

        <div x-show="modals.{{ $modalKey }}.top_layer_mode === 'image'" class="flex flex-col gap-xs">
            <label class="text-xs font-bold text-input-muted uppercase text-wider">
                {{ lexicon('label_Insignia_TopLayerAsset', 'Top Layer Image') }}
            </label>
            <select name="top_layer_asset"
                    x-model="modals.{{ $modalKey }}.top_layer_asset"
                    class="w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent">
                <option value="">{{ lexicon('label_common_SelectImage', 'Select Image...') }}</option>
                <template x-for="img in modals.{{ $modalKey }}.available_images" :key="'top_' + img">
                    <option :value="img" :selected="img === modals.{{ $modalKey }}.top_layer_asset" x-text="img"></option>
                </template>
            </select>
        </div>

        <div x-show="modals.{{ $modalKey }}.top_layer_mode === 'css'" class="flex flex-col gap-sm">
            <div class="flex flex-col gap-xs">
                <label class="text-xs font-bold text-input-muted uppercase text-wider">
                    {{ lexicon('label_Insignia_TopLayerShape', 'CSS Shape Modifier') }}
                </label>
                <select name="top_layer_modifier"
                        x-model="modals.{{ $modalKey }}.top_layer_modifier"
                        class="w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent">
                    <option value="">{{ lexicon('label_common_SelectOption', 'Select Shape...') }}</option>
                    @foreach($resolvedTopShapes as $shapeKey => $shapeLabel)
                        <option value="{{ $shapeKey }}">{{ $shapeLabel }}</option>
                    @endforeach
                </select>
            </div>

            <x-colour-picker name="top_layer_hue"
                             :label="lexicon('label_Insignia_TopLayerHue', 'Layer Hue (8-Digit Hex)')"
                             :xModel="'modals.' . $modalKey . '.top_layer_hue'" />
        </div>
    </div>
</div>