{{-- resources/views/modules/persona_chronological_register.blade.php --}}
{{-- @ModuleManifest({ "name": "Persona Chronological Register", "description": "Displays the chronological service register, career milestones, promotions, transfers, and honours for this persona.", "icon": "bi-clock-history", "fields": { "title": { "type": "text", "label": "Module Title", "default": "Chronological Register" }, "scope_target": { "type": "dropdown", "label": "Scope Target Filter", "options": {"": "All Targets", "IC": "IC Only", "OOC": "OOC Only", "BOTH": "Both"}, "default": "" }, "event_types": { "type": "text", "label": "Event Modes (comma-separated, leave blank for all)", "default": "" }, "limit": { "type": "number", "label": "Number of Records to Show", "default": "15" } } }) --}}
@php
    $rawOptions = $moduleSettings
        ?? $module?->pivot?->book_config
        ?? $module?->pivot?->instance_options
        ?? $widget?->pivot?->instance_options
        ?? [];
    $options = is_string($rawOptions) ? (json_decode($rawOptions, true) ?: []) : (is_array($rawOptions) ? $rawOptions : []);

    $rawTitle = trim((string) ($options['title'] ?? ''));
    $title = $rawTitle !== '' ? $rawTitle : lexicon('label_PersonaRegister_DefaultTitle', 'Chronological Register');
    $scopeTarget = trim((string) ($options['scope_target'] ?? $options['display_target'] ?? ''));
    $eventTypesRaw = trim((string) ($options['event_types'] ?? ''));
    $limit = max(1, (int) trim((string) ($options['limit'] ?? '15')));

    $types = $eventTypesRaw !== ''
        ? array_values(array_filter(array_map('trim', explode(',', $eventTypesRaw))))
        : [];

    $targetPersona = $persona ?? $character ?? null;
    $divisionColour = trim((string) ($targetPersona?->assignment?->division?->division_base_colour ?? ''));
    $divisionStyle = $divisionColour !== ''
        ? "--division-colour: {$divisionColour}; --section-color: {$divisionColour};"
        : null;
    $registerEntries = collect();

    if ($targetPersona) {
        if ($targetPersona->relationLoaded('chronologicalRegisters')) {
            $collection = $targetPersona->chronologicalRegisters;
        } elseif ($targetPersona->relationLoaded('serviceRecords')) {
            $collection = $targetPersona->serviceRecords;
        } elseif (method_exists($targetPersona, 'chronologicalRegisters')) {
            $collection = $targetPersona->chronologicalRegisters()
                ->with(['distinction', 'authorisingUser'])
                ->latest()
                ->get();
        } else {
            $collection = collect();
        }

        if ($scopeTarget !== '') {
            $collection = $collection->where('scope_target', $scopeTarget);
        }

        if (! empty($types)) {
            $collection = $collection->whereIn('register_event_mode', $types);
        }

        $registerEntries = $collection
            ->sortByDesc('created_at')
            ->take($limit)
            ->values();
    }
@endphp

<x-tab type="accordion"
       :title="$title"
       icon="bi-clock-history"
       :style="$divisionStyle"
       :class="$divisionColour !== '' ? 'border-divisions' : ''"
       :headerClass="$divisionColour !== '' ? 'border-l-divisions' : ''"
       :open="true">
    @if($registerEntries->isNotEmpty())
        <div class="flex flex-col gap-sm">
            @foreach($registerEntries as $entry)
                @php
                    $entryTitle = optional($entry->distinction)->distinction_title
                        ?? (! empty($entry->register_event_mode)
                            ? \Illuminate\Support\Str::title(str_replace('_', ' ', (string) $entry->register_event_mode))
                            : lexicon('label_PersonaRegister_Entry', 'Register Entry'));
                    $entryDetails = (string) ($entry->chronicle_text ?? '');
                    $isRevoked = \Illuminate\Support\Str::startsWith($entryDetails, 'REVOKED:');
                    $entryDate = $entry->created_at ?? null;
                    $formattedDate = $entryDate
                        ? (function_exists('world_date')
                            ? world_date($entryDate)
                            : ($entryDate instanceof \Carbon\CarbonInterface ? $entryDate->format('d M Y') : (string) $entryDate))
                        : null;
                    $authoriserName = $entry->authorisingUser->user_handle
                        ?? $entry->authorisingUser->name
                        ?? $entry->issuer->user_handle
                        ?? $entry->issuer->name
                        ?? null;
                @endphp

                <x-tab type="sub"
                       :title="$entryTitle"
                       icon="bi-journal-check">
                    <x-slot:top>
                        @if($isRevoked)
                            <x-badge type="pill"
                                     variant="danger"
                                     :tooltip="lexicon('tooltip_ChronologicalRegisters_Revoked', 'This record has been revoked')">
                                {{ lexicon('label_ChronologicalRegisters_Revoked', 'Revoked') }}
                            </x-badge>
                        @endif

                        @if($formattedDate)
                            <span class="text-xs text-muted whitespace-nowrap">{{ $formattedDate }}</span>
                        @endif
                    </x-slot:top>

                    @if(filled($entryDetails))
                        <p class="text-xs text-p whitespace-pre-wrap m-0">{{ $entryDetails }}</p>
                    @endif

                    @if($authoriserName)
                        <span class="text-xs text-muted block">
                            {{ lexicon('label_ChronologicalRegisters_AuthorisedBy', 'Authorised by:') }} {{ $authoriserName }}
                        </span>
                    @endif
                </x-tab>
            @endforeach
        </div>
    @else
        <div class="bg-panel-sub border-dashed-panel border-rounded p-panel-body text-center flex flex-col items-center justify-center gap-xs">
            <i class="bi bi-clock-history text-2xl text-muted" aria-hidden="true"></i>
            <span class="text-sm text-muted font-italic">{{ lexicon('msg_PersonaRegister_NoEntries', 'No chronological register entries recorded for this persona.') }}</span>
        </div>
    @endif
</x-tab>