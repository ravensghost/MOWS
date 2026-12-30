{{-- resources/views/components/modal/folio.blade.php --}}
@props([
    'activeBooks' => null,
    'allCharacters' => [],
    'languageRatings' => [],
    'sexRatings' => [],
    'violenceRatings' => [],
    'backdropClass' => '',
])

@php
    $resolvedVolumes = $activeBooks ?? [];
    $resolvedActivePersonae = auth()->user()?->personae->where('persona_status', 'active') ?? [];
    $resolvedAllCharacters = $allCharacters ?? [];
    $autoSaveInterval = \App\Models\Configuration::where('configuration_token', 'draft_autosave_interval')->value('configuration_payload') ?: 30000;
@endphp

<div x-data="folioEdit"
     @ajax-success.window="closeModal()"
     class="relative">

    <div class="fixed inset-0 z-100 backdrop-bg backdrop-blur flex items-center justify-center p-4 {{ $backdropClass }}" x-cloak x-show="isOpen">
        <div {{ $attributes->merge(['class' => 'bg-panel-body border-panel border-rounded shadow-lg w-full max-w-4xl max-h-90vh flex flex-col overflow-hidden']) }}
             @click.outside="closeModal()">

            <div class="bg-panel-header text-h border-b-panel p-panel-header flex flex-row justify-between items-center gap-md">
                <div class="flex flex-row items-center gap-sm">
                    <i class="bi bi-journal-richtext text-accent" aria-hidden="true"></i>
                    <span class="text-lg font-bold text-h">{{ lexicon('public_label_Folio', 'Write Folio') }}</span>
                </div>
                <button type="button"
                        @click="closeModal()"
                        class="text-muted bg-transparent hover-text-h cursor-pointer border-none"
                        title="{{ lexicon('tooltip_common_CloseModal', 'Close Modal') }}"
                        aria-label="{{ lexicon('tooltip_common_CloseModal', 'Close Modal') }}">
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>

            <x-meta type="modal"
                    action="/folios"
                    method="POST"
                    footerClass="bg-panel-sub border-t-actions p-4 flex flex-row flex-wrap justify-between items-center gap-sm">
                <div x-data="autoSave({{ $autoSaveInterval }})" class="flex flex-col gap-md">
                    <div class="flex flex-col gap-md">
                        <span class="text-xs font-bold text-muted uppercase text-wider">{{ lexicon('label_Folio_PlacementAndCharacter', 'Placement & Persona') }}</span>

                        <div class="grid grid-cols-1 md-grid-cols-2 gap-md">
                            <x-metadata type="select"
                                        id="modal_volume_id"
                                        name="volume_id"
                                        :label="lexicon('label_Folio_TargetVolume', 'Target Volume')"
                                        :tooltip="lexicon('tooltip_Folio_TargetVolume', 'Select the volume this folio belongs to')"
                                        required>
                                <option value="">{{ lexicon('label_Folio_SelectVolume', '-- Select a Volume --') }}</option>
                                @foreach($resolvedVolumes as $volume)
                                    <option value="{{ $volume->id }}">
                                        {{ $volume->volume_title }} ({{ $volume->shelf->shelf_title ?? lexicon('label_Publication_LooseVolume', 'Loose') }})
                                    </option>
                                @endforeach
                            </x-metadata>

                            <x-metadata type="select"
                                        id="modal_active_persona_id"
                                        name="active_persona_id"
                                        :label="lexicon('label_Folio_PostingAs', 'Posting As')"
                                        :tooltip="lexicon('tooltip_Folio_PostingAs', 'Select the active persona authoring this folio')"
                                        required>
                                <option value="">{{ lexicon('label_Folio_SelectPersona', '-- Select Persona --') }}</option>
                                @foreach($resolvedActivePersonae as $persona)
                                    <option value="{{ $persona->id }}">{{ $persona->persona_name }}</option>
                                @endforeach
                            </x-metadata>
                        </div>

                        <div class="grid grid-cols-1 lg-grid-cols-4 gap-md">
                            <x-metadata type="select"
                                        id="modal_folio_mode"
                                        name="folio_mode"
                                        :label="lexicon('label_Folio_FolioMode', 'Folio Mode')"
                                        :tooltip="lexicon('tooltip_Folio_FolioMode', 'Choose whether this folio is a mission entry or personal log')"
                                        required>
                                <option value="mission">{{ lexicon('label_Folio_ModeMission', 'Mission') }}</option>
                                <option value="personal_log">{{ lexicon('label_Folio_ModePersonalLog', 'Personal Log') }}</option>
                            </x-metadata>

                            <x-metadata type="number"
                                        id="modal_ic_day"
                                        name="ic_day"
                                        :label="lexicon('label_Folio_InUniverseDay', 'In-Universe Day')"
                                        :tooltip="lexicon('tooltip_Folio_InUniverseDay', 'Enter the in-universe mission day')"
                                        required />

                            <x-metadata type="text"
                                        id="modal_ic_time"
                                        name="ic_time"
                                        :label="lexicon('label_Folio_InUniverseTime', 'In-Universe Time')"
                                        :tooltip="lexicon('tooltip_Folio_InUniverseTime', 'Enter the in-universe scene time')"
                                        required />

                            <x-metadata type="select"
                                        id="modal_character_ids"
                                        name="character_ids[]"
                                        :label="lexicon('label_Folio_PersonaePresent', 'Personae Present')"
                                        :tooltip="lexicon('tooltip_Folio_PersonaePresent', 'Select or type NPCs and co-writers participating in this scene')"
                                        multiple
                                        x-init="window.Select && window.Select.init($el, { create: true, plugins: ['remove_button'] })">
                                @foreach($resolvedAllCharacters as $char)
                                    <option value="{{ $char->id }}">{{ $char->persona_name }}</option>
                                @endforeach
                            </x-metadata>
                        </div>

                        <x-metadata type="text"
                                    id="modal_scene_location"
                                    name="scene_location"
                                    :label="lexicon('label_Folio_SceneLocation', 'Scene Location')"
                                    :tooltip="lexicon('tooltip_Folio_SceneLocation', 'Specify the deck, compartment, or location of this scene')"
                                    required />
                    </div>

                    <div class="flex flex-col gap-md pt-2 border-t-actions">
                        <span class="text-xs font-bold text-muted uppercase text-wider">{{ lexicon('label_Folio_ContentAndTiers', 'Folio Content & Content Tiers') }}</span>

                        <x-badge type="ai-rating"
                                 :languageRatings="$languageRatings"
                                 :sexRatings="$sexRatings"
                                 :violenceRatings="$violenceRatings" />

                        <div class="flex flex-col gap-xs">
                            <label class="text-xs font-bold text-input-muted uppercase text-wider">{{ lexicon('label_Folio_StoryText', 'Story Text') }}</label>
                            <div class="bg-panel-body border-panel border-rounded shadow-panel overflow-hidden flex flex-col" x-data="tiptapHelper(@js($folio->folio_text ?? ''))">
                                <x-tt-tb name="folio_text" />
                            </div>
                        </div>
                    </div>
                </div>

                <x-slot:bottom>
                    <x-metadata type="select"
                                id="modal_folio_status"
                                name="folio_status"
                                :label="lexicon('label_Folio_PublishingStatus', 'Publishing Status')"
                                :tooltip="lexicon('tooltip_Folio_PublishingStatus', 'Save as a private draft or publish immediately to the volume')">
                        <option value="draft">{{ lexicon('label_Folio_StatusDraft', 'Save as Draft') }}</option>
                        <option value="published">{{ lexicon('label_Folio_StatusPublished', 'Publish Immediately') }}</option>
                    </x-metadata>

                    <x-button type="submit"
                              variant="primary"
                              :tooltip="lexicon('tooltip_Folio_SaveFolio', 'Save this folio')">
                        {{ lexicon('btn_Folio_SaveFolio', 'Save Folio') }}
                    </x-button>
                </x-slot:bottom>
            </x-meta>
        </div>
    </div>
</div>