{{-- resources/views/admin/books_grid_builder.blade.php --}}
@extends('layouts.app')

@php
    $isEdit = isset($book) && $book->exists;
    $pageTitle = $isEdit
        ? lexicon('admin_books_edit_title', 'Edit Book') . ': ' . $book->book_title
        : lexicon('admin_books_create_title', 'Create New Book');

    $formAction = $isEdit
        ? route('admin.books.update', $book)
        : route('admin.books.store');
    $formMethod = $isEdit ? 'PUT' : 'POST';

    $attachedModules = $isEdit
        ? $book->modules->keyBy('id')
        : collect();

    $selectedGridId = (string) old('grid_id', $book->grid_id ?? ($grids->first()->id ?? ''));

    $gridCellMap = $grids->mapWithKeys(function ($grid): array {
        return [
            (string) $grid->id => $grid->gridModules->map(fn ($cell): array => [
                'id'    => $cell->id,
                'label' => $cell->grid_module_title . ' (' . $cell->column_span . ' cols)',
            ])->values()->all(),
        ];
    })->all();

    $moduleConfigs = [];
    foreach ($modules ?? [] as $mod) {
        $attached = $attachedModules->get($mod->id);
        $rawCfg = $attached?->pivot?->book_config ?? [];
        if (is_string($rawCfg)) {
            $rawCfg = json_decode($rawCfg, true) ?: [];
        }
        $moduleConfigs[(string) $mod->id] = is_array($rawCfg) ? $rawCfg : [];
    }

    $moduleManifests = [];
    foreach ($availableModules ?? [] as $token => $def) {
        $moduleManifests[$token] = is_array($def['fields'] ?? null) ? $def['fields'] : [];
    }

    $builderConfig = [
        'bookId'            => $isEdit ? $book->id : null,
        'expectedUpdatedAt' => $isEdit ? ($book->updated_at?->toIso8601String() ?? '') : '',
        'selectedGridId'    => $selectedGridId,
        'gridCellMap'       => $gridCellMap,
        'moduleConfigs'     => $moduleConfigs,
        'moduleManifests'   => $moduleManifests,
    ];
@endphp

@section('title', $pageTitle)

@section('content')
<div x-data="bookBuilderManager(@js($grids ?? []), @js($modules ?? []), @js($availableModules ?? []), @js($builderConfig))"
     @ajax-success.window="refreshDOM()"
     x-ref="bookBuilderWrapper"
     class="stack-lg">

    <x-grid-wrapper :book="$systemBook">
        {{-- TOP SLOT: Page Header --}}
        <x-slot:top>
            <x-page-header :title="$pageTitle"
                           :subtitle="lexicon('desc_books_grid_builder', 'Configure book metadata, assign a layout grid, and attach or edit modules for each grid cell.')"
                           icon="bi-layout-wtf">
                <x-slot:actions>
                    <x-button href="{{ route('admin.books.index') }}"
                              variant="secondary"
                              size="sm"
                              icon="bi-arrow-left"
                              :tooltip="lexicon('tooltip_books_BackToBooks', 'Return to Books & Grids Manager')">
                        {{ lexicon('btn_books_BackToBooks', 'Back to Books') }}
                    </x-button>

                    @can('manage_books')
                        <x-button type="button"
                                  variant="secondary"
                                  size="sm"
                                  icon="bi-arrow-repeat"
                                  :tooltip="lexicon('tooltip_books_SyncModules', 'Synchronise @ModuleManifest declarations from resources/views/modules')"
                                  @click="syncModules()">
                            <span x-text="isSyncing ? '{{ addslashes(lexicon('msg_common_Syncing', 'Syncing...')) }}' : '{{ addslashes(lexicon('btn_books_SyncModules', 'Sync Modules')) }}'"></span>
                        </x-button>
                    @endcan
                </x-slot:actions>
            </x-page-header>
        </x-slot:top>

        {{-- MIDDLE SLOT: Book Metadata & Module Assignment Form --}}
        <x-slot:middle>
            <div x-ref="booksContent" class="stack-lg">
                <x-meta type="default"
                        :action="$formAction"
                        :method="$formMethod"
                        :loadingTitle="lexicon('msg_books_SavingBook', 'Saving Book Configuration...')">

                    <x-metadata type="hidden"
                                name="expected_updated_at"
                                x-bind:value="expectedUpdatedAt || ''" />

                    {{-- 1. Book Details & Layout Grid --}}
                    <x-tab type="accordion"
                           :title="lexicon('heading_books_DetailsAndGrid', 'Book Details & Layout Grid')"
                           icon="bi-file-earmark-richtext"
                           :is-open="true">
                        <div class="cols-2">
                            <x-metadata type="text"
                                        name="book_title"
                                        id="book_title"
                                        :value="old('book_title', $book->book_title ?? '')"
                                        :label="lexicon('label_books_BookTitle', 'Book Title')"
                                        :placeholder="lexicon('placeholder_books_BookTitle', 'e.g. Ship Manifest')"
                                        :tooltip="lexicon('tooltip_books_BookTitle', 'Display title of this page/book')"
                                        :required="true" />

                            <x-metadata type="text"
                                        name="book_url"
                                        id="book_url"
                                        :value="old('book_url', $book->book_url ?? '')"
                                        :label="lexicon('label_books_BookUrl', 'Route URL Slug')"
                                        :placeholder="lexicon('placeholder_books_BookUrl', '/custom-page')"
                                        :tooltip="lexicon('tooltip_books_BookUrl', 'Leading-slash URL path (leave blank to auto-generate from title)')" />
                        </div>

                        <div class="cols-2">
                            <x-metadata type="select"
                                        name="grid_id"
                                        id="book_grid_id"
                                        xModel="selectedGridId"
                                        :label="lexicon('label_books_LayoutGrid', 'Layout Grid')"
                                        :tooltip="lexicon('tooltip_books_LayoutGrid', 'Choose the 12-column grid layout powering this book')">
                                <option value="">{{ lexicon('opt_books_SelectGrid', '-- Select a Layout Grid --') }}</option>
                                @foreach($grids ?? [] as $grid)
                                    <option value="{{ $grid->id }}" @selected($selectedGridId === (string) $grid->id)>
                                        {{ $grid->grid_title }} ({{ $grid->gridModules->count() }} {{ lexicon('label_books_Cells', 'cells') }})
                                    </option>
                                @endforeach
                            </x-metadata>

                            <div class="flex flex-col justify-end">
                                <x-metadata type="checkbox"
                                            name="is_published"
                                            id="book_is_published"
                                            value="1"
                                            :checked="(bool) old('is_published', $isEdit ? $book->is_published : true)"
                                            :label="lexicon('label_books_IsPublished', 'Published & Publicly Accessible')"
                                            :tooltip="lexicon('tooltip_books_IsPublished', 'Uncheck to keep this book hidden as a draft')" />
                            </div>
                        </div>
                    </x-tab>

                    {{-- 2. Grid Cells & Assigned Modules --}}
                    <x-tab type="accordion"
                           :title="lexicon('heading_books_AssignedModules', 'Grid Cells & Assigned Modules')"
                           icon="bi-grid-1x2"
                           :is-open="true">
                        <x-table type="admin"
                                 :headers="[
                                     lexicon('col_books_Attach', 'Attach'),
                                     lexicon('col_books_Module', 'Module'),
                                     lexicon('col_books_GridCell', 'Grid Cell'),
                                     lexicon('col_books_SortOrder', 'Order'),
                                     lexicon('col_books_Clearance', 'Clearance'),
                                     lexicon('col_books_Visible', 'Visible'),
                                     lexicon('col_common_Actions', 'Actions'),
                                 ]"
                                 :emptyText="lexicon('msg_books_NoModulesAvailable', 'No modules discovered yet. Click Sync Modules above.')">
                            @foreach($modules ?? [] as $module)
                                @php
                                    $attached = $attachedModules->get($module->id);
                                    $isSelected = $attached !== null;
                                    $pivot = $attached?->pivot;
                                    $manifest = $availableModules[$module->module_token] ?? [];
                                    $manifestFields = is_array($manifest['fields'] ?? null) ? $manifest['fields'] : [];

                                    $currentCellId = (string) ($pivot?->grid_module_id ?? '');
                                    $currentSort = (int) ($pivot?->module_sort_order ?? 0);
                                    $currentClearance = (string) ($pivot?->access_clearance ?? '');
                                    $currentVisible = $isSelected ? (bool) ($pivot?->is_visible ?? true) : true;
                                @endphp

                                <x-table type="row"
                                         x-data="{ selected: {{ $isSelected ? 'true' : 'false' }} }">
                                    <td>
                                        <x-metadata type="checkbox"
                                                    :bare="true"
                                                    name="modules[{{ $module->id }}][selected]"
                                                    id="module_selected_{{ $module->id }}"
                                                    value="1"
                                                    xModel="selected"
                                                    :tooltip="lexicon('tooltip_books_AttachModule', 'Attach or detach this module')" />
                                    </td>

                                    <td>
                                        <div class="stack-xs">
                                            <span class="font-bold text-h">{{ $module->module_title }}</span>
                                            <span class="font-mono text-xs text-accent">{{ $module->module_token }}</span>
                                            @if(! empty($manifest['description']))
                                                <span class="text-xs text-muted">{{ $manifest['description'] }}</span>
                                            @endif

                                            {{-- Hidden inputs synced from the Module Content Modal so Save Book persists them --}}
                                            @foreach($manifestFields as $fieldKey => $fieldDef)
                                                <x-metadata type="hidden"
                                                            name="modules[{{ $module->id }}][book_config][{{ $fieldKey }}]"
                                                            x-bind:value="moduleConfigs['{{ $module->id }}']?.['{{ $fieldKey }}'] ?? ''"
                                                            x-bind:disabled="!selected" />
                                            @endforeach
                                        </div>
                                    </td>

                                    <td>
                                        <x-metadata type="select"
                                                    :bare="true"
                                                    name="modules[{{ $module->id }}][grid_module_id]"
                                                    id="module_cell_{{ $module->id }}"
                                                    x-bind:disabled="!selected"
                                                    :tooltip="lexicon('tooltip_books_ModuleCell', 'Assign this module to a grid cell')">
                                            <option value="">{{ lexicon('opt_books_SelectCell', '-- Select Cell --') }}</option>
                                            <template x-for="cell in activeGridCells" :key="cell.id">
                                                <option :value="String(cell.id)"
                                                        :selected="String(cell.id) === '{{ $currentCellId }}'"
                                                        x-text="cell.label"></option>
                                            </template>
                                        </x-metadata>
                                    </td>

                                    <td>
                                        <x-metadata type="number"
                                                    :bare="true"
                                                    name="modules[{{ $module->id }}][module_sort_order]"
                                                    id="module_sort_{{ $module->id }}"
                                                    :value="(string) $currentSort"
                                                    min="0"
                                                    x-bind:disabled="!selected"
                                                    :tooltip="lexicon('tooltip_books_ModuleSort', 'Display order within the assigned grid cell')" />
                                    </td>

                                    <td>
                                        <x-metadata type="select"
                                                    :bare="true"
                                                    name="modules[{{ $module->id }}][access_clearance]"
                                                    id="module_clearance_{{ $module->id }}"
                                                    x-bind:disabled="!selected"
                                                    :tooltip="lexicon('tooltip_books_ModuleClearance', 'Optional Spatie permission required to view this module')">
                                            <option value="">{{ lexicon('opt_books_PublicAccess', 'Public (No Clearance)') }}</option>
                                            @foreach($permissions ?? [] as $perm)
                                                <option value="{{ $perm->name }}" @selected($currentClearance === $perm->name)>
                                                    {{ $perm->name }}
                                                </option>
                                            @endforeach
                                        </x-metadata>
                                    </td>

                                    <td>
                                        <x-metadata type="checkbox"
                                                    :bare="true"
                                                    name="modules[{{ $module->id }}][is_visible]"
                                                    id="module_visible_{{ $module->id }}"
                                                    value="1"
                                                    :checked="$currentVisible"
                                                    x-bind:disabled="!selected"
                                                    :tooltip="lexicon('tooltip_books_ModuleVisible', 'Toggle module visibility on this book')" />
                                    </td>

                                    <x-slot:actions>
                                        @if(! empty($manifestFields))
                                            <x-button type="button"
                                                      variant="primary"
                                                      size="sm"
                                                      icon="bi-pencil-square"
                                                      x-show="selected"
                                                      @click="openModuleContentModal({{ $module->id }}, '{{ addslashes($module->module_title) }}', '{{ addslashes($module->module_token) }}')"
                                                      :tooltip="lexicon('tooltip_books_EditModuleContent', 'Edit this module\'s content and settings')">
                                                {{ lexicon('btn_books_EditContent', 'Edit Content') }}
                                            </x-button>
                                        @endif
                                    </x-slot:actions>
                                </x-table>
                            @endforeach
                        </x-table>
                    </x-tab>

                    <x-slot:bottom>
                        <x-button href="{{ route('admin.books.index') }}"
                                  variant="secondary"
                                  :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and return to Books Manager')">
                            {{ lexicon('btn_common_Cancel', 'Cancel') }}
                        </x-button>
                        <x-button type="submit"
                                  variant="primary"
                                  icon="bi-save"
                                  :tooltip="lexicon('tooltip_books_SaveBook', 'Save book metadata and attached modules')">
                            {{ $isEdit ? lexicon('btn_books_SaveChanges', 'Save Book') : lexicon('btn_books_CreateBook', 'Create Book') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            </div>
        </x-slot:middle>

        {{-- BOTTOM SLOT: Module Content & Settings Modal --}}
        <x-slot:bottom>
            <x-modal show="modals.moduleContent.isOpen" onClose="modals.moduleContent.isOpen = false" maxWidth="4xl">
                <x-slot:top>
                    <div class="stack-xs">
                        <span class="text-lg font-bold text-h" x-text="modals.moduleContent.moduleTitle || '{{ addslashes(lexicon('modal_books_EditModuleContent', 'Edit Module Content')) }}'"></span>
                        <span class="font-mono text-xs text-accent" x-text="modals.moduleContent.moduleToken"></span>
                    </div>
                </x-slot:top>

                <div class="stack-md">
                    <template x-for="field in modals.moduleContent.fields" :key="modals.moduleContent.moduleToken + ':' + field.key">
                        <div class="stack-xs">
                            <label class="text-xs font-bold text-h uppercase text-wider" x-text="field.label"></label>

                            {{-- Rich Text (TipTap) --}}
                            <template x-if="field.type === 'richtext'">
                                <div x-data="tiptapHelper(modals.moduleContent.values[field.key] || '')"
                                     class="w-full">
                                    <x-tt-tb editor="editor" name="module_richtext_content" />
                                </div>
                            </template>

                            {{-- Textarea --}}
                            <template x-if="field.type === 'textarea'">
                                <x-metadata type="textarea"
                                            :bare="true"
                                            rows="5"
                                            xModel="modals.moduleContent.values[field.key]"
                                            :tooltip="lexicon('tooltip_books_ModuleFieldValue', 'Enter the value for this module field')" />
                            </template>

                            {{-- Number --}}
                            <template x-if="field.type === 'number'">
                                <x-metadata type="number"
                                            :bare="true"
                                            xModel="modals.moduleContent.values[field.key]"
                                            :tooltip="lexicon('tooltip_books_ModuleFieldValue', 'Enter the numeric value for this module field')" />
                            </template>

                            {{-- Form Select --}}
                            <template x-if="field.type === 'form_select'">
                                <x-metadata type="select"
                                            :bare="true"
                                            xModel="modals.moduleContent.values[field.key]"
                                            :tooltip="lexicon('tooltip_books_ModuleFieldValue', 'Select a form for this module field')">
                                    <option value="">{{ lexicon('opt_common_SelectForm', '-- Select Form --') }}</option>
                                    @foreach($forms ?? [] as $form)
                                        <option value="{{ $form->id }}">{{ $form->metadata_title }}</option>
                                    @endforeach
                                </x-metadata>
                            </template>

                            {{-- Default Text --}}
                            <template x-if="!['richtext', 'textarea', 'number', 'form_select'].includes(field.type)">
                                <x-metadata type="text"
                                            :bare="true"
                                            xModel="modals.moduleContent.values[field.key]"
                                            :tooltip="lexicon('tooltip_books_ModuleFieldValue', 'Enter the value for this module field')" />
                            </template>
                        </div>
                    </template>
                </div>

                <x-slot:bottom>
                    <x-button type="button"
                              variant="secondary"
                              @click="modals.moduleContent.isOpen = false">
                        {{ lexicon('btn_common_Cancel', 'Cancel') }}
                    </x-button>
                    <x-button type="button"
                              variant="primary"
                              icon="bi-save"
                              @click="saveModuleContent()">
                        {{ lexicon('btn_books_SaveModuleContent', 'Save Content') }}
                    </x-button>
                </x-slot:bottom>
            </x-modal>
        </x-slot:bottom>
    </x-grid-wrapper>
</div>
@endsection