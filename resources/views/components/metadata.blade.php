{{-- resources/views/components/metadata.blade.php --}}
@props([
    'type' => null,
    'inputType' => null,
    'name' => '',
    'label' => '',
    'id' => null,
    'value' => '',
    'placeholder' => '',
    'required' => false,
    'autocomplete' => '',
    'prefix' => null,
    'tooltip' => '',
    'xModel' => null,
    'bare' => false,
    'detailedLabels' => false,
    'modalKey' => 'insignia',
    'midShapes' => null,
    'topShapes' => null,
    'field' => null,
    'inUniverseDate' => null,
    'mappedRealDate' => null,
])

@php
    if ($field !== null) {
        $resolvedType = 'dynamic';
    } elseif ($midShapes !== null || $topShapes !== null || in_array($type, ['layer', 'insignia', 'insignia-layer'], true)) {
        $resolvedType = 'layer';
    } elseif ($type === 'context' || $type === 'context-select' || ($type === null && ($name === 'display_target' || $detailedLabels))) {
        $resolvedType = 'context-select';
    } else {
        $resolvedType = $type ?? ($inputType ?? 'text');
        if (in_array($resolvedType, ['input', 'form-input'], true)) {
            $resolvedType = $inputType ?? 'text';
        }
    }

    $inputId = $id ?? ($name ?: null);
    $resolvedLabel = $label ?: ($resolvedType === 'context-select' && !$bare ? lexicon('label_ChronologicalRegisters_IcOoc', 'Display Target (IC/OOC)') : '');
    $resolvedTooltip = $tooltip ?: ($resolvedType === 'context-select' ? lexicon('tooltip_ChronologicalRegisters_SelectTargetScope', 'Select display target scope') : '');
@endphp

<div class="{{ $resolvedType === 'checkbox' ? 'flex flex-row items-center gap-sm' : ($bare ? 'inline-block' : 'flex flex-col gap-xs w-full') }}">
    @if($resolvedLabel && !in_array($resolvedType, ['checkbox', 'hidden', 'layer', 'dynamic', 'readonly'], true) && !$bare)
        <label @if($inputId) for="{{ $inputId }}" @endif class="text-xs font-bold text-input-muted uppercase text-wider flex flex-row items-center gap-xs">
            <span>{{ $resolvedLabel }}</span>
            @if($required)
                <span class="text-required">*</span>
            @endif
        </label>
    @endif

    @switch($resolvedType)
        @case('select')
            <x-metadata.select
                :input-id="$inputId"
                :name="$name"
                :x-model="$xModel"
                :required="$required"
                :tooltip="$resolvedTooltip"
                {{ $attributes }}>
                {{ $slot }}
            </x-metadata.select>
            @break

        @case('context-select')
            <x-metadata.context-select
                :input-id="$inputId"
                :name="$name"
                :value="$value"
                :x-model="$xModel"
                :required="$required"
                :bare="$bare"
                :detailed-labels="$detailedLabels"
                :tooltip="$resolvedTooltip"
                {{ $attributes }}>
                {{ $slot }}
            </x-metadata.context-select>
            @break

        @case('textarea')
            <x-metadata.textarea
                :input-id="$inputId"
                :name="$name"
                :value="$value"
                :placeholder="$placeholder"
                :x-model="$xModel"
                :required="$required"
                :tooltip="$resolvedTooltip"
                {{ $attributes }}>
                {{ $slot }}
            </x-metadata.textarea>
            @break

        @case('checkbox')
            <x-metadata.checkbox
                :input-id="$inputId"
                :name="$name"
                :value="$value"
                :label="$resolvedLabel"
                :x-model="$xModel"
                :required="$required"
                :tooltip="$resolvedTooltip"
                {{ $attributes }} />
            @break

        @case('file')
            <x-metadata.file
                :input-id="$inputId"
                :name="$name"
                :required="$required"
                :tooltip="$resolvedTooltip"
                {{ $attributes }} />
            @break

        @case('chronological')
            <x-metadata.chronological
                :input-id="$inputId"
                :name="$name"
                :value="$value"
                :placeholder="$placeholder"
                :x-model="$xModel"
                :required="$required"
                :tooltip="$resolvedTooltip"
                :in-universe-date="$inUniverseDate"
                :mapped-real-date="$mappedRealDate"
                {{ $attributes }} />
            @break

        @case('layer')
            <x-metadata.layer
                :modal-key="$modalKey"
                :mid-shapes="$midShapes"
                :top-shapes="$topShapes"
                {{ $attributes }} />
            @break

        @case('dynamic')
            <x-metadata.dynamic
                :field="$field"
                :value="$value"
                {{ $attributes }} />
            @break

        @case('readonly')
            <x-metadata.readonly
                :label="$resolvedLabel"
                :value="$value"
                :tooltip="$resolvedTooltip"
                {{ $attributes }}>
                {{ $slot }}
            </x-metadata.readonly>
            @break

        @case('tags')
            <x-metadata.tags
                :input-id="$inputId"
                :name="$name"
                :value="$value"
                :placeholder="$placeholder"
                :x-model="$xModel"
                :required="$required"
                :tooltip="$resolvedTooltip"
                {{ $attributes }} />
            @break

        @case('range')
            <x-metadata.range
                :input-id="$inputId"
                :name="$name"
                :value="$value"
                :x-model="$xModel"
                :tooltip="$resolvedTooltip"
                {{ $attributes }} />
            @break

        @case('hidden')
            <x-metadata.hidden
                :input-id="$inputId"
                :name="$name"
                :value="$value"
                :x-model="$xModel"
                {{ $attributes }} />
            @break

        @default
            @php
                $packMetadataView = null;
                foreach (app(\App\Services\PackBridgeService::class)->getProviders('ComponentViewProvider') as $provider) {
                    if (method_exists($provider, 'resolveComponentView')) {
                        $candidate = $provider->resolveComponentView('metadata', (string) $resolvedType);
                        if (is_string($candidate) && $candidate !== '' && view()->exists($candidate)) {
                            $packMetadataView = $candidate;
                            break;
                        }
                    }
                }
            @endphp
            @if($packMetadataView)
                @include($packMetadataView, ['inputId' => $inputId, 'name' => $name, 'value' => $value, 'label' => $resolvedLabel, 'xModel' => $xModel, 'required' => $required, 'tooltip' => $resolvedTooltip, 'attributes' => $attributes, 'slot' => $slot])
            @else
                <x-metadata.text
                    :type="$resolvedType"
                    :input-id="$inputId"
                    :name="$name"
                    :value="$value"
                    :placeholder="$placeholder"
                    :prefix="$prefix"
                    :x-model="$xModel"
                    :required="$required"
                    :autocomplete="$autocomplete"
                    :tooltip="$resolvedTooltip"
                    {{ $attributes }} />
            @endif
    @endswitch
</div>