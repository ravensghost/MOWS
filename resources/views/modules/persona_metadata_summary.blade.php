{{-- resources/views/modules/persona_metadata_summary.blade.php --}}
{{-- @ModuleManifest({ "name": "Persona Metadata Summary", "description": "Displays in-character persona identity, insignia, division, assignment, physical vitals, and psychological profile.", "icon": "bi-person-badge", "fields": { "title": { "type": "text", "label": "Module Title", "default": "Persona Metadata Summary" } } }) --}}
@php
    $rawOptions = $moduleSettings
        ?? $module?->pivot?->book_config
        ?? $module?->pivot?->instance_options
        ?? $widget?->pivot?->instance_options
        ?? [];
    $options = is_string($rawOptions) ? (json_decode($rawOptions, true) ?: []) : (is_array($rawOptions) ? $rawOptions : []);

    $rawTitle = trim((string) ($options['title'] ?? ''));
    $title = $rawTitle !== '' ? $rawTitle : lexicon('label_PersonaSummary_DefaultTitle', 'Persona Metadata Summary');

    $targetPersona = $persona ?? $character ?? null;
    $petition = null;

    if ($targetPersona) {
        if ($targetPersona->relationLoaded('candidatePetition')) {
            $petition = $targetPersona->candidatePetition;
        } else {
            $petition = \App\Models\CandidatePetition::with('entries')
                ->where('persona_id', $targetPersona->id)
                ->first();
        }
    }

    $divisionTitle = $targetPersona?->assignment?->division?->division_title ?? null;
    $divisionColour = trim((string) ($targetPersona?->assignment?->division?->division_base_colour ?? ''));
    $divisionStyle = $divisionColour !== ''
        ? "--division-colour: {$divisionColour}; --section-color: {$divisionColour};"
        : null;

    $entriesCollection = collect();
    if ($petition) {
        if ($petition->relationLoaded('entries')) {
            $entriesCollection = $petition->entries;
        } elseif ($petition->relationLoaded('answers')) {
            $entriesCollection = $petition->answers;
        } else {
            $entriesCollection = $petition->entries()->get();
        }
    }

    $metadataMap = \App\Models\Metadata::all()->keyBy('id');

    $entriesByKey = $entriesCollection->keyBy(function ($item) use ($metadataMap) {
        $meta = ($item->relationLoaded('metadata') ? $item->metadata : null)
            ?? $metadataMap->get($item->metadata_id);

        $fieldName = $meta->metadata_title ?? $meta->metadata_label ?? $meta->metadata_key ?? '';
        return strtolower(trim((string) $fieldName));
    });

    $getEntryValue = function ($names) use ($entriesByKey) {
        foreach ((array) $names as $name) {
            $key = strtolower(trim((string) $name));
            if ($entriesByKey->has($key)) {
                $entry = $entriesByKey[$key];
                $val = $entry->petition_answer ?? null;
                if (filled($val)) {
                    return $val;
                }
            }
        }
        return null;
    };

    $notSpecified = lexicon('label_common_NotSpecified', 'Not Specified');
    $noData = lexicon('msg_common_NoData', 'No information provided.');

    $personaName = $targetPersona?->persona_name ?? $petition?->proposed_persona_name ?? $getEntryValue(['Persona Name', 'Character Name']) ?? $notSpecified;
    $insigniaName = $targetPersona?->insignia?->insignia_title ?? lexicon('label_Demographics_Unranked', 'Unranked');
    $assignmentName = $targetPersona?->assignment?->assignment_title ?? lexicon('label_Demographics_Unassigned', 'Unassigned');

    $species = $getEntryValue(['Species / Heritage', 'Species', 'Heritage']) ?? $notSpecified;
    $age = $getEntryValue(['Age']) ?? $notSpecified;
    $gender = $getEntryValue(['Gender']) ?? $notSpecified;
    $origin = $getEntryValue(['Place of Origin', 'Origin']) ?? $notSpecified;
    $height = $getEntryValue(['Height & Build', 'Height']) ?? $notSpecified;
    $appearance = $getEntryValue(['Hair & Eye Colour', 'Hair & Eyes']) ?? $notSpecified;

    $personality = $getEntryValue(['Personality & Traits', 'Personality', 'Traits']) ?? $noData;
    $strengths = $getEntryValue(['Strengths & Weaknesses', 'Strengths', 'Weaknesses']) ?? $noData;
    $hobbies = $getEntryValue(['Interests & Hobbies', 'Interests', 'Hobbies']) ?? $noData;

    $profileTabs = [
        'personality' => lexicon('label_Personality_TabTraits', 'Personality & Traits'),
        'strengths' => lexicon('label_Personality_TabStrengths', 'Strengths & Weaknesses'),
        'hobbies' => lexicon('label_Personality_TabHobbies', 'Interests & Hobbies'),
    ];
@endphp

<x-tab type="accordion"
       :title="$title"
       icon="bi-person-badge"
       :open="true"
       :style="$divisionStyle"
       :class="$divisionColour !== '' ? 'border-divisions' : ''"
       :headerClass="$divisionColour !== '' ? 'border-l-divisions' : ''">
    {{-- Primary In-Character Identity Banner (Persona Name, Division, Insignia, Assignment) --}}
    <div class="bg-panel-sub border-panel border-rounded p-4 flex flex-row flex-wrap justify-between items-center gap-md {{ $divisionColour !== '' ? 'border-l-divisions' : '' }}">
        <div class="flex flex-col gap-xs">
            <span class="text-xs font-bold text-input-muted uppercase text-wider">{{ lexicon('label_Demographics_PersonaName', 'Persona Name') }}</span>
            <span class="text-lg font-bold text-accent">{{ $personaName }}</span>
        </div>

        <div class="flex flex-row flex-wrap gap-md items-center">
            @if($divisionTitle)
                <div class="flex flex-col gap-xs">
                    <span class="text-xs font-bold text-input-muted uppercase text-wider">{{ lexicon('label_assignments_Division', 'Division') }}</span>
                    <span class="text-sm font-bold text-p">{{ $divisionTitle }}</span>
                </div>
            @endif

            <div class="flex flex-col gap-xs">
                <span class="text-xs font-bold text-input-muted uppercase text-wider">{{ lexicon('label_Demographics_Rank', 'Insignia') }}</span>
                <span class="text-sm font-bold text-p"
                      x-tooltip="'{{ addslashes(lexicon('tooltip_common_PersonaRank', 'Assigned Insignia')) }}'"
                      title="{{ lexicon('tooltip_common_PersonaRank', 'Assigned Insignia') }}">{{ $insigniaName }}</span>
            </div>

            <div class="flex flex-col gap-xs">
                <span class="text-xs font-bold text-input-muted uppercase text-wider">{{ lexicon('label_Demographics_Position', 'Assignment') }}</span>
                <span class="text-sm font-bold text-p"
                      x-tooltip="'{{ addslashes(lexicon('tooltip_Demographics_DutyPosition', 'Assigned position')) }}'"
                      title="{{ lexicon('tooltip_Demographics_DutyPosition', 'Assigned position') }}">{{ $assignmentName }}</span>
            </div>
        </div>
    </div>

    {{-- Physical Vitals Grid --}}
    <div class="grid grid-cols-1 md-grid-cols-2 lg-grid-cols-3 gap-md w-full">
        <x-tab type="sub" :title="lexicon('label_Demographics_Species', 'Species / Heritage')">
            <span class="text-sm font-bold text-p">{{ $species }}</span>
        </x-tab>

        <x-tab type="sub" :title="lexicon('label_Demographics_Age', 'Age')">
            <span class="text-sm font-bold text-p">{{ $age }}</span>
        </x-tab>

        <x-tab type="sub" :title="lexicon('label_Demographics_Gender', 'Gender')">
            <span class="text-sm font-bold text-p">{{ $gender }}</span>
        </x-tab>

        <x-tab type="sub" :title="lexicon('label_Demographics_Origin', 'Place of Origin')">
            <span class="text-sm font-bold text-p">{{ $origin }}</span>
        </x-tab>

        <x-tab type="sub" :title="lexicon('label_Demographics_HeightBuild', 'Height & Build')">
            <span class="text-sm font-bold text-p">{{ $height }}</span>
        </x-tab>

        <x-tab type="sub" :title="lexicon('label_Demographics_HairEyeColour', 'Hair & Eye Colour')">
            <span class="text-sm font-bold text-p">{{ $appearance }}</span>
        </x-tab>
    </div>

    {{-- Psychological Profile Tabs --}}
    <x-tab type="tabs"
           activeTab="personality"
           :tabs="$profileTabs">
        <div x-show="activeTab === 'personality'" class="flex flex-col gap-xs">
            <span class="text-xs font-bold text-input-muted uppercase text-wider">{{ lexicon('label_Personality_TraitsHeading', 'Personality & Behavioural Traits') }}</span>
            <div class="p-4 bg-panel-sub border-panel border-rounded text-sm text-p leading-relaxed whitespace-pre-line">
                {!! nl2br(e($personality)) !!}
            </div>
        </div>

        <div x-cloak x-show="activeTab === 'strengths'" class="flex flex-col gap-xs">
            <span class="text-xs font-bold text-input-muted uppercase text-wider">{{ lexicon('label_Personality_StrengthsHeading', 'Strengths & Weaknesses') }}</span>
            <div class="p-4 bg-panel-sub border-panel border-rounded text-sm text-p leading-relaxed whitespace-pre-line">
                {!! nl2br(e($strengths)) !!}
            </div>
        </div>

        <div x-cloak x-show="activeTab === 'hobbies'" class="flex flex-col gap-xs">
            <span class="text-xs font-bold text-input-muted uppercase text-wider">{{ lexicon('label_Personality_HobbiesHeading', 'Interests, Hobbies & Recreations') }}</span>
            <div class="p-4 bg-panel-sub border-panel border-rounded text-sm text-p leading-relaxed whitespace-pre-line">
                {!! nl2br(e($hobbies)) !!}
            </div>
        </div>
    </x-tab>
</x-tab>