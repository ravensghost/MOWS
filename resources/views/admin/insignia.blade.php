{{-- resources/views/admin/insignia.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('admin_label_Insignia', 'Insignia Manager'))

@php
    $defaultDeptColour = $divisionColour ?? '#ffffffFF';
    $defaultBaseLayer = $baseLayer ?? '#1a1a1aFF';
    $cataloguesList = $insigniaCatalogues ?? collect();
    $divisionsList = $divisions ?? collect();
@endphp

@section('content')
<x-grid-wrapper :book="$systemBook">
    <x-slot:content>
        <div x-data="insigniaManager('{{ $defaultDeptColour }}', '{{ $defaultBaseLayer }}')"
             @ajax-success.window="refreshDOM()"
             x-ref="insigniaTableWrapper"
             class="flex flex-col gap-lg">

            {{-- Page Header --}}
            <x-page-header :title="lexicon('admin_label_Insignia', 'Insignia Manager')"
                           :subtitle="lexicon('desc_admin_Insignia', 'Manage insignia catalogues, division colour bindings, and 3-layer insignia badges.')"
                           icon="bi-chevron-double-up">
                <x-slot:actions>
                    <x-metadata type="search"
                                name="insignia_search"
                                :bare="true"
                                xModel="searchQuery"
                                :placeholder="lexicon('placeholder_Insignia_Search', 'Search insignia or catalogues...')"
                                :tooltip="lexicon('tooltip_Insignia_Search', 'Filter insignia by title, abbreviation, catalogue, or synopsis')" />

                    @can('manage_insignia')
                        <x-button variant="secondary"
                                  size="sm"
                                  href="{{ route('admin.insignia.export') }}"
                                  icon="bi-download"
                                  :tooltip="lexicon('tooltip_Insignia_Export', 'Download insignia JSON manifest')">
                            {{ lexicon('btn_common_Export', 'Export') }}
                        </x-button>

                        <x-button variant="secondary"
                                  size="sm"
                                  href="{{ route('admin.insignia.template') }}"
                                  icon="bi-file-earmark-code"
                                  :tooltip="lexicon('tooltip_Insignia_Template', 'Download blank JSON insignia template')">
                            {{ lexicon('btn_common_DownloadTemplate', 'Template') }}
                        </x-button>

                        <x-button type="button"
                                  variant="secondary"
                                  size="sm"
                                  icon="bi-upload"
                                  :tooltip="lexicon('tooltip_Insignia_Import', 'Import insignia from JSON manifest')"
                                  @click="openModal('create', {}, 'import')">
                            {{ lexicon('btn_common_Import', 'Import') }}
                        </x-button>

                        <x-button type="button"
                                  variant="secondary"
                                  size="sm"
                                  icon="bi-folder-plus"
                                  :tooltip="lexicon('tooltip_Insignia_CreateSet', 'Create a new insignia catalogue folder')"
                                  @click="openModal('create', {}, 'catalogue')">
                            + {{ lexicon('btn_Insignia_NewSet', 'New Catalogue') }}
                        </x-button>

                        <x-button type="button"
                                  variant="success"
                                  size="sm"
                                  icon="bi-plus-lg"
                                  :tooltip="lexicon('tooltip_Insignia_CreateRank', 'Create a new insignia badge')"
                                  @click="openModal('create', {}, 'insignia')">
                            + {{ lexicon('btn_Insignia_CreateRank', 'Create Insignia') }}
                        </x-button>
                    @endcan
                </x-slot:actions>
            </x-page-header>

            {{-- Insignia Catalogues & Sortable Cards --}}
            <div x-ref="insigniaList" class="flex flex-col gap-lg">
                @forelse($cataloguesList as $set)
                    <x-tab type="accordion"
                           :title="$set->catalogue_title"
                           icon="bi-collection"
                           :open="true">
                        <x-slot:top>
                            <div class="flex flex-row flex-wrap items-center gap-xs" @click.stop>
                                <span class="text-xs text-muted">{{ lexicon('label_Insignia_AssignedTo', 'Assigned to:') }}</span>
                                @if($set->divisions && $set->divisions->count() > 0)
                                    @foreach($set->divisions as $assignedDivision)
                                        <x-badge type="pill" variant="primary">{{ $assignedDivision->division_title }}</x-badge>
                                    @endforeach
                                @else
                                    <span class="text-xs text-muted font-italic">{{ lexicon('label_common_Unassigned', 'Unassigned') }}</span>
                                @endif

                                @can('manage_insignia')
                                    <x-button type="button"
                                              variant="secondary"
                                              size="sm"
                                              icon="bi-diagram-3"
                                              :tooltip="lexicon('tooltip_Insignia_Assigndivisions', 'Assign organisational divisions to this insignia catalogue')"
                                              @click="openModal('assign', {
                                                  id: {{ $set->id }},
                                                  catalogue_title: '{{ addslashes($set->catalogue_title) }}',
                                                  assignedIds: {{ $set->divisions ? $set->divisions->pluck('id')->map(fn ($id) => (string) $id)->toJson() : '[]' }},
                                                  is_visible: {{ $set->is_visible ? 'true' : 'false' }}
                                              }, 'catalogue')">
                                        {{ lexicon('btn_Insignia_Assigndivisions', 'Assign Divisions') }}
                                    </x-button>

                                    <x-button type="button"
                                              variant="danger"
                                              size="sm"
                                              icon="bi-trash"
                                              :tooltip="lexicon('tooltip_Insignia_DeleteSet', 'Delete this insignia catalogue and all its insignia')"
                                              x-data="deleteAction('/admin/insignia/catalogues/{{ $set->id }}', 'DELETE', '{{ addslashes($set->catalogue_title) }}')"
                                              @click="confirmDelete()">
                                        {{ lexicon('btn_Insignia_DeleteSet', 'Delete Set') }}
                                    </x-button>
                                @endcan
                            </div>
                        </x-slot:top>

                        <div class="grid grid-cols-1 md-grid-cols-2 lg-grid-cols-3 gap-md w-full"
                             x-data="sortableHelper('/admin/insignia/reorder', 'insignia_sort_order')">
                            @forelse($set->insignia as $insignia)
                                @php
                                    $badgeColour = $set->divisions && $set->divisions->count() > 0
                                        ? ($set->divisions->first()->division_base_colour ?? $defaultDeptColour)
                                        : $defaultDeptColour;
                                    $insigniaSynopsis = $insignia->insignia_synopsis ?? '';
                                @endphp
                                <div class="bg-panel-sub border-panel border-rounded p-4 flex flex-row flex-wrap items-center justify-between gap-md cursor-pointer"
                                     data-id="{{ $insignia->id }}"
                                     data-search-item
                                     data-insignia-item
                                     data-insignia_title="{{ $insignia->insignia_title }}"
                                     data-abbreviated_title="{{ $insignia->abbreviated_title }}"
                                     data-catalogue_title="{{ $set->catalogue_title }}"
                                     data-insignia_synopsis="{{ $insigniaSynopsis }}"
                                     x-show="isItemVisible({{ $insignia->id }})">
                                     <div class="flex flex-row flex-wrap items-center gap-md">
                                        @can('manage_insignia')
                                            <i class="bi bi-grip-vertical text-muted cursor-pointer"
                                               data-sortable-handle
                                               x-tooltip="'{{ addslashes(lexicon('tooltip_Insignia_DragReorder', 'Drag to reorder insignia')) }}'"
                                               title="{{ lexicon('tooltip_Insignia_DragReorder', 'Drag to reorder insignia') }}"
                                               aria-label="{{ lexicon('tooltip_Insignia_DragReorder', 'Drag to reorder insignia') }}"></i>
                                        @endcan
                                        <x-badge type="insignia"
                                                 :insignia="$insignia"
                                                 :insigniaCatalogue="$set->catalogue_title"
                                                 :baseLayer="$defaultBaseLayer"
                                                 :divisionColour="$badgeColour"
                                                 :midLayerMode="$insignia->mid_layer_mode"
                                                 :midLayerAsset="$insignia->mid_layer_asset"
                                                 :midLayerModifier="$insignia->mid_layer_modifier"
                                                 :midLayerHue="$insignia->mid_layer_hue"
                                                 :topLayerMode="$insignia->top_layer_mode"
                                                 :topLayerAsset="$insignia->top_layer_asset"
                                                 :topLayerModifier="$insignia->top_layer_modifier"
                                                 :topLayerHue="$insignia->top_layer_hue"
                                                 :tooltip="$insignia->insignia_title . ' (' . $insignia->abbreviated_title . ')'" />
                                        <div class="flex flex-col gap-xs">
                                            <span class="font-bold text-h block">{{ $insignia->insignia_title }} ({{ $insignia->abbreviated_title }})</span>
                                            <span class="text-xs text-muted block">{{ lexicon('label_common_SortOrder', 'Sort Order') }}: {{ $insignia->insignia_sort_order }}</span>
                                        </div>
                                    </div>

                                    @can('manage_insignia')
                                        <div class="flex flex-row items-center gap-xs">
                                            <x-button type="button"
                                                      variant="ghost"
                                                      size="sm"
                                                      icon="bi-pencil"
                                                      :tooltip="lexicon('tooltip_Insignia_EditRank', 'Edit this insignia')"
                                                      @click="openModal('edit', {{ Js::from([
                                                          'id' => $insignia->id,
                                                          'insignia_catalogue_id' => $set->id,
                                                          'catalogue_title' => $set->catalogue_title,
                                                          'division_colour' => $badgeColour,
                                                          'insignia_title' => $insignia->insignia_title,
                                                          'abbreviated_title' => $insignia->abbreviated_title,
                                                          'insignia_sort_order' => $insignia->insignia_sort_order,
                                                          'insignia_synopsis' => $insigniaSynopsis,
                                                          'is_visible' => (bool) $insignia->is_visible,
                                                          'mid_layer_mode' => $insignia->mid_layer_mode,
                                                          'mid_layer_asset' => $insignia->mid_layer_asset ?? '',
                                                          'mid_layer_modifier' => $insignia->mid_layer_modifier ?? '',
                                                          'mid_layer_hue' => $insignia->mid_layer_hue ?? $defaultBaseLayer,
                                                          'top_layer_mode' => $insignia->top_layer_mode,
                                                          'top_layer_asset' => $insignia->top_layer_asset ?? '',
                                                          'top_layer_modifier' => $insignia->top_layer_modifier ?? '',
                                                          'top_layer_hue' => $insignia->top_layer_hue ?? '#ffffffFF',
                                                      ]) }}, 'insignia')">
                                                {{ lexicon('btn_common_Edit', 'Edit') }}
                                            </x-button>

                                            <x-button type="button"
                                                      variant="danger"
                                                      size="sm"
                                                      icon="bi-trash"
                                                      :tooltip="lexicon('tooltip_Insignia_DeleteRank', 'Delete this insignia')"
                                                      x-data="deleteAction('/admin/insignia/{{ $insignia->id }}', 'DELETE', '{{ addslashes($insignia->insignia_title) }}')"
                                                      @click="confirmDelete()" />
                                        </div>
                                    @endcan
                                </div>
                            @empty
                                <div class="col-span-full text-sm text-muted font-italic p-2">
                                    <span>{{ lexicon('msg_Insignia_NoneInSet', 'No insignia have been added to this catalogue yet.') }}</span>
                                </div>
                            @endforelse
                        </div>
                    </x-tab>
                @empty
                    <x-tab type="panel">
                        <p class="text-center text-muted font-italic m-0">
                            {{ lexicon('msg_Insignia_NoSetsCreated', 'No insignia catalogues have been created.') }}
                        </p>
                    </x-tab>
                @endforelse
            </div>

            @can('manage_insignia')
                {{-- MODAL 1: CREATE INSIGNIA CATALOGUE OR ASSIGN DIVISIONS --}}
                <x-modal show="modals.catalogue.open" onClose="closeModal('catalogue')" maxWidth="max-w-lg">
                    <x-slot:top>
                        <span x-text="modals.catalogue.mode !== 'create'
                            ? '{{ addslashes(lexicon('label_Insignia_Assigndivisions', 'Assign Divisions')) }} — ' + modals.catalogue.catalogue_title
                            : '{{ addslashes(lexicon('label_Insignia_CreateRankSet', 'Create Insignia Catalogue')) }}'"></span>
                    </x-slot:top>

                    <x-meta type="modal" xAction="modals.catalogue.action" xMethod="modals.catalogue.method">
                        <div x-show="modals.catalogue.mode === 'create'">
                            <x-metadata type="text"
                                        name="catalogue_title"
                                        xModel="modals.catalogue.catalogue_title"
                                        :label="lexicon('label_Insignia_SetFolderName', 'Catalogue Folder Name')"
                                        :placeholder="lexicon('msg_Insignia_SetFolderPlaceholder', 'e.g. Starfleet_2409')"
                                        :tooltip="lexicon('tooltip_Insignia_SetFolderName', 'Must match the folder inside public/images/insignia/')" />
                        </div>

                        <div x-show="modals.catalogue.mode !== 'create'"
                             x-ref="assignDivisionsList"
                             class="bg-panel-sub border-panel border-rounded p-4 flex flex-col gap-sm max-h-64 overflow-y-auto">
                            @foreach($divisionsList as $division)
                                <x-metadata type="checkbox"
                                            id="insignia_div_{{ $division->id }}"
                                            name="divisions[]"
                                            :value="$division->id"
                                            xModel="modals.catalogue.assignedIds"
                                            :label="$division->division_title" />
                            @endforeach
                        </div>

                        <x-slot:bottom>
                            <x-button type="button"
                                      variant="secondary"
                                      :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                                      @click="closeModal('catalogue')">
                                {{ lexicon('btn_common_Cancel', 'Cancel') }}
                            </x-button>

                            <x-button type="submit"
                                      variant="primary"
                                      icon="bi-save"
                                      :tooltip="lexicon('tooltip_common_Save', 'Save catalogue changes')">
                                {{ lexicon('btn_common_Save', 'Save Changes') }}
                            </x-button>
                        </x-slot:bottom>
                    </x-meta>
                </x-modal>

                {{-- MODAL 2: UNIFIED CREATE / EDIT INSIGNIA --}}
                <x-modal show="modals.insignia.open" onClose="closeModal('insignia')" maxWidth="4xl">
                    <x-slot:top>
                        <span x-text="modals.insignia.mode === 'edit'
                            ? '{{ addslashes(lexicon('label_Insignia_EditRankTitle', 'Edit Insignia')) }}: ' + (modals.insignia.insignia_title || '')
                            : '{{ addslashes(lexicon('label_Insignia_CreateRankTitle', 'Create Insignia')) }}'"></span>
                    </x-slot:top>

                    <x-meta type="modal" xAction="modals.insignia.action" xMethod="modals.insignia.method">
                        <div class="grid grid-cols-1 lg-grid-sidebar-right gap-md items-start">
                            <div class="flex flex-col gap-md">
                                <div x-show="modals.insignia.mode === 'create'">
                                    <x-metadata type="select"
                                                id="unified_insignia_catalogue_id"
                                                x-ref="insigniaCatalogueSelect"
                                                name="insignia_catalogue_id"
                                                xModel="modals.insignia.insignia_catalogue_id"
                                                :label="lexicon('label_Insignia_RankSet', 'Insignia Catalogue')"
                                                :tooltip="lexicon('tooltip_Insignia_SelectRankSet', 'Select which insignia catalogue this insignia belongs to')"
                                                :required="true"
                                                @change="onCatalogueChange($event)">
                                        <option value="">{{ lexicon('msg_Insignia_SelectSet', 'Select a Catalogue...') }}</option>
                                        @foreach($cataloguesList as $setOpt)
                                            @php
                                                $setColour = $setOpt->divisions && $setOpt->divisions->count() > 0
                                                    ? ($setOpt->divisions->first()->division_base_colour ?? $defaultDeptColour)
                                                    : $defaultDeptColour;
                                            @endphp
                                            <option value="{{ $setOpt->id }}"
                                                    data-catalogue-title="{{ $setOpt->catalogue_title }}"
                                                    data-colour="{{ $setColour }}">{{ $setOpt->catalogue_title }}</option>
                                        @endforeach
                                    </x-metadata>
                                </div>

                                <template x-if="modals.insignia.mode === 'edit'">
                                    <x-metadata type="hidden" name="insignia_catalogue_id" x-bind:value="modals.insignia.insignia_catalogue_id" />
                                </template>

                                {{-- Reusable Polymorphic 3-Layer Component bound to modals.insignia --}}
                                <x-metadata type="layer"
                                            modalKey="insignia"
                                            :midShapes="$midShapes ?? []"
                                            :topShapes="$topShapes ?? []" />

                                <div class="grid grid-cols-1 md-grid-cols-3 gap-md">
                                    <div class="md-col-span-2">
                                        <x-metadata type="text"
                                                    name="insignia_title"
                                                    xModel="modals.insignia.insignia_title"
                                                    :label="lexicon('label_Insignia_RankName', 'Insignia Title')"
                                                    :tooltip="lexicon('tooltip_Insignia_RankName', 'Full title of the insignia (e.g. Captain)')"
                                                    :required="true" />
                                    </div>
                                    <div>
                                        <x-metadata type="text"
                                                    name="abbreviated_title"
                                                    xModel="modals.insignia.abbreviated_title"
                                                    :label="lexicon('label_Insignia_ShortName', 'Abbreviation')"
                                                    :tooltip="lexicon('tooltip_Insignia_ShortName', 'Abbreviated insignia prefix (e.g. Capt.)')"
                                                    :required="true" />
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md-grid-cols-3 gap-md">
                                    <div class="md-col-span-2">
                                        <x-metadata type="text"
                                                    name="insignia_synopsis"
                                                    xModel="modals.insignia.insignia_synopsis"
                                                    :label="lexicon('label_common_Synopsis', 'Synopsis')"
                                                    :tooltip="lexicon('tooltip_Insignia_Description', 'Optional synopsis of this insignia')" />
                                    </div>
                                    <div>
                                        <x-metadata type="number"
                                                    name="insignia_sort_order"
                                                    xModel="modals.insignia.insignia_sort_order"
                                                    :label="lexicon('label_common_SortOrder', 'Sort Order')"
                                                    :tooltip="lexicon('tooltip_Insignia_SortOrder', 'Numeric hierarchy order (lower numbers appear first)')" />
                                    </div>
                                </div>

                                <x-metadata type="checkbox"
                                            name="is_visible"
                                            id="insignia_is_visible"
                                            value="1"
                                            xModel="modals.insignia.is_visible"
                                            :label="lexicon('label_common_ShowOnSite', 'Show on Site (Visible)')"
                                            :tooltip="lexicon('tooltip_Insignia_Visible', 'Toggle whether this insignia is visible on the site')" />
                            </div>

                            <div class="flex flex-col gap-md">
                                <x-display :sandbox="false" type="insignia"
                                           modalKey="insignia"
                                           :baseLayer="$defaultBaseLayer"
                                           :divisionColour="$defaultDeptColour" />
                            </div>
                        </div>

                        <x-slot:bottom>
                            <x-button type="button"
                                      variant="secondary"
                                      :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                                      @click="closeModal('insignia')">
                                {{ lexicon('btn_common_Cancel', 'Cancel') }}
                            </x-button>

                            <x-button type="submit"
                                      variant="primary"
                                      icon="bi-save"
                                      :tooltip="lexicon('tooltip_Insignia_SaveRank', 'Save insignia configuration')">
                                <span x-text="modals.insignia.mode === 'edit'
                                    ? '{{ addslashes(lexicon('btn_common_Update', 'Update Insignia')) }}'
                                    : '{{ addslashes(lexicon('btn_Insignia_SaveRank', 'Save Insignia')) }}'"></span>
                            </x-button>
                        </x-slot:bottom>
                    </x-meta>
                </x-modal>

                {{-- MODAL 3: IMPORT INSIGNIA MANIFEST --}}
                <x-modal show="modals.import.open" onClose="closeModal('import')" maxWidth="max-w-lg">
                    <x-slot:top>
                        <div class="flex flex-row items-center gap-xs">
                            <i class="bi bi-upload text-accent"></i>
                            <span>{{ lexicon('label_Insignia_ImportModal', 'Import Insignia Manifest') }}</span>
                        </div>
                    </x-slot:top>

                    <div class="flex flex-col gap-md" @upload-completed.window="handleImportSuccess($event.detail)">
                        <x-metadata type="select"
                                    name="import_mode"
                                    xModel="modals.import.importMode"
                                    :label="lexicon('label_common_ImportMode', 'Import Mode')"
                                    :tooltip="lexicon('tooltip_common_ImportMode', 'Choose whether to merge or replace existing insignia catalogues')">
                            <option value="merge">{{ lexicon('label_common_MergeUpsert', 'Merge / Upsert (Preserves active records)') }}</option>
                            <option value="replace">{{ lexicon('label_common_ReplaceAll', 'Replace All (Clears existing insignia catalogues)') }}</option>
                        </x-metadata>

                        <x-dropzone :url="route('admin.insignia.import')"
                                    id="insignia-import-dropzone"
                                    :maxFiles="1"
                                    acceptedFiles="application/json,.json,.txt"
                                    :title="lexicon('label_Insignia_DropzoneTitle', 'Drop insignia manifest (.json) here')" />
                    </div>

                    <x-slot:bottom>
                        <x-button type="button"
                                  variant="secondary"
                                  @click="closeModal('import')">
                            {{ lexicon('btn_common_Cancel', 'Cancel') }}
                        </x-button>
                    </x-slot:bottom>
                </x-modal>
            @endcan

        </div>
    </x-slot:content>
</x-grid-wrapper>
@endsection