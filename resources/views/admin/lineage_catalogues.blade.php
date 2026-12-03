{{-- resources/views/admin/lineage_catalogues.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('admin_label_LineageCatalogues', 'Lineage Catalogues'))

@section('content')
<div x-data="lineageCatalogueManager()"
     @ajax-success.window="refreshDOM()"
     class="w-full flex flex-col gap-md">

    <x-page-header :title="lexicon('admin_label_LineageCatalogues', 'Lineage Catalogues')"
                   :subtitle="lexicon('subtitle_Lineage_Manager', 'Manage playable species, heritages, and Portrait Forge visual traits.')"
                   icon="bi-people-fill" />

    <x-grid-wrapper :book="$systemBook">
        <x-slot:content>
            <x-tab type="accordion"
                   :title="lexicon('label_Lineage_CatalogueList', 'Registered Lineages')"
                   icon="bi-diagram-2"
                   :open="true">

                <x-slot:top>
                    <x-button type="button"
                              variant="primary"
                              size="sm"
                              icon="bi-plus-lg"
                              :tooltip="lexicon('tooltip_Lineage_Create', 'Create a new lineage catalogue entry')"
                              @click="openModal('create')">
                        {{ lexicon('btn_Lineage_Create', 'Add Lineage') }}
                    </x-button>
                </x-slot:top>

                {{-- Instant Search Bar --}}
                <div class="bg-panel-sub border-panel border-rounded p-3">
                    <x-metadata type="search"
                                name="lineage_search"
                                xModel="searchQuery"
                                :placeholder="lexicon('placeholder_Lineage_Search', 'Search lineages by title or synopsis...')"
                                :tooltip="lexicon('tooltip_Lineage_Search', 'Filter registered lineage catalogue entries')" />
                </div>

                {{-- Lineages Table --}}
                <div x-ref="lineageTableWrapper" class="w-full">
                    @php
                        $headers = [
                            lexicon('label_Lineage_Title', 'Lineage'),
                            lexicon('label_Lineage_SkinTint', 'Default Tint'),
                            lexicon('label_Lineage_Playable', 'Playable'),
                            lexicon('label_common_Visibility', 'Visibility'),
                            lexicon('label_common_Actions', 'Actions'),
                        ];
                    @endphp

                    <x-table type="admin" :headers="$headers">
                        @forelse($lineages as $lineage)
                            <tr class="border-b-table-row hover-bg-panel-hover transition-colors"
                                data-search-item
                                data-id="{{ $lineage->id }}"
                                data-title="{{ $lineage->lineage_title }}"
                                data-synopsis="{{ $lineage->lineage_synopsis ?? '' }}"
                                x-show="isVisibleItem('{{ $lineage->id }}')">

                                <td class="p-4">
                                    <span class="block font-bold text-h">{{ $lineage->lineage_title }}</span>
                                    @if(!empty($lineage->lineage_synopsis))
                                        <span class="block text-xs text-muted">{{ \Illuminate\Support\Str::limit($lineage->lineage_synopsis, 120) }}</span>
                                    @endif
                                </td>

                                <td class="p-4">
                                    <span class="font-mono text-xs text-p">
                                        {{ $lineage->default_skin_tint_hex ?: '#FFFFFF00' }}
                                    </span>
                                </td>

                                <td class="p-4">
                                    @if($lineage->is_playable)
                                        <x-badge type="pill"
                                                 variant="success"
                                                 :tooltip="lexicon('tooltip_Lineage_PlayableYes', 'Available to candidates on petitions')">
                                            {{ lexicon('label_common_Yes', 'Yes') }}
                                        </x-badge>
                                    @else
                                        <x-badge type="pill"
                                                 variant="muted"
                                                 :tooltip="lexicon('tooltip_Lineage_PlayableNo', 'Restricted to staff / NPC use')">
                                            {{ lexicon('label_common_No', 'No') }}
                                        </x-badge>
                                    @endif
                                </td>

                                <td class="p-4">
                                    @if($lineage->is_visible)
                                        <x-badge type="pill"
                                                 variant="primary"
                                                 :tooltip="lexicon('tooltip_common_Visible', 'Visible across the platform')">
                                            {{ lexicon('label_common_Visible', 'Visible') }}
                                        </x-badge>
                                    @else
                                        <x-badge type="pill"
                                                 variant="warning"
                                                 :tooltip="lexicon('tooltip_common_Hidden', 'Hidden from public listings')">
                                            {{ lexicon('label_common_Hidden', 'Hidden') }}
                                        </x-badge>
                                    @endif
                                </td>

                                <td class="p-4 text-right">
                                    <div class="flex flex-row flex-wrap items-center justify-end gap-sm">
                                        <x-button type="button"
                                                  variant="ghost"
                                                  size="sm"
                                                  icon="bi-pencil"
                                                  :tooltip="lexicon('tooltip_Lineage_Edit', 'Edit this lineage entry')"
                                                  @click="openModal('edit', {{ \Illuminate\Support\Js::from([
                                                      'id'                           => $lineage->id,
                                                      'lineage_title'                => $lineage->lineage_title,
                                                      'lineage_synopsis'             => $lineage->lineage_synopsis,
                                                      'visual_trait_prompt'          => $lineage->visual_trait_prompt,
                                                      'negative_visual_trait_prompt' => $lineage->negative_visual_trait_prompt,
                                                      'default_skin_tint_hex'        => $lineage->default_skin_tint_hex,
                                                      'overlay_assets_json'          => $lineage->overlay_assets_json,
                                                      'is_playable'                  => (bool) $lineage->is_playable,
                                                      'is_visible'                   => (bool) $lineage->is_visible,
                                                  ]) }})">
                                            {{ lexicon('btn_common_Edit', 'Edit') }}
                                        </x-button>

                                        <div x-data="deleteAction('{{ route('admin.lineage_catalogues.destroy', $lineage) }}', 'DELETE', {{ \Illuminate\Support\Js::from($lineage->lineage_title) }})">
                                            <x-button type="button"
                                                      variant="danger"
                                                      size="sm"
                                                      icon="bi-trash"
                                                      :tooltip="lexicon('tooltip_Lineage_Delete', 'Delete this lineage entry')"
                                                      @click="confirmDelete()">
                                                {{ lexicon('btn_common_Delete', 'Delete') }}
                                            </x-button>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-6 text-center text-muted font-italic">
                                    {{ lexicon('msg_Lineage_Empty', 'No lineage catalogue entries have been configured yet.') }}
                                </td>
                            </tr>
                        @endforelse
                    </x-table>
                </div>
            </x-tab>
        </x-slot:content>
    </x-grid-wrapper>

    {{-- Create / Edit Lineage Modal --}}
    <x-modal show="modals.lineage.open" onClose="closeModal()" maxWidth="2xl">
        <x-slot:top>
            <i class="bi bi-people-fill text-accent" aria-hidden="true"></i>
            <span x-text="modals.lineage.mode === 'edit'
                ? '{{ addslashes(lexicon('label_Lineage_EditTitle', 'Edit Lineage Entry')) }}'
                : '{{ addslashes(lexicon('label_Lineage_CreateTitle', 'Create Lineage Entry')) }}'"></span>
        </x-slot:top>

        <x-meta type="modal"
                xAction="modals.lineage.action"
                xMethod="modals.lineage.method">

            <div class="flex flex-col gap-md w-full">
                <x-metadata type="text"
                            name="lineage_title"
                            :label="lexicon('label_Lineage_Title', 'Lineage Title')"
                            :tooltip="lexicon('tooltip_Lineage_Title', 'Enter the species or heritage title')"
                            xModel="modals.lineage.lineage_title"
                            :required="true" />

                <x-metadata type="textarea"
                            name="lineage_synopsis"
                            :label="lexicon('label_Lineage_Synopsis', 'Lineage Synopsis')"
                            :tooltip="lexicon('tooltip_Lineage_Synopsis', 'Provide a concise overview of this lineage')"
                            xModel="modals.lineage.lineage_synopsis"
                            rows="3"
                            x-init="window.Autosize && window.Autosize.init($el)" />

                <div class="grid grid-cols-1 md-grid-cols-2 gap-md w-full">
                    <x-metadata type="textarea"
                                name="visual_trait_prompt"
                                :label="lexicon('label_Lineage_VisualPrompt', 'Portrait Forge Visual Trait Prompt')"
                                :tooltip="lexicon('tooltip_Lineage_VisualPrompt', 'Positive visual traits injected into AI portrait synthesis')"
                                xModel="modals.lineage.visual_trait_prompt"
                                rows="3"
                                x-init="window.Autosize && window.Autosize.init($el)" />

                    <x-metadata type="textarea"
                                name="negative_visual_trait_prompt"
                                :label="lexicon('label_Lineage_NegativePrompt', 'Negative Visual Trait Prompt')"
                                :tooltip="lexicon('tooltip_Lineage_NegativePrompt', 'Visual traits to exclude during AI portrait synthesis')"
                                xModel="modals.lineage.negative_visual_trait_prompt"
                                rows="3"
                                x-init="window.Autosize && window.Autosize.init($el)" />
                </div>

                <x-colour-picker name="default_skin_tint_hex"
                                 :label="lexicon('label_Lineage_SkinTint', 'Default Skin Tint (#RRGGBBAA)')"
                                 :tooltip="lexicon('tooltip_Lineage_SkinTint', 'Optional 8-digit hex colour tint for HTML5 canvas portraits')"
                                 xModel="modals.lineage.default_skin_tint_hex" />

                <x-metadata type="textarea"
                            name="overlay_assets_json"
                            :label="lexicon('label_Lineage_OverlayAssets', 'Overlay Assets (JSON Array)')"
                            :tooltip="lexicon('tooltip_Lineage_OverlayAssets', 'Optional JSON array of PNG/WebP overlay asset paths')"
                            xModel="modals.lineage.overlay_assets_json"
                            rows="2"
                            x-init="window.Autosize && window.Autosize.init($el)" />

                <div class="grid grid-cols-1 md-grid-cols-2 gap-md w-full">
                    <x-metadata type="checkbox"
                                name="is_playable"
                                id="lineage_is_playable"
                                :label="lexicon('label_Lineage_Playable', 'Playable on Petitions')"
                                :tooltip="lexicon('tooltip_Lineage_PlayableToggle', 'Allow applicants to select this lineage')"
                                xModel="modals.lineage.is_playable" />

                    <x-metadata type="checkbox"
                                name="is_visible"
                                id="lineage_is_visible"
                                :label="lexicon('label_common_Visible', 'Visible')"
                                :tooltip="lexicon('tooltip_common_VisibleToggle', 'Show this lineage in active listings')"
                                xModel="modals.lineage.is_visible" />
                </div>
            </div>

            <x-slot:bottom>
                <x-button type="button"
                          variant="secondary"
                          :tooltip="lexicon('tooltip_common_Cancel', 'Cancel')"
                          @click="closeModal()">
                    {{ lexicon('btn_common_Cancel', 'Cancel') }}
                </x-button>

                <x-button type="submit"
                          variant="primary"
                          icon="bi-check-lg"
                          :tooltip="lexicon('tooltip_common_Save', 'Save lineage entry')">
                    {{ lexicon('btn_common_Save', 'Save') }}
                </x-button>
            </x-slot:bottom>
        </x-meta>
    </x-modal>
</div>
@endsection