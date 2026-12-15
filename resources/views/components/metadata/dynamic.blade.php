{{-- resources/views/components/metadata/dynamic.blade.php --}}
@props([
    'field' => null,
    'value' => '',
])

@php
    $fieldTermName = \Illuminate\Support\Str::studly($field->metadata_title);
    $dynamicLabel = lexicon('label_FormsHub_' . $fieldTermName, $field->metadata_title);
    $fieldInputKey = "field_{$field->id}";
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-col gap-xs w-full']) }}>
    <label for="{{ $fieldInputKey }}" class="text-xs font-bold text-input-muted uppercase text-wider flex flex-row items-center gap-xs">
        <span>{{ $dynamicLabel }}</span>
        @if($field->is_required)
            <span class="text-required">*</span>
        @endif
    </label>

    @if($field->metadata_mode === 'text')
        <input id="{{ $fieldInputKey }}"
               name="{{ $fieldInputKey }}"
               type="text"
               class="w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent"
               {{ $field->is_required ? 'required' : '' }}>
    @elseif($field->metadata_mode === 'textarea')
        <textarea id="{{ $fieldInputKey }}"
                  name="{{ $fieldInputKey }}"
                  rows="3"
                  class="w-full p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent min-h-48"
                  x-init="window.Autosize && window.Autosize.init($el)"
                  {{ $field->is_required ? 'required' : '' }}></textarea>
    @elseif($field->metadata_mode === 'richtext')
        <div class="bg-panel-body border-panel border-rounded flex flex-col overflow-hidden"
             x-data="tiptapHelper(@js($value ?? ''))"
             @tiptap-update="$refs.hiddenInput.value = $event.detail">
            <x-tt-tb :name="$fieldInputKey" />
            <input type="hidden"
                   x-ref="hiddenInput"
                   name="{{ $fieldInputKey }}"
                   value="{{ $value ?? '' }}"
                   {{ $field->is_required ? 'required' : '' }}>
        </div>
    @elseif($field->metadata_mode === 'dropdown')
        @php
            $rawPayloads = is_array($field->metadata_payloads) ? $field->metadata_payloads : json_decode($field->metadata_payloads ?? '[]', true);
            if (!is_array($rawPayloads)) {
                $rawPayloads = explode(',', trim((string) ($field->metadata_payloads ?? ''), '"'));
            }
            if (count($rawPayloads) === 1 && str_contains((string) $rawPayloads[0], ',')) {
                $rawPayloads = explode(',', (string) $rawPayloads[0]);
            }
        @endphp
        <select id="{{ $fieldInputKey }}"
                name="{{ $fieldInputKey }}"
                class="w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent"
                x-init="window.Select && window.Select.init($el)"
                {{ $field->is_required ? 'required' : '' }}>
            <option value="">{{ lexicon('label_common_SelectAnOption', '-- Select an Option --') }}</option>
            @foreach($rawPayloads as $payloadItem)
                @if(trim((string) $payloadItem) !== '')
                    <option value="{{ trim((string) $payloadItem) }}">{{ trim((string) $payloadItem) }}</option>
                @endif
            @endforeach
        </select>
    @elseif($field->metadata_mode === 'service_record')
        @php
            $allGroups = \App\Models\ChronologicalRegister::eventTypeGroups();
            $configuredGroups = is_array($field->metadata_payloads)
                ? $field->metadata_payloads
                : (json_decode((string) ($field->metadata_payloads ?? '[]'), true) ?: []);
            if (is_string($configuredGroups)) {
                $configuredGroups = json_decode($configuredGroups, true) ?: [];
            }
            $activeGroups = [];
            if (is_array($configuredGroups)) {
                foreach ($configuredGroups as $grpKey) {
                    if (is_string($grpKey) && isset($allGroups[$grpKey])) {
                        $activeGroups[$grpKey] = $allGroups[$grpKey];
                    }
                }
            }
            if (empty($activeGroups)) {
                $activeGroups = $allGroups;
            }
            $firstEventCategory = 'background';
            foreach ($activeGroups as $grpData) {
                $categories = $grpData['types'] ?? [];
                if (!empty($categories) && is_array($categories)) {
                    $firstEventCategory = (string) array_key_first($categories);
                    break;
                }
            }
        @endphp
        <div x-data="{ entries: [{ era: '', register_event_mode: '{{ $firstEventCategory }}', chronicle_text: '' }] }" class="flex flex-col gap-md">
            <template x-for="(entry, idx) in entries" :key="idx">
                <div class="grid grid-cols-1 lg-grid-cols-3 gap-md items-end bg-panel-sub border-panel border-rounded p-3">
                    <div class="flex flex-col gap-xs">
                        <label class="text-xs font-bold text-input-muted uppercase text-wider">{{ lexicon('label_ChronologicalRegisters_EraDate', 'Era / Year') }}</label>
                        <input type="text"
                               :name="'{{ $fieldInputKey }}[' + idx + '][era]'"
                               x-model="entry.era"
                               class="w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent"
                               placeholder="{{ lexicon('label_ChronologicalRegisters_EraPlaceholder', 'e.g., 2380') }}">
                    </div>
                    <div class="flex flex-col gap-xs">
                        <label class="text-xs font-bold text-input-muted uppercase text-wider">{{ lexicon('label_ChronologicalRegisters_EventType', 'Event Type') }}</label>
                        <select :name="'{{ $fieldInputKey }}[' + idx + '][register_event_mode]'"
                                x-model="entry.register_event_mode"
                                class="w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent">
                            @foreach($activeGroups as $grpKey => $groupData)
                                @php
                                    $groupLabel = is_array($groupData) && isset($groupData['label'])
                                        ? $groupData['label']
                                        : ucfirst((string) $grpKey);
                                    $events = is_array($groupData) && isset($groupData['types'])
                                        ? $groupData['types']
                                        : (is_array($groupData) ? $groupData : []);
                                @endphp
                                <optgroup label="{{ $groupLabel }}">
                                    @foreach($events as $eventKey => $eventLabel)
                                        @if(is_string($eventLabel))
                                            <option value="{{ $eventKey }}">{{ $eventLabel }}</option>
                                        @endif
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex flex-col gap-xs">
                        <label class="text-xs font-bold text-input-muted uppercase text-wider">{{ lexicon('label_common_Description', 'Description') }}</label>
                        <div class="flex flex-row flex-nowrap gap-sm items-center">
                            <input type="text"
                                   :name="'{{ $fieldInputKey }}[' + idx + '][chronicle_text]'"
                                   x-model="entry.chronicle_text"
                                   class="w-full h-input p-input bg-input text-input border-input border-rounded text-sm transition-colors hover-border-accent flex-grow">
                            <x-button type="button"
                                      variant="danger"
                                      size="sm"
                                      icon="bi-trash"
                                      x-show="entries.length > 1"
                                      @click="entries.splice(idx, 1)"
                                      :tooltip="lexicon('tooltip_ChronologicalRegisters_RemoveTimelineEntry', 'Remove this timeline entry')" />
                        </div>
                    </div>
                </div>
            </template>
            <div>
                <x-button type="button"
                          variant="secondary"
                          size="sm"
                          icon="bi-plus-lg"
                          @click="entries.push({ era: '', register_event_mode: '{{ $firstEventCategory }}', chronicle_text: '' })"
                          :tooltip="lexicon('tooltip_ChronologicalRegisters_AddTimelineEntry', 'Add another service record timeline entry')">
                    {{ lexicon('btn_ChronologicalRegisters_AddTimelineEntry', 'Add Timeline Entry') }}
                </x-button>
            </div>
        </div>
    @endif
</div>