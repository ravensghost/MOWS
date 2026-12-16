{{-- resources/views/admin/divisions.blade.php --}}
@extends('layouts.app')

@php
    $divisionsList = $divisions ?? collect();
    $rankCatalogues = $insigniaCatalogues ?? collect();
    $divisionCatalogues = $divisionCatalogues ?? $catalogues ?? collect();
@endphp

@section('title', lexicon('admin_label_Divisions', 'Divisions & Duty Assignments'))

@section('content')
<x-grid-wrapper :book="$systemBook">
    <x-slot:content>
        <div x-data="divisionManager({
                 aiEndpoint: '{{ route('admin.divisions.generate_synopsis') }}',
                 emptyNameMsg: '{{ addslashes(lexicon('msg_divisions_EnterTitleFirst', 'Please enter a Division Title first.')) }}'
             })"
             @ajax-success.window="refreshDOM()"
             class="stack-lg">

            {{-- Page Header --}}
            <x-page-header :title="lexicon('admin_label_Divisions', 'Divisions & Duty Assignments')"
                           :subtitle="lexicon('desc_admin_Divisions', 'Manage organisational divisions, colour bindings, linked insignia catalogues, and duty assignment slots.')"
                           icon="bi-diagram-3">
                <x-slot:actions>
                    <x-metadata type="search"
                                name="division_search"
                                :bare="true"
                                xModel="searchQuery"
                                :placeholder="lexicon('placeholder_divisions_Search', 'Search divisions or assignments...')"
                                :tooltip="lexicon('tooltip_divisions_Search', 'Filter divisions and assignments by title or synopsis')" />

                    @can('manage_divisions')
                        <x-button type="button"
                                  variant="secondary"
                                  size="sm"
                                  icon="bi-folder2-open"
                                  :tooltip="lexicon('tooltip_divisions_ManageCatalogues', 'Manage division catalogues and sub-rosters')"
                                  @click="openModal('create', {}, 'catalogue')">
                            {{ lexicon('btn_divisions_Catalogues', 'Manage Catalogues') }}
                        </x-button>

                        <x-button href="{{ route('admin.divisions.export') }}"
                                  variant="secondary"
                                  size="sm"
                                  icon="bi-download"
                                  :tooltip="lexicon('tooltip_divisions_Export', 'Download divisions and assignments JSON manifest')">
                            {{ lexicon('btn_common_Export', 'Export') }}
                        </x-button>

                        <x-button href="{{ route('admin.divisions.template') }}"
                                  variant="secondary"
                                  size="sm"
                                  icon="bi-file-earmark-code"
                                  :tooltip="lexicon('tooltip_divisions_Template', 'Download blank divisions JSON template')">
                            {{ lexicon('btn_common_DownloadTemplate', 'Template') }}
                        </x-button>

                        <x-button type="button"
                                  variant="secondary"
                                  size="sm"
                                  icon="bi-upload"
                                  :tooltip="lexicon('tooltip_divisions_Import', 'Import divisions and assignments from JSON manifest')"
                                  @click="openModal('create', {}, 'import')">
                            {{ lexicon('btn_common_Import', 'Import') }}
                        </x-button>

                        <x-button type="button"
                                  variant="secondary"
                                  size="sm"
                                  icon="bi-person-workspace"
                                  :tooltip="lexicon('tooltip_assignments_Create', 'Create a new duty assignment')"
                                  @click="openModal('create', {}, 'assignment')">
                            + {{ lexicon('btn_assignments_New', 'New Assignment') }}
                        </x-button>

                        <x-button type="button"
                                  variant="primary"
                                  size="sm"
                                  icon="bi-plus-lg"
                                  :tooltip="lexicon('tooltip_divisions_Create', 'Create a new organisational division')"
                                  @click="openModal('create', {}, 'division')">
                            + {{ lexicon('btn_divisions_New', 'New Division') }}
                        </x-button>
                    @endcan
                </x-slot:actions>
            </x-page-header>

            {{-- Divisions & Assignments List --}}
            <div x-ref="divisionsContainer" class="stack-lg">
                @forelse($divisionsList as $division)
                    @php
                        $assignTitles = $division->assignments?->pluck('assignment_title')->values()->all() ?? [];
                        $divisionSynopsis = $division->division_synopsis ?? '';
                    @endphp
                    <div data-search-item
                         data-division-item
                         data-id="{{ $division->id }}"
                         data-division_title="{{ $division->division_title }}"
                         data-division_synopsis="{{ $divisionSynopsis }}"
                         data-assignments="{{ implode(' ', $assignTitles) }}"
                         x-show="isItemVisible({{ $division->id }})">

                        <x-tab type="accordion"
                               :title="$division->division_title"
                               icon="bi-building"
                               :open="true">
                            <x-slot:top>
                                <div class="cluster-xs" @click.stop>
                                    @if($division->divisionCatalogue)
                                        <x-badge type="pill" variant="primary">
                                            {{ $division->divisionCatalogue->catalogue_title }}
                                        </x-badge>
                                    @endif

                                    @if($division->insigniaCatalogue)
                                        <x-badge type="pill" variant="info">
                                            {{ $division->insigniaCatalogue->catalogue_title }}
                                        </x-badge>
                                    @endif

                                    <x-badge type="pill" :variant="$division->is_visible ? 'success' : 'muted'">
                                        {{ $division->is_visible ? lexicon('status_common_Visible', 'Visible') : lexicon('status_common_Hidden', 'Hidden') }}
                                    </x-badge>

                                    @can('manage_divisions')
                                        <x-button type="button"
                                                  variant="secondary"
                                                  size="sm"
                                                  icon="bi-plus-lg"
                                                  :tooltip="lexicon('tooltip_assignments_AddInDivision', 'Add a duty assignment to this division')"
                                                  @click="openModal('create', {
                                                      division_id: {{ $division->id }},
                                                      division_title: '{{ addslashes($division->division_title) }}',
                                                      division_base_colour: '{{ $division->division_base_colour ?? '#374151FF' }}'
                                                  }, 'assignment')">
                                            + {{ lexicon('btn_assignments_Add', 'Add Assignment') }}
                                        </x-button>

                                        <x-button type="button"
                                                  variant="ghost"
                                                  size="sm"
                                                  icon="bi-pencil"
                                                  :tooltip="lexicon('tooltip_divisions_Edit', 'Edit this division')"
                                                  @click="openModal('edit', {{ Js::from([
                                                      'id' => $division->id,
                                                      'division_title' => $division->division_title,
                                                      'division_synopsis' => $divisionSynopsis,
                                                      'division_base_colour' => $division->division_base_colour ?? '#374151FF',
                                                      'division_sort_order' => $division->division_sort_order ?? 0,
                                                      'division_catalogue_id' => $division->division_catalogue_id ?? '',
                                                      'insignia_catalogue_id' => $division->insignia_catalogue_id ?? '',
                                                      'is_visible' => (bool) $division->is_visible,
                                                  ]) }}, 'division')">
                                            {{ lexicon('btn_common_Edit', 'Edit') }}
                                        </x-button>

                                        <x-button type="button"
                                                  variant="danger"
                                                  size="sm"
                                                  icon="bi-trash"
                                                  :tooltip="lexicon('tooltip_divisions_Delete', 'Delete this division and its assignments')"
                                                  x-data="deleteAction('{{ route('admin.divisions.destroy', $division) }}', 'DELETE', '{{ addslashes($division->division_title) }}')"
                                                  @click="confirmDelete()">
                                            {{ lexicon('btn_common_Delete', 'Delete') }}
                                        </x-button>
                                    @endcan
                                </div>
                            </x-slot:top>

                            @if($divisionSynopsis !== '')
                                <p class="text-sm text-muted m-0">{{ $divisionSynopsis }}</p>
                            @endif

                            <x-table type="admin"
                                     :headers="[
                                         lexicon('col_assignments_Title', 'Assignment Title'),
                                         lexicon('col_assignments_Synopsis', 'Synopsis'),
                                         lexicon('col_assignments_Capacity', 'Max Occupants'),
                                         lexicon('col_assignments_Recruitment', 'Recruitment'),
                                         lexicon('col_common_Actions', 'Actions')
                                     ]"
                                     :emptyText="lexicon('msg_assignments_NoneInDivision', 'No duty assignments configured for this division.')">
                                @foreach($division->assignments ?? [] as $assignment)
                                    @php
                                        $assignmentSynopsis = $assignment->assignment_synopsis ?? '';
                                    @endphp
                                    <x-table type="row"
                                        x-show="isAssignmentVisible('{{ addslashes($assignment->assignment_title) }}', '{{ addslashes($assignmentSynopsis) }}', '{{ addslashes($division->division_title) }}')">
                                        <td class="font-bold text-h">{{ $assignment->assignment_title }}</td>
                                        <td class="text-sm text-muted">{{ $assignmentSynopsis ?: '—' }}</td>
                                        <td class="font-mono text-xs text-p">
                                            {{ $assignment->personae?->count() ?? 0 }} / {{ $assignment->maximum_occupants }}
                                        </td>
                                        <td>
                                            <x-badge type="pill" :variant="$assignment->is_recruitment_open ? 'success' : 'warning'">
                                                {{ $assignment->is_recruitment_open
                                                    ? lexicon('status_assignments_Open', 'Open')
                                                    : lexicon('status_assignments_Closed', 'Closed') }}
                                            </x-badge>
                                        </td>
                                        <x-slot:actions>
                                            @can('manage_divisions')
                                                                                                <x-button type="button"
                                                                                                          variant="ghost"
                                                                                                          size="sm"
                                                                                                          icon="bi-pencil"
                                                                                                          :tooltip="lexicon('tooltip_assignments_Edit', 'Edit this duty assignment')"
                                                                                                          @click="openModal('edit', {{ Js::from([
                                                                                                              'id' => $assignment->id,
                                                                                                              'division_id' => $assignment->division_id,
                                                                                                              'assignment_title' => $assignment->assignment_title,
                                                                                                              'assignment_synopsis' => $assignmentSynopsis,
                                                                                                              'assignment_sort_order' => $assignment->assignment_sort_order ?? 0,
                                                                                                              'maximum_occupants' => $assignment->maximum_occupants ?? 1,
                                                                                                              'is_recruitment_open' => (bool) $assignment->is_recruitment_open,
                                                                                                              'is_visible' => (bool) $assignment->is_visible,
                                                                                                          ]) }}, 'assignment')">
                                                                                                    {{ lexicon('btn_common_Edit', 'Edit') }}
                                                                                                </x-button>

                                                                                                <x-button type="button"
                                                                                                          variant="danger"
                                                                                                          size="sm"
                                                                                                          icon="bi-trash"
                                                                                                          :tooltip="lexicon('tooltip_assignments_Delete', 'Delete this duty assignment')"
                                                                                                          x-data="deleteAction('{{ route('admin.assignments.destroy', $assignment) }}', 'DELETE', '{{ addslashes($assignment->assignment_title) }}')"
                                                                                                          @click="confirmDelete()">
                                                                                                    {{ lexicon('btn_common_Delete', 'Delete') }}
                                                                                                </x-button>

                                            @endcan
                                        </x-slot:actions>
                                    </x-table>
                                @endforeach
                            </x-table>
                        </x-tab>
                    </div>
                @empty
                    <x-tab type="panel">
                        <p class="text-center text-muted font-italic m-0">
                            {{ lexicon('msg_divisions_Empty', 'No organisational divisions have been created yet.') }}
                        </p>
                    </x-tab>
                @endforelse
            </div>

            {{-- MODAL 1: CREATE / EDIT DIVISION --}}
            <x-modal show="modals.division.open" onClose="closeModal('division')" maxWidth="max-w-lg">
                <x-slot:top>
                    <span x-text="modals.division.mode === 'edit'
                        ? '{{ addslashes(lexicon('modal_divisions_Edit', 'Edit Division')) }}'
                        : '{{ addslashes(lexicon('modal_divisions_Create', 'Create Division')) }}'"></span>
                </x-slot:top>

                <x-meta type="modal" xAction="modals.division.action" xMethod="modals.division.method">
                    <x-metadata type="text"
                                name="division_title"
                                xModel="modals.division.division_title"
                                :label="lexicon('label_divisions_Title', 'Division Title')"
                                :placeholder="lexicon('placeholder_divisions_Title', 'e.g. Command, Engineering, Operations')"
                                :tooltip="lexicon('tooltip_divisions_Title', 'Name of the organisational division')"
                                :required="true" />

                    <x-colour-picker name="division_base_colour"
                                     xModel="modals.division.division_base_colour"
                                     :label="lexicon('label_divisions_Colour', 'Division Accent Colour (8-Digit Hex #RRGGBBAA)')"
                                     :tooltip="lexicon('tooltip_divisions_Colour', 'Division colour applied to roster headers and insignia')" />

                    <div class="stack-xs">
                        <div class="flex flex-row justify-between items-center">
                            <span class="text-xs font-bold text-input-muted uppercase text-wider">
                                {{ lexicon('label_common_Synopsis', 'Division Synopsis') }}
                            </span>
                            <x-button type="button"
                                      variant="ghost"
                                      size="sm"
                                      icon="bi-stars"
                                      :tooltip="lexicon('tooltip_divisions_AiGenerate', 'Generate lore-aware division synopsis using AI')"
                                      @click="generateAiSynopsis()">
                                <span x-text="isGeneratingAi
                                    ? '{{ addslashes(lexicon('msg_common_Generating', 'Generating...')) }}'
                                    : '{{ addslashes(lexicon('btn_divisions_AiGenerate', 'AI Generate')) }}'"></span>
                            </x-button>
                        </div>

                        <x-metadata type="textarea"
                                    name="division_synopsis"
                                    xModel="modals.division.division_synopsis"
                                    :tooltip="lexicon('tooltip_divisions_Description', 'Describe the responsibilities of this division')" />
                    </div>

                    <div class="cols-2">
                        <div x-ref="divisionCatalogueSelectWrapper">
                            <x-metadata type="select"
                                        name="division_catalogue_id"
                                        xModel="modals.division.division_catalogue_id"
                                        :label="lexicon('label_divisions_Catalogue', 'Division Catalogue')"
                                        :tooltip="lexicon('tooltip_divisions_Catalogue', 'Assign this division to a parent catalogue or sub-roster')">
                                <option value="">{{ lexicon('option_common_None', '— None —') }}</option>
                                @foreach($divisionCatalogues as $dc)
                                    <option value="{{ $dc->id }}">{{ $dc->catalogue_title }}</option>
                                @endforeach
                            </x-metadata>
                        </div>

                        <x-metadata type="select"
                                    name="insignia_catalogue_id"
                                    xModel="modals.division.insignia_catalogue_id"
                                    :label="lexicon('label_divisions_RankSet', 'Linked Insignia Catalogue')"
                                    :tooltip="lexicon('tooltip_divisions_RankSet', 'Select which insignia catalogue applies to this division')">
                            <option value="">{{ lexicon('option_common_None', '— None —') }}</option>
                            @foreach($rankCatalogues as $rc)
                                <option value="{{ $rc->id }}">{{ $rc->catalogue_title }}</option>
                            @endforeach
                        </x-metadata>
                    </div>

                    <x-metadata type="number"
                                name="division_sort_order"
                                xModel="modals.division.division_sort_order"
                                :label="lexicon('label_common_SortOrder', 'Sort Order')"
                                :tooltip="lexicon('tooltip_common_SortOrder', 'Numeric display order (lower numbers appear first)')" />

                    <x-metadata type="checkbox"
                                name="is_visible"
                                value="1"
                                xModel="modals.division.is_visible"
                                :label="lexicon('label_common_ShowOnSite', 'Show on Site (Visible)')"
                                :tooltip="lexicon('tooltip_divisions_Visible', 'Toggle whether this division appears on public rosters')" />

                    <x-slot:bottom>
                        <x-button type="button"
                                  variant="secondary"
                                  :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                                  @click="closeModal('division')">
                            {{ lexicon('btn_common_Cancel', 'Cancel') }}
                        </x-button>

                        <x-button type="submit"
                                  variant="primary"
                                  icon="bi-save"
                                  :tooltip="lexicon('tooltip_common_Save', 'Save division changes')">
                            {{ lexicon('btn_common_Save', 'Save Division') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            </x-modal>

            {{-- MODAL 2: CREATE / EDIT DUTY ASSIGNMENT --}}
            <x-modal show="modals.assignment.open" onClose="closeModal('assignment')" maxWidth="max-w-lg">
                <x-slot:top>
                    <span x-text="modals.assignment.mode === 'edit'
                        ? '{{ addslashes(lexicon('modal_assignments_Edit', 'Edit Duty Assignment')) }}'
                        : '{{ addslashes(lexicon('modal_assignments_Create', 'Create Duty Assignment')) }}'"></span>
                </x-slot:top>

                <x-meta type="modal" xAction="modals.assignment.action" xMethod="modals.assignment.method">
                    <x-metadata type="select"
                                id="edit_assignment_division_id"
                                name="division_id"
                                xModel="modals.assignment.division_id"
                                :label="lexicon('label_assignments_Division', 'Parent Division')"
                                :tooltip="lexicon('tooltip_assignments_Division', 'Select which division this duty assignment belongs to')"
                                :required="true">
                        <option value="">{{ lexicon('option_divisions_Select', '— Select Division —') }}</option>
                        @foreach($divisionsList as $divOpt)
                            <option value="{{ $divOpt->id }}">{{ $divOpt->division_title }}</option>
                        @endforeach
                    </x-metadata>

                    <x-metadata type="text"
                                name="assignment_title"
                                xModel="modals.assignment.assignment_title"
                                :label="lexicon('label_assignments_Title', 'Assignment Title')"
                                :placeholder="lexicon('placeholder_assignments_Title', 'e.g. Chief Engineer, Commanding Officer')"
                                :tooltip="lexicon('tooltip_assignments_Title', 'Official title of this duty assignment')"
                                :required="true" />

                    <x-metadata type="textarea"
                                name="assignment_synopsis"
                                xModel="modals.assignment.assignment_synopsis"
                                :label="lexicon('label_common_Synopsis', 'Assignment Synopsis')"
                                :tooltip="lexicon('tooltip_assignments_Description', 'Brief summary of duties and billet expectations')" />

                    <div class="cols-2">
                        <x-metadata type="number"
                                    name="maximum_occupants"
                                    xModel="modals.assignment.maximum_occupants"
                                    :label="lexicon('label_assignments_MaxOccupants', 'Maximum Occupants')"
                                    :tooltip="lexicon('tooltip_assignments_MaxOccupants', 'Maximum number of personae who can hold this billet simultaneously')"
                                    :required="true" />

                        <x-metadata type="number"
                                    name="assignment_sort_order"
                                    xModel="modals.assignment.assignment_sort_order"
                                    :label="lexicon('label_common_SortOrder', 'Sort Order')"
                                    :tooltip="lexicon('tooltip_common_SortOrder', 'Numeric display order within this division')" />
                    </div>

                    <div class="stack-sm pt-2">
                        <x-metadata type="checkbox"
                                    name="is_recruitment_open"
                                    value="1"
                                    xModel="modals.assignment.is_recruitment_open"
                                    :label="lexicon('label_assignments_RecruitmentOpen', 'Open for Candidate Recruitment')"
                                    :tooltip="lexicon('tooltip_assignments_RecruitmentOpen', 'Allow applicants to petition for this assignment')" />

                        <x-metadata type="checkbox"
                                    name="is_visible"
                                    value="1"
                                    xModel="modals.assignment.is_visible"
                                    :label="lexicon('label_common_ShowOnSite', 'Show on Site (Visible)')"
                                    :tooltip="lexicon('tooltip_assignments_Visible', 'Display this assignment on the public manifest')" />
                    </div>

                    <x-slot:bottom>
                        <x-button type="button"
                                  variant="secondary"
                                  :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                                  @click="closeModal('assignment')">
                            {{ lexicon('btn_common_Cancel', 'Cancel') }}
                        </x-button>

                        <x-button type="submit"
                                  variant="primary"
                                  icon="bi-save"
                                  :tooltip="lexicon('tooltip_common_Save', 'Save duty assignment')">
                            {{ lexicon('btn_common_Save', 'Save Assignment') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            </x-modal>

            {{-- MODAL 3: IMPORT DIVISIONS & ASSIGNMENTS MANIFEST --}}
            <x-modal show="modals.import.open" onClose="closeModal('import')" maxWidth="max-w-lg">
                <x-slot:top>
                    <div class="cluster-xs">
                        <i class="bi bi-upload text-accent"></i>
                        <span>{{ lexicon('modal_divisions_ImportTitle', 'Import Divisions & Assignments Manifest') }}</span>
                    </div>
                </x-slot:top>

                <div class="stack-md" @upload-completed.window="handleImportSuccess($event.detail)">
                    <x-metadata type="select"
                                name="import_mode"
                                xModel="importMode"
                                :label="lexicon('label_common_ImportMode', 'Import Mode')"
                                :tooltip="lexicon('tooltip_common_ImportMode', 'Choose whether to merge with or replace existing divisions')">
                        <option value="merge">{{ lexicon('label_common_MergeUpsert', 'Merge / Upsert (Preserves active records)') }}</option>
                        <option value="replace">{{ lexicon('label_common_ReplaceAll', 'Replace All (Clears existing divisions)') }}</option>
                    </x-metadata>

                    <x-dropzone :url="route('admin.divisions.import')"
                                id="divisions-import-dropzone"
                                :maxFiles="1"
                                acceptedFiles="application/json,.json,.txt"
                                :title="lexicon('label_divisions_DropzoneTitle', 'Drop divisions manifest (.json) here')" />
                </div>

                <x-slot:bottom>
                    <x-button type="button"
                              variant="secondary"
                              @click="closeModal('import')">
                        {{ lexicon('btn_common_Cancel', 'Cancel') }}
                    </x-button>
                </x-slot:bottom>
            </x-modal>

            {{-- MODAL 4: MANAGE DIVISION CATALOGUES --}}
            <x-modal show="modals.catalogue.open" onClose="closeModal('catalogue')" maxWidth="max-w-lg">
                <x-slot:top>
                    <div class="cluster-xs">
                        <i class="bi bi-folder2-open text-accent"></i>
                        <span x-text="modals.catalogue.mode === 'edit'
                            ? '{{ addslashes(lexicon('modal_divisions_EditCatalogue', 'Edit Division Catalogue')) }}'
                            : '{{ addslashes(lexicon('modal_divisions_ManageCatalogues', 'Manage Division Catalogues')) }}'"></span>
                    </div>
                </x-slot:top>

                <div class="stack-md">
                    <x-meta type="default"
                            action="{{ route('admin.divisions.catalogues.store') }}"
                            xAction="modals.catalogue.action"
                            xMethod="modals.catalogue.method">
                        <x-metadata type="text"
                                    name="catalogue_title"
                                    xModel="modals.catalogue.catalogue_title"
                                    :label="lexicon('label_divisions_CatalogueTitle', 'Catalogue Title')"
                                    :placeholder="lexicon('placeholder_divisions_CatalogueTitle', 'e.g. Primary Crew, Starbase Command, Civilian Roster')"
                                    :tooltip="lexicon('tooltip_divisions_CatalogueTitle', 'Name of the division catalogue or sub-roster grouping')"
                                    :required="true" />

                        <x-metadata type="textarea"
                                    name="catalogue_synopsis"
                                    xModel="modals.catalogue.catalogue_synopsis"
                                    :label="lexicon('label_common_Synopsis', 'Catalogue Synopsis')"
                                    :tooltip="lexicon('tooltip_divisions_CatalogueSynopsis', 'Optional summary describing this division catalogue')" />

                        <div class="bar-between">
                            <x-metadata type="checkbox"
                                        name="is_visible"
                                        value="1"
                                        xModel="modals.catalogue.is_visible"
                                        :label="lexicon('label_common_ShowOnSite', 'Show on Site (Visible)')"
                                        :tooltip="lexicon('tooltip_divisions_CatalogueVisible', 'Toggle whether this catalogue is visible on public rosters')" />

                            <div class="cluster-xs">
                                <template x-if="modals.catalogue.mode === 'edit'">
                                    <x-button type="button"
                                              variant="secondary"
                                              size="sm"
                                              @click="openModal('create', {}, 'catalogue')">
                                        {{ lexicon('btn_common_CancelEdit', 'Cancel Edit') }}
                                    </x-button>
                                </template>

                                <x-button type="submit"
                                          variant="primary"
                                          size="sm"
                                          icon="bi-save"
                                          :tooltip="lexicon('tooltip_common_Save', 'Save division catalogue')">
                                    <span x-text="modals.catalogue.mode === 'edit'
                                        ? '{{ addslashes(lexicon('btn_divisions_UpdateCatalogue', 'Update Catalogue')) }}'
                                        : '{{ addslashes(lexicon('btn_divisions_CreateCatalogue', 'Create Catalogue')) }}'"></span>
                                </x-button>
                            </div>
                        </div>
                    </x-meta>

                    <div x-ref="cataloguesTableWrapper">
                        <x-table type="admin"
                                 :headers="[
                                     lexicon('col_divisions_CatalogueTitle', 'Catalogue'),
                                     lexicon('col_divisions_LinkedDivisions', 'Divisions'),
                                     lexicon('col_common_Status', 'Status'),
                                     lexicon('col_common_Actions', 'Actions')
                                 ]"
                                 :emptyText="lexicon('msg_divisions_NoCatalogues', 'No division catalogues have been created yet.')">
                            @foreach($divisionCatalogues as $catalogue)
                                @php
                                    $catalogueSynopsis = $catalogue->catalogue_synopsis ?? '';
                                    $assignedDivisionIds = $catalogue->divisions?->pluck('id')->map(fn ($id) => (string) $id)->values()->all() ?? [];
                                @endphp
                                <x-table type="row">
                                    <td class="p-3">
                                        <div class="stack-xs">
                                            <span class="font-bold text-h">{{ $catalogue->catalogue_title }}</span>
                                            @if($catalogueSynopsis !== '')
                                                <span class="text-xs text-muted">{{ $catalogueSynopsis }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="p-3">
                                        <x-badge type="pill" variant="info">
                                            {{ count($assignedDivisionIds) }}
                                        </x-badge>
                                    </td>
                                    <td class="p-3">
                                        <x-badge type="pill" :variant="$catalogue->is_visible ? 'success' : 'muted'">
                                            {{ $catalogue->is_visible ? lexicon('status_common_Visible', 'Visible') : lexicon('status_common_Hidden', 'Hidden') }}
                                        </x-badge>
                                    </td>
                                    <x-slot:actions>
                                        <x-button type="button"
                                                  variant="secondary"
                                                  size="sm"
                                                  icon="bi-diagram-3"
                                                  :tooltip="lexicon('tooltip_divisions_AssignToCatalogue', 'Link or unlink divisions for this catalogue')"
                                                  @click="openModal('edit', {{ Js::from([
                                                      'id' => $catalogue->id,
                                                      'catalogue_title' => $catalogue->catalogue_title,
                                                      'division_ids' => $assignedDivisionIds,
                                                  ]) }}, 'assignCatalogue')">
                                            {{ lexicon('btn_divisions_AssignDivisions', 'Assign Divisions') }}
                                        </x-button>

                                        <x-button type="button"
                                                  variant="ghost"
                                                  size="sm"
                                                  icon="bi-pencil"
                                                  :tooltip="lexicon('tooltip_divisions_EditCatalogue', 'Edit this division catalogue')"
                                                  @click="openModal('edit', {{ Js::from([
                                                      'id' => $catalogue->id,
                                                      'catalogue_title' => $catalogue->catalogue_title,
                                                      'catalogue_synopsis' => $catalogueSynopsis,
                                                      'is_visible' => (bool) $catalogue->is_visible,
                                                  ]) }}, 'catalogue')">
                                            {{ lexicon('btn_common_Edit', 'Edit') }}
                                        </x-button>

                                        <x-button type="button"
                                                  variant="danger"
                                                  size="sm"
                                                  icon="bi-trash"
                                                  :tooltip="lexicon('tooltip_divisions_DeleteCatalogue', 'Delete this division catalogue')"
                                                  x-data="deleteAction('{{ route('admin.divisions.catalogues.destroy', $catalogue) }}', 'DELETE', '{{ addslashes($catalogue->catalogue_title) }}')"
                                                  @click="confirmDelete()">
                                            {{ lexicon('btn_common_Delete', 'Delete') }}
                                        </x-button>

                                    </x-slot:actions>
                                </x-table>
                            @endforeach
                        </x-table>
                    </div>
                </div>

                <x-slot:bottom>
                    <x-button type="button"
                              variant="secondary"
                              @click="closeModal('catalogue')">
                        {{ lexicon('btn_common_Close', 'Close') }}
                    </x-button>
                </x-slot:bottom>
            </x-modal>

            {{-- MODAL 5: ASSIGN DIVISIONS TO CATALOGUE --}}
            <x-modal show="modals.assignCatalogue.open" onClose="closeModal('assignCatalogue')" maxWidth="max-w-lg">
                <x-slot:top>
                    <div class="cluster-xs">
                        <i class="bi bi-diagram-3 text-accent"></i>
                        <span>{{ lexicon('modal_divisions_AssignCatalogue', 'Assign Divisions to') }}:</span>
                        <span class="text-accent" x-text="modals.assignCatalogue.catalogue_title"></span>
                    </div>
                </x-slot:top>

                <x-meta type="modal" xAction="modals.assignCatalogue.action" xMethod="modals.assignCatalogue.method">
                    <p class="text-xs text-muted m-0">
                        {{ lexicon('msg_divisions_AssignCatalogueHint', 'Tick the divisions that should belong to this catalogue. Unticking a division will unlink it from this catalogue.') }}
                    </p>

                    <div x-ref="assignCatalogueList"
                         class="bg-panel-sub border-panel border-rounded p-4 stack-sm max-h-64 overflow-y-auto">
                        @forelse($divisionsList as $divOpt)
                            <div class="bar-between">
                                <x-metadata type="checkbox"
                                            id="cat_div_{{ $divOpt->id }}"
                                            name="division_ids[]"
                                            :value="$divOpt->id"
                                            xModel="modals.assignCatalogue.division_ids"
                                            :label="$divOpt->division_title" />

                                @if($divOpt->divisionCatalogue)
                                    <x-badge type="pill" variant="muted">
                                        {{ $divOpt->divisionCatalogue->catalogue_title }}
                                    </x-badge>
                                @endif
                            </div>
                        @empty
                            <span class="text-sm text-muted font-italic">
                                {{ lexicon('msg_divisions_Empty', 'No organisational divisions have been created yet.') }}
                            </span>
                        @endforelse
                    </div>

                    <x-slot:bottom>
                        <x-button type="button"
                                  variant="secondary"
                                  :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                                  @click="closeModal('assignCatalogue')">
                            {{ lexicon('btn_common_Cancel', 'Cancel') }}
                        </x-button>

                        <x-button type="submit"
                                  variant="primary"
                                  icon="bi-save"
                                  :tooltip="lexicon('tooltip_divisions_SaveAssignments', 'Save linked divisions for this catalogue')">
                            {{ lexicon('btn_common_Save', 'Save Links') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            </x-modal>
        </div>
    </x-slot:content>
</x-grid-wrapper>
@endsection