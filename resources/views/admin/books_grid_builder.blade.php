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
    $layoutFlags = $isEdit
        ? $book->resolveLayoutFlags(strict: false)
        : \App\Models\Book::defaultLayoutAttributesForUrl('/custom-page');
    $bookAccessClearance = $isEdit ? $book->accessClearance() : 'public';
    $bookRequiredPermission = $isEdit ? ($book->requiredPermission() ?? '') : '';

    $gridCellMap = $grids->mapWithKeys(function ($grid): array {
        return [
            (string) $grid->id => $grid->gridModules
                ->filter(fn ($cell): bool => strtolower(trim((string) $cell->grid_module_title)) !== 'code')
                ->map(fn ($cell): array => [
                    'id' => $cell->id,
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
        'bookId' => $isEdit ? $book->id : null,
        'expectedUpdatedAt' => $isEdit ? ($book->updated_at?->toIso8601String() ?? '') : '',
        'selectedGridId' => $selectedGridId,
        'navOrientation' => (string) old('nav_orientation', $layoutFlags['nav_orientation']),
        'accessClearance' => (string) old('access_clearance', $bookAccessClearance),
        'gridCellMap' => $gridCellMap,
        'moduleConfigs' => $moduleConfigs,
        'moduleManifests' => $moduleManifests,
    ];
@endphp

@section('title', $pageTitle)

@section('content')
<div x-data="bookBuilderManager(@js($grids ?? []), @js($modules ?? []), @js($availableModules ?? []), @js($builderConfig))"
     @ajax-success.window="refreshDOM()"
     x-ref="bookBuilderWrapper"
     class="stack-lg">

    <x-grid-wrapper :book="$systemBook">
        {{-- 1. Page Header Slot --}}
        <x-slot:page_header>
            <x-page-header
                :title="$pageTitle"
                :subtitle="lexicon('desc_books_grid_builder', 'Configure book metadata, per-page layout flags, two-part access clearance, layout grid, and attached modules.')"
                icon="bi-layout-wtf" />
        </x-slot:page_header>

        {{-- 2. Page Action Slot --}}
        <x-slot:page_action>
            <x-page-action type="bar">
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
            </x-page-action>
        </x-slot:page_action>

        {{-- 3. Content Slot: Book Configuration & Module Assignment Form --}}
        <x-slot:content>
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
                                :placeholder="lexicon('placeholder_books_BookTitle', 'e.g. Archive Manifest')"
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

                    {{-- 2. Per-Page Layout Flags & Two-Part Book Access Clearance --}}
                    <x-tab type="accordion"
                        :title="lexicon('heading_books_LayoutAndClearance', 'Per-Page Layout Flags & Access Clearance')"
                        icon="bi-sliders"
                        :is-open="true">
                        <div class="cols-2">
                            <x-metadata type="select"
                                name="container_width"
                                id="book_container_width"
                                :label="lexicon('label_books_ContainerWidth', 'Container Width')"
                                :tooltip="lexicon('tooltip_books_ContainerWidth', 'Choose edge-to-edge full canvas or centred boxed container')">
                                <option value="w-full" @selected(old('container_width', $layoutFlags['container_width']) === 'w-full')>
                                    {{ lexicon('opt_books_ContainerFull', 'Full Width (w-full)') }}
                                </option>
                                <option value="max-w-container" @selected(old('container_width', $layoutFlags['container_width']) === 'max-w-container')>
                                    {{ lexicon('opt_books_ContainerBoxed', 'Boxed Container (max-w-container)') }}
                                </option>
                            </x-metadata>

                            <x-metadata type="select"
                                name="nav_orientation"
                                id="book_nav_orientation"
                                xModel="bookNavOrientation"
                                :label="lexicon('label_books_NavOrientation', 'Navigation Orientation')"
                                :tooltip="lexicon('tooltip_books_NavOrientation', 'Choose top horizontal bar, vertical rail, or slim icon-only Side Dock')">
                                <option value="horizontal">{{ lexicon('opt_books_NavHorizontal', 'Horizontal Bar') }}</option>
                                <option value="vertical">{{ lexicon('opt_books_NavVertical', 'Vertical Rail') }}</option>
                                <option value="dock">{{ lexicon('opt_books_NavDock', 'Side Dock (Icon Rail)') }}</option>
                            </x-metadata>
                        </div>

                        <div class="cols-2">
                            <div x-show="bookNavOrientation === 'dock'" x-cloak>
                                <x-metadata type="select"
                                    name="dock_edge"
                                    id="book_dock_edge"
                                    :label="lexicon('label_books_DockEdge', 'Side Dock Edge')"
                                    :tooltip="lexicon('tooltip_books_DockEdge', 'Pin the Side Dock rail to the left or right viewport edge')">
                                    <option value="left" @selected(old('dock_edge', $layoutFlags['dock_edge']) === 'left')>
                                        {{ lexicon('opt_books_EdgeLeft', 'Left Edge') }}
                                    </option>
                                    <option value="right" @selected(old('dock_edge', $layoutFlags['dock_edge']) === 'right')>
                                        {{ lexicon('opt_books_EdgeRight', 'Right Edge') }}
                                    </option>
                                </x-metadata>
                            </div>

                            <x-metadata type="select"
                                name="mobile_nav_mode"
                                id="book_mobile_nav_mode"
                                :label="lexicon('label_books_MobileNavMode', 'Mobile Navigation Mode (<768px)')"
                                :tooltip="lexicon('tooltip_books_MobileNavMode', 'Choose floating corner drawer button or fixed bottom icon bar')">
                                <option value="drawer" @selected(old('mobile_nav_mode', $layoutFlags['mobile_nav_mode']) === 'drawer')>
                                    {{ lexicon('opt_books_MobileDrawer', 'Corner Drawer Button') }}
                                </option>
                                <option value="bottom_bar" @selected(old('mobile_nav_mode', $layoutFlags['mobile_nav_mode']) === 'bottom_bar')>
                                    {{ lexicon('opt_books_MobileBottomBar', 'Fixed Bottom Bar') }}
                                </option>
                            </x-metadata>
                        </div>

                        <div class="cols-2">
                            <x-metadata type="select"
                                name="drawer_button_pos"
                                id="book_drawer_button_pos"
                                :label="lexicon('label_books_DrawerButtonPos', 'Drawer Button Position')"
                                :tooltip="lexicon('tooltip_books_DrawerButtonPos', 'Align the Context Drawer trigger at the start or end of navigation')">
                                <option value="start" @selected(old('drawer_button_pos', $layoutFlags['drawer_button_pos']) === 'start')>
                                    {{ lexicon('opt_books_PosStart', 'Start (Left / Top)') }}
                                </option>
                                <option value="end" @selected(old('drawer_button_pos', $layoutFlags['drawer_button_pos']) === 'end')>
                                    {{ lexicon('opt_books_PosEnd', 'End (Right / Bottom)') }}
                                </option>
                            </x-metadata>

                            <x-metadata type="select"
                                name="drawer_open_edge"
                                id="book_drawer_open_edge"
                                :label="lexicon('label_books_DrawerOpenEdge', 'Context Drawer Edge')"
                                :tooltip="lexicon('tooltip_books_DrawerOpenEdge', 'Select the screen boundary the Context Drawer slides from')">
                                <option value="right" @selected(old('drawer_open_edge', $layoutFlags['drawer_open_edge']) === 'right')>
                                    {{ lexicon('opt_books_EdgeRight', 'Right Edge') }}
                                </option>
                                <option value="left" @selected(old('drawer_open_edge', $layoutFlags['drawer_open_edge']) === 'left')>
                                    {{ lexicon('opt_books_EdgeLeft', 'Left Edge') }}
                                </option>
                                <option value="top" @selected(old('drawer_open_edge', $layoutFlags['drawer_open_edge']) === 'top')>
                                    {{ lexicon('opt_books_EdgeTop', 'Top Edge') }}
                                </option>
                                <option value="bottom" @selected(old('drawer_open_edge', $layoutFlags['drawer_open_edge']) === 'bottom')>
                                    {{ lexicon('opt_books_EdgeBottom', 'Bottom Edge') }}
                                </option>
                            </x-metadata>
                        </div>

                        <div class="cols-2 border-t-panel pt-4">
                            <x-metadata type="select"
                                name="access_clearance"
                                id="book_access_clearance"
                                xModel="bookAccessClearance"
                                :label="lexicon('label_books_AudienceClearance', 'Audience Clearance')"
                                :tooltip="lexicon('tooltip_books_AudienceClearance', 'Restrict page viewing to everyone, guests only, or authenticated members')">
                                <option value="public">{{ lexicon('opt_books_AudiencePublic', 'Public (Everyone)') }}</option>
                                <option value="guest">{{ lexicon('opt_books_AudienceGuest', 'Guests Only') }}</option>
                                <option value="auth">{{ lexicon('opt_books_AudienceAuth', 'Authenticated Members Only') }}</option>
                            </x-metadata>

                            <div x-show="bookAccessClearance !== 'guest'">
                                <x-metadata type="select"
                                    name="required_permission"
                                    id="book_required_permission"
                                    :label="lexicon('label_books_RequiredPermission', 'Optional Spatie Permission')"
                                    :tooltip="lexicon('tooltip_books_RequiredPermission', 'Optionally require a specific Spatie permission to open this Book')">
                                    <option value="">{{ lexicon('opt_books_NoExtraPermission', 'None (Audience Only)') }}</option>
                                    @foreach($permissions ?? [] as $perm)
                                        <option value="{{ $perm->name }}" @selected(old('required_permission', $bookRequiredPermission) === $perm->name)>
                                            {{ $perm->name }}
                                        </option>
                                    @endforeach
                                </x-metadata>
                            </div>
                        </div>
                    </x-tab>

                    {{-- 3. Grid Cells & Assigned Modules --}}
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
                                lexicon('col_books_Clearance', 'Audience & Permission'),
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
                                    $currentAudience = (string) ($pivot?->access_clearance ?? 'public');
                                    $currentPermission = (string) ($pivot?->required_permission ?? '');
                                    $currentVisible = $isSelected ? (bool) ($pivot?->is_visible ?? true) : true;
                                @endphp

                                <x-table type="row"
                                    x-data="{ selected: {{ $isSelected ? 'true' : 'false' }}, audience: '{{ addslashes($currentAudience) }}' }">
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
                                        <div class="stack-xs">
                                            <x-metadata type="select"
                                                :bare="true"
                                                name="modules[{{ $module->id }}][access_clearance]"
                                                id="module_clearance_{{ $module->id }}"
                                                xModel="audience"
                                                x-bind:disabled="!selected"
                                                :tooltip="lexicon('tooltip_books_ModuleAudience', 'Select who can see this module (Public, Guests Only, or Members)')">
                                                <option value="public">{{ lexicon('opt_books_AudiencePublic', 'Public (Everyone)') }}</option>
                                                <option value="guest">{{ lexicon('opt_books_AudienceGuest', 'Guests Only') }}</option>
                                                <option value="auth">{{ lexicon('opt_books_AudienceAuth', 'Members Only') }}</option>
                                            </x-metadata>

                                            <div x-show="audience !== 'guest'">
                                                <x-metadata type="select"
                                                    :bare="true"
                                                    name="modules[{{ $module->id }}][required_permission]"
                                                    id="module_permission_{{ $module->id }}"
                                                    x-bind:disabled="!selected || audience === 'guest'"
                                                    :tooltip="lexicon('tooltip_books_ModuleClearance', 'Optional Spatie permission required to view this module')">
                                                    <option value="">{{ lexicon('opt_books_NoExtraPermission', 'None (Audience Only)') }}</option>
                                                    @foreach($permissions ?? [] as $perm)
                                                        <option value="{{ $perm->name }}" @selected($currentPermission === $perm->name)>
                                                            {{ $perm->name }}
                                                        </option>
                                                    @endforeach
                                                </x-metadata>
                                            </div>
                                        </div>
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
                            :tooltip="lexicon('tooltip_books_SaveBook', 'Save book metadata, layout flags, clearance, and attached modules')">
                            {{ $isEdit ? lexicon('btn_books_SaveChanges', 'Save Book') : lexicon('btn_books_CreateBook', 'Create Book') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            </div>
        </x-slot:content>

        {{-- 4. Non-Visual Code Slot: Module Content & Settings Modal --}}
        <x-slot:code>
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
        </x-slot:code>
    </x-grid-wrapper>
</div>
@endsection