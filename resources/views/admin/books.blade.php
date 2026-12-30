{{-- resources/views/admin/books.blade.php --}}
@extends('layouts.app')

@php
    $bookModel = $systemBook ?? $book ?? null;
@endphp

@section('title', lexicon('admin_books_title', $bookModel->book_title ?? 'Books & Grids Manager'))

@section('content')
<div x-data="bookBuilderManager(@js($grids ?? []), @js($modules ?? []), @js($availableModules ?? []))"
     @ajax-success.window="refreshDOM()"
     x-ref="bookBuilderWrapper"
     class="stack-lg">

    <div id="pb-fresh-data"
         class="hidden"
         data-grids='@json($grids ?? [])'
         data-modules='@json($availableModules ?? [])'></div>

    <x-grid-wrapper :book="$bookModel">
        {{-- 1. Page Header Slot --}}
        <x-slot:page_header>
            <x-page-header
                :title="lexicon('admin_books_title', $bookModel->book_title ?? 'Books & Grids Manager')"
                :subtitle="lexicon('desc_admin_books', 'Manage portal books, full-page 7-slot hybrid grids, per-page layout flags, and assigned module manifests.')"
                icon="bi-journal-richtext" />
        </x-slot:page_header>

        {{-- 2. Page Action Slot --}}
        <x-slot:page_action>
            <x-page-action type="bar"
                search="searchQuery"
                search-id="book_search"
                :search-placeholder="lexicon('placeholder_books_Search', 'Search books or grids...')">
                @can('manage_books')
                    <x-button type="button"
                        variant="secondary"
                        size="sm"
                        icon="bi-arrow-repeat"
                        :tooltip="lexicon('tooltip_books_SyncModules', 'Scan resources/views/modules for @ModuleManifest declarations')"
                        @click="syncModules()">
                        <span x-text="isSyncing ? '{{ addslashes(lexicon('msg_common_Syncing', 'Syncing...')) }}' : '{{ addslashes(lexicon('btn_books_SyncModules', 'Sync Modules')) }}'"></span>
                    </x-button>

                    <x-button type="button"
                        variant="secondary"
                        size="sm"
                        icon="bi-grid-3x3-gap"
                        :tooltip="lexicon('tooltip_books_CreateGrid', 'Create a new 12-column layout grid')"
                        @click="openModal('create', {}, 'grid')">
                        {{ lexicon('btn_books_NewGrid', 'New Grid') }}
                    </x-button>

                    <x-button type="button"
                        variant="primary"
                        size="sm"
                        icon="bi-journal-plus"
                        :tooltip="lexicon('tooltip_books_CreateBook', 'Create a new portal book page')"
                        @click="openModal('create', {}, 'book')">
                        {{ lexicon('btn_books_NewBook', 'New Book') }}
                    </x-button>
                @endcan
            </x-page-action>
        </x-slot:page_action>

        {{-- 3. Content Slot --}}
        <x-slot:content>
            <div x-ref="booksContent" class="stack-lg">
                @if(isset($books))
                    <x-tab type="accordion"
                        :title="lexicon('heading_books_PortalBooks', 'Portal Books')"
                        icon="bi-journals"
                        :open="true">
                        <div x-ref="booksTableContent">
                            <x-table type="admin"
                                :headers="[
                                    lexicon('col_books_Title', 'Book Title'),
                                    lexicon('col_books_Url', 'Route URL'),
                                    lexicon('col_books_Grid', 'Assigned Grid'),
                                    lexicon('col_books_LayoutProfile', 'Layout Profile'),
                                    lexicon('col_books_Clearance', 'Clearance'),
                                    lexicon('col_common_Status', 'Status'),
                                    lexicon('col_common_Actions', 'Actions'),
                                ]"
                                :emptyText="lexicon('msg_books_NoBooksFound', 'No portal books configured.')">
                                @foreach($books as $bItem)
                                    @php
                                        $liveBookUrl = $bItem->book_url === '/'
                                            ? url('/')
                                            : url('/' . ltrim($bItem->book_url, '/'));
                                        $flags = $bItem->resolveLayoutFlags(strict: false);
                                        $bookAudience = $bItem->accessClearance();
                                        $bookPerm = $bItem->requiredPermission() ?? '';
                                    @endphp
                                    <x-table type="row"
                                        data-search-item
                                        data-book-item
                                        data-id="{{ $bItem->id }}"
                                        data-book_title="{{ $bItem->book_title }}"
                                        data-book_url="{{ $bItem->book_url }}"
                                        x-show="isItemVisible({{ $bItem->id }})">
                                        <td class="font-bold text-h">{{ $bItem->book_title }}</td>
                                        <td class="font-mono text-xs text-accent">/{{ ltrim($bItem->book_url, '/') }}</td>
                                        <td class="text-sm text-muted">{{ $bItem->grid?->grid_title ?? lexicon('label_common_Unassigned', 'Unassigned') }}</td>
                                        <td>
                                            <div class="cluster-xs">
                                                <x-badge type="pill" variant="muted">
                                                    {{ $flags['container_width'] === 'w-full' ? lexicon('opt_books_FullWidthShort', 'Full') : lexicon('opt_books_BoxedShort', 'Boxed') }}
                                                </x-badge>
                                                <x-badge type="pill" variant="info">
                                                    {{ ucfirst($flags['nav_orientation']) }}
                                                </x-badge>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="cluster-xs">
                                                <x-badge type="pill" :variant="$bookAudience === 'public' ? 'muted' : ($bookAudience === 'guest' ? 'warning' : 'primary')">
                                                    {{ ucfirst($bookAudience) }}
                                                </x-badge>
                                                @if($bookPerm !== '')
                                                    <x-badge type="pill" variant="info">{{ $bookPerm }}</x-badge>
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            <x-badge type="pill" :variant="$bItem->is_published ? 'success' : 'warning'">
                                                {{ $bItem->is_published ? lexicon('status_common_Published', 'Published') : lexicon('status_common_Draft', 'Draft') }}
                                            </x-badge>
                                        </td>
                                        <x-slot:actions>
                                            @if($bItem->is_published)
                                                <x-button href="{{ $liveBookUrl }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    variant="ghost"
                                                    size="sm"
                                                    icon="bi-box-arrow-up-right"
                                                    :tooltip="lexicon('tooltip_books_ViewLive', 'Open published book in a new tab')">
                                                    {{ lexicon('btn_books_ViewLive', 'View Live') }}
                                                </x-button>
                                            @endif

                                            <x-button href="{{ route('admin.books.edit', $bItem) }}"
                                                variant="secondary"
                                                size="sm"
                                                icon="bi-layout-wtf"
                                                :tooltip="lexicon('tooltip_books_OpenGridBuilder', 'Open visual grid & module builder')">
                                                {{ lexicon('btn_books_Builder', 'Builder') }}
                                            </x-button>

                                            <x-button type="button"
                                                variant="ghost"
                                                size="sm"
                                                icon="bi-pencil"
                                                :tooltip="lexicon('tooltip_books_EditBook', 'Edit book properties and layout flags')"
                                                @click="openModal('edit', {{ Js::from([
                                                    'id' => $bItem->id,
                                                    'book_title' => $bItem->book_title,
                                                    'book_url' => $bItem->book_url,
                                                    'grid_id' => $bItem->grid_id,
                                                    'is_published' => (bool) $bItem->is_published,
                                                    'expected_updated_at' => $bItem->updated_at?->toIso8601String() ?? '',
                                                    'container_width' => $flags['container_width'],
                                                    'nav_orientation' => $flags['nav_orientation'],
                                                    'dock_edge' => $flags['dock_edge'],
                                                    'mobile_nav_mode' => $flags['mobile_nav_mode'],
                                                    'drawer_button_pos' => $flags['drawer_button_pos'],
                                                    'drawer_open_edge' => $flags['drawer_open_edge'],
                                                    'access_clearance' => $bookAudience,
                                                    'required_permission' => $bookPerm,
                                                ]) }}, 'book')">
                                                {{ lexicon('btn_common_Edit', 'Edit') }}
                                            </x-button>

                                                    <x-button type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        icon="bi-copy"
                                                        :tooltip="lexicon('tooltip_books_CloneBook', 'Clone this book and its module layout as a new draft')"
                                                        @click="cloneBook({{ $bItem->id }}, '{{ addslashes($bItem->book_title) }}')">
                                                        {{ lexicon('btn_books_Clone', 'Clone') }}
                                                    </x-button>

                                                    <x-button type="button"
                                                        variant="danger"
                                                        size="sm"
                                                        icon="bi-trash"
                                                        :delete-url="route('admin.books.destroy', $bItem)"
                                                :delete-name="$bItem->book_title"
                                                :tooltip="lexicon('tooltip_books_DeleteBook', 'Delete this book')">
                                                {{ lexicon('btn_common_Delete', 'Delete') }}
                                            </x-button>
                                        </x-slot:actions>
                                    </x-table>
                                @endforeach
                            </x-table>
                        </div>
                    </x-tab>
                @endif

                @if(! empty($grids))
                    <x-tab type="accordion"
                        :title="lexicon('heading_books_HybridGrids', 'Hybrid Layout Grids')"
                        icon="bi-grid-1x2"
                        :open="true">
                        <div x-ref="gridsTableContent">
                            <x-table type="admin"
                                :headers="[
                                    lexicon('col_grids_Title', 'Grid Title'),
                                    lexicon('col_grids_Synopsis', 'Synopsis'),
                                    lexicon('col_grids_Cells', 'Grid Slots'),
                                    lexicon('col_common_Actions', 'Actions'),
                                ]"
                                :emptyText="lexicon('msg_grids_NoGridsFound', 'No layout grids configured.')">
                                @foreach($grids as $gItem)
                                    @php
                                        $gId = is_array($gItem) ? ($gItem['id'] ?? '') : $gItem->id;
                                        $gTitle = is_array($gItem) ? ($gItem['grid_title'] ?? '') : $gItem->grid_title;
                                        $gSynopsis = is_array($gItem) ? ($gItem['grid_synopsis'] ?? '') : $gItem->grid_synopsis;
                                        $gUpdatedAt = is_array($gItem)
                                            ? (string) ($gItem['updated_at'] ?? '')
                                            : ($gItem->updated_at?->toIso8601String() ?? '');
                                        $gModules = is_array($gItem)
                                            ? ($gItem['grid_modules'] ?? [])
                                            : ($gItem->gridModules
                                                ? $gItem->gridModules
                                                    ->filter(fn ($gm) => strtolower(trim((string) $gm->grid_module_title)) !== 'code')
                                                    ->map(fn ($gm) => [
                                                        'id' => $gm->id,
                                                        'grid_module_title' => $gm->grid_module_title,
                                                        'column_span' => (int) ($gm->column_span ?? 12),
                                                        'row_span' => (int) ($gm->row_span ?? 1),
                                                    ])->values()->all()
                                                : []);
                                    @endphp
                                    <x-table type="row"
                                        data-search-item
                                        data-grid-item
                                        data-id="{{ $gId }}"
                                        data-grid_title="{{ $gTitle }}"
                                        x-show="isItemVisible({{ (int) $gId }})">
                                        <td class="font-bold text-h">{{ $gTitle }}</td>
                                        <td class="text-sm text-muted">{{ $gSynopsis ?: '—' }}</td>
                                        <td>
                                            <div class="cluster-xs">
                                                @forelse($gModules as $gmCell)
                                                    <x-badge type="pill" variant="info">
                                                        {{ $gmCell['grid_module_title'] }} ({{ $gmCell['column_span'] }}×{{ $gmCell['row_span'] }})
                                                    </x-badge>
                                                @empty
                                                    <span class="text-xs text-muted font-italic">{{ lexicon('msg_grids_NoCells', 'No slots defined') }}</span>
                                                @endforelse
                                            </div>
                                        </td>
                                        <x-slot:actions>
                                            <x-button type="button"
                                                variant="ghost"
                                                size="sm"
                                                icon="bi-pencil"
                                                :tooltip="lexicon('tooltip_grids_EditGrid', 'Edit grid template and slot layout')"
                                                @click="openModal('edit', {{ Js::from([
                                                    'id' => $gId,
                                                    'grid_title' => $gTitle,
                                                    'grid_synopsis' => $gSynopsis,
                                                    'grid_modules' => $gModules,
                                                    'expected_updated_at' => $gUpdatedAt,
                                                ]) }}, 'grid')">
                                                {{ lexicon('btn_common_Edit', 'Edit') }}
                                            </x-button>

                                            <x-button type="button"
                                                variant="danger"
                                                size="sm"
                                                icon="bi-trash"
                                                delete-url="/admin/grids/{{ $gId }}"
                                                :delete-name="$gTitle"
                                                :tooltip="lexicon('tooltip_grids_DeleteGrid', 'Delete grid template')">
                                                {{ lexicon('btn_common_Delete', 'Delete') }}
                                            </x-button>
                                        </x-slot:actions>
                                    </x-table>
                                @endforeach
                            </x-table>
                        </div>
                    </x-tab>
                @endif
            </div>
        </x-slot:content>

        {{-- 4. Non-Visual Code Slot: Modals --}}
        <x-slot:code>
            {{-- MODAL: CREATE / EDIT BOOK (WITH LAYOUT FLAGS & TWO-PART CLEARANCE) --}}
            <x-modal show="modals.book.isOpen" onClose="closeModal('book')" maxWidth="max-w-4xl">
                <x-slot:top>
                    <span x-text="modals.book.mode === 'edit'
                        ? '{{ addslashes(lexicon('modal_books_EditBook', 'Edit Book')) }}'
                        : '{{ addslashes(lexicon('modal_books_CreateBook', 'Create New Book')) }}'"></span>
                </x-slot:top>

                <x-meta type="modal" xAction="modals.book.action" xMethod="modals.book.method">
                    <x-metadata type="hidden"
                        name="expected_updated_at"
                        x-bind:value="modals.book.expected_updated_at || ''" />

                    <div class="cols-2">
                        <x-metadata type="text"
                            name="book_title"
                            xModel="modals.book.book_title"
                            :label="lexicon('label_books_BookTitle', 'Book Title')"
                            :tooltip="lexicon('tooltip_books_BookTitle', 'Display title of the book page')"
                            :required="true" />

                        <x-metadata type="text"
                            name="book_url"
                            xModel="modals.book.book_url"
                            :label="lexicon('label_books_BookUrl', 'Route URL Slug')"
                            :tooltip="lexicon('tooltip_books_BookUrl', 'Relative URL path (e.g. roster, wiki, or / for home)')"
                            :required="true" />
                    </div>

                    <div class="cols-2">
                        <x-metadata type="select"
                            name="grid_id"
                            xModel="modals.book.grid_id"
                            :label="lexicon('label_books_AssignedGrid', 'Assigned Layout Grid')"
                            :tooltip="lexicon('tooltip_books_AssignedGrid', 'Select the 12-column hybrid grid for this book')">
                            <option value="">{{ lexicon('option_common_SelectGrid', '— Select Grid —') }}</option>
                            @foreach($grids ?? [] as $gridOpt)
                                @php
                                    $optId = is_array($gridOpt) ? ($gridOpt['id'] ?? '') : $gridOpt->id;
                                    $optTitle = is_array($gridOpt) ? ($gridOpt['grid_title'] ?? '') : $gridOpt->grid_title;
                                @endphp
                                <option value="{{ $optId }}">{{ $optTitle }}</option>
                            @endforeach
                        </x-metadata>

                        <div class="flex flex-col justify-end">
                            <x-metadata type="checkbox"
                                name="is_published"
                                value="1"
                                xModel="modals.book.is_published"
                                :label="lexicon('label_books_IsPublished', 'Published & Publicly Accessible')"
                                :tooltip="lexicon('tooltip_books_IsPublished', 'Toggle whether visitors can view this book')" />
                        </div>
                    </div>

                    {{-- Per-Page Layout Flags --}}
                    <x-tab type="sub" :title="lexicon('heading_books_LayoutFlags', 'Per-Page Layout Flags')" icon="bi-sliders">
                        <div class="cols-2">
                            <x-metadata type="select"
                                name="container_width"
                                xModel="modals.book.container_width"
                                :label="lexicon('label_books_ContainerWidth', 'Container Width')"
                                :tooltip="lexicon('tooltip_books_ContainerWidth', 'Choose edge-to-edge full canvas or centred boxed container')">
                                <option value="w-full">{{ lexicon('opt_books_ContainerFull', 'Full Width (w-full)') }}</option>
                                <option value="max-w-container">{{ lexicon('opt_books_ContainerBoxed', 'Boxed Container (max-w-container)') }}</option>
                            </x-metadata>

                            <x-metadata type="select"
                                name="nav_orientation"
                                xModel="modals.book.nav_orientation"
                                :label="lexicon('label_books_NavOrientation', 'Navigation Orientation')"
                                :tooltip="lexicon('tooltip_books_NavOrientation', 'Choose top horizontal bar, vertical rail, or slim icon-only Side Dock')">
                                <option value="horizontal">{{ lexicon('opt_books_NavHorizontal', 'Horizontal Bar') }}</option>
                                <option value="vertical">{{ lexicon('opt_books_NavVertical', 'Vertical Rail') }}</option>
                                <option value="dock">{{ lexicon('opt_books_NavDock', 'Side Dock (Icon Rail)') }}</option>
                            </x-metadata>
                        </div>

                        <div class="cols-2">
                            <div x-show="modals.book.nav_orientation === 'dock'" x-cloak>
                                <x-metadata type="select"
                                    name="dock_edge"
                                    xModel="modals.book.dock_edge"
                                    :label="lexicon('label_books_DockEdge', 'Side Dock Edge')"
                                    :tooltip="lexicon('tooltip_books_DockEdge', 'Pin the Side Dock rail to the left or right viewport edge')">
                                    <option value="left">{{ lexicon('opt_books_EdgeLeft', 'Left Edge') }}</option>
                                    <option value="right">{{ lexicon('opt_books_EdgeRight', 'Right Edge') }}</option>
                                </x-metadata>
                            </div>

                            <x-metadata type="select"
                                name="mobile_nav_mode"
                                xModel="modals.book.mobile_nav_mode"
                                :label="lexicon('label_books_MobileNavMode', 'Mobile Navigation Mode (<768px)')"
                                :tooltip="lexicon('tooltip_books_MobileNavMode', 'Choose floating corner drawer button or fixed bottom icon bar')">
                                <option value="drawer">{{ lexicon('opt_books_MobileDrawer', 'Corner Drawer Button') }}</option>
                                <option value="bottom_bar">{{ lexicon('opt_books_MobileBottomBar', 'Fixed Bottom Bar') }}</option>
                            </x-metadata>
                        </div>

                        <div class="cols-2">
                            <x-metadata type="select"
                                name="drawer_button_pos"
                                xModel="modals.book.drawer_button_pos"
                                :label="lexicon('label_books_DrawerButtonPos', 'Drawer Button Position')"
                                :tooltip="lexicon('tooltip_books_DrawerButtonPos', 'Align the Context Drawer trigger at the start or end of navigation')">
                                <option value="start">{{ lexicon('opt_books_PosStart', 'Start (Left / Top)') }}</option>
                                <option value="end">{{ lexicon('opt_books_PosEnd', 'End (Right / Bottom)') }}</option>
                            </x-metadata>

                            <x-metadata type="select"
                                name="drawer_open_edge"
                                xModel="modals.book.drawer_open_edge"
                                :label="lexicon('label_books_DrawerOpenEdge', 'Context Drawer Edge')"
                                :tooltip="lexicon('tooltip_books_DrawerOpenEdge', 'Select the screen boundary the Context Drawer slides from')">
                                <option value="right">{{ lexicon('opt_books_EdgeRight', 'Right Edge') }}</option>
                                <option value="left">{{ lexicon('opt_books_EdgeLeft', 'Left Edge') }}</option>
                                <option value="top">{{ lexicon('opt_books_EdgeTop', 'Top Edge') }}</option>
                                <option value="bottom">{{ lexicon('opt_books_EdgeBottom', 'Bottom Edge') }}</option>
                            </x-metadata>
                        </div>
                    </x-tab>

                    {{-- Two-Part Book Access Clearance --}}
                    <x-tab type="sub" :title="lexicon('heading_books_AccessClearance', 'Book Access Clearance')" icon="bi-shield-lock">
                        <div class="cols-2">
                            <x-metadata type="select"
                                name="access_clearance"
                                xModel="modals.book.access_clearance"
                                :label="lexicon('label_books_AudienceClearance', 'Audience Clearance')"
                                :tooltip="lexicon('tooltip_books_AudienceClearance', 'Restrict page viewing to everyone, guests only, or authenticated members')">
                                <option value="public">{{ lexicon('opt_books_AudiencePublic', 'Public (Everyone)') }}</option>
                                <option value="guest">{{ lexicon('opt_books_AudienceGuest', 'Guests Only') }}</option>
                                <option value="auth">{{ lexicon('opt_books_AudienceAuth', 'Authenticated Members Only') }}</option>
                            </x-metadata>

                            <div x-show="modals.book.access_clearance !== 'guest'">
                                <x-metadata type="select"
                                    name="required_permission"
                                    xModel="modals.book.required_permission"
                                    :label="lexicon('label_books_RequiredPermission', 'Optional Spatie Permission')"
                                    :tooltip="lexicon('tooltip_books_RequiredPermission', 'Optionally require a specific Spatie permission to open this Book')">
                                    <option value="">{{ lexicon('opt_books_NoExtraPermission', 'None (Audience Only)') }}</option>
                                    @foreach($permissions ?? [] as $perm)
                                        <option value="{{ $perm->name }}">{{ $perm->name }}</option>
                                    @endforeach
                                </x-metadata>
                            </div>
                        </div>
                    </x-tab>

                    <x-slot:bottom>
                        <x-button type="button"
                            variant="secondary"
                            :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                            @click="closeModal('book')">
                            {{ lexicon('btn_common_Cancel', 'Cancel') }}
                        </x-button>
                        <x-button type="submit"
                            variant="primary"
                            icon="bi-save"
                            :tooltip="lexicon('tooltip_common_Save', 'Save book changes')">
                            {{ lexicon('btn_common_Save', 'Save Book') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            </x-modal>

            {{-- MODAL: CREATE / EDIT GRID (WITH 7-SLOT SHELL TILES & SLOT REPEATER) --}}
            <x-modal show="modals.grid.isOpen" onClose="closeModal('grid')" maxWidth="4xl">
                <x-slot:top>
                    <span x-text="modals.grid.mode === 'edit'
                        ? '{{ addslashes(lexicon('modal_grids_EditGrid', 'Edit Layout Grid')) }}'
                        : '{{ addslashes(lexicon('modal_grids_CreateGrid', 'Create Layout Grid')) }}'"></span>
                </x-slot:top>

                <x-meta type="modal" xAction="modals.grid.action" xMethod="modals.grid.method">
                    <x-metadata type="hidden"
                        name="expected_updated_at"
                        x-bind:value="modals.grid.expected_updated_at || ''" />

                    <div class="cols-2">
                        <x-metadata type="text"
                            name="grid_title"
                            xModel="modals.grid.grid_title"
                            :label="lexicon('label_grids_GridTitle', 'Grid Title')"
                            :tooltip="lexicon('tooltip_grids_GridTitle', 'Unique title for this 12-column hybrid grid')"
                            :required="true" />

                        <x-metadata type="text"
                            name="grid_synopsis"
                            xModel="modals.grid.grid_synopsis"
                            :label="lexicon('label_grids_GridSynopsis', 'Grid Synopsis')"
                            :tooltip="lexicon('tooltip_grids_GridSynopsis', 'Brief description of this grid layout structure')" />
                    </div>

                    {{-- Grid Cells / Named Shell Slot Topology Editor --}}
                    <x-tab type="sub">
                        <div class="bar-between border-b-panel pb-2">
                            <div class="stack-xs">
                                <span class="text-xs font-bold text-h uppercase text-wider">
                                    {{ lexicon('label_grids_CellStructure', '7-Slot Shell & Grid Cell Topology (12-Column Matrix)') }}
                                </span>
                                <span class="text-xs text-muted">
                                    {{ lexicon('hint_grids_CellStructure', 'Toggle canonical shell slots (header, nav, page_header, page_action, content, footer) or add custom sidebar/content cells. Non-visual code slots stay outside the Grid automatically.') }}
                                </span>
                            </div>

                            <div class="cluster-xs">
                                <x-button type="button"
                                    variant="ghost"
                                    size="sm"
                                    icon="bi-layout-wtf"
                                    :tooltip="lexicon('tooltip_grids_PresetSevenSlot', 'Populate the canonical 6 visual shell slots')"
                                    @click="applySevenSlotPreset()">
                                    {{ lexicon('btn_grids_PresetSevenSlot', '7-Slot Shell Preset') }}
                                </x-button>

                                <x-button type="button"
                                    variant="secondary"
                                    size="sm"
                                    icon="bi-plus-lg"
                                    :tooltip="lexicon('tooltip_grids_AddCell', 'Append a new custom grid cell slot')"
                                    @click="addGridModule()">
                                    {{ lexicon('btn_grids_AddCell', 'Add Grid Cell') }}
                                </x-button>
                            </div>
                        </div>

                        {{-- Visual Quick-Toggle Shell Slot Tiles --}}
                        <div class="cluster-xs pt-2">
                            <template x-for="slotKey in shellSlots" :key="slotKey">
                                <button type="button"
                                        @click="toggleShellSlot(slotKey)"
                                        class="p-btn-sm text-xs font-bold border-rounded-sm cursor-pointer transition-colors"
                                        :class="hasShellSlot(slotKey) ? 'bg-primary text-h border-accent' : 'bg-secondary text-btn-secondary border-secondary'">
                                    <i class="bi" :class="hasShellSlot(slotKey) ? 'bi-check2-square' : 'bi-plus-square'" aria-hidden="true"></i>
                                    <span x-text="slotKey"></span>
                                </button>
                            </template>
                        </div>

                        <div class="stack-sm pt-2">
                            <template x-for="(cell, idx) in modals.grid.grid_modules" :key="idx">
                                <div class="bg-panel-body border-panel border-rounded p-3 grid grid-cols-12 gap-sm items-end">
                                    <x-metadata type="hidden"
                                        x-bind:name="'grid_modules[' + idx + '][id]'"
                                        x-bind:value="cell.id || ''" />

                                    <div class="col-span-5">
                                        <x-metadata type="text"
                                            x-bind:name="'grid_modules[' + idx + '][grid_module_title]'"
                                            xModel="cell.grid_module_title"
                                            :label="lexicon('label_grids_SlotName', 'Slot / Cell Title')"
                                            placeholder="e.g. header, nav, page_header, page_action, content, footer"
                                            :required="true" />
                                    </div>

                                    <div class="col-span-3">
                                        <x-metadata type="select"
                                            x-bind:name="'grid_modules[' + idx + '][column_span]'"
                                            x-model.number="cell.column_span"
                                            :label="lexicon('label_grids_ColumnSpan', 'Column Span (1–12)')">
                                            @for($col = 1; $col <= 12; $col++)
                                                <option value="{{ $col }}">{{ $col }} / 12 {{ Str::plural('Col', $col) }}</option>
                                            @endfor
                                        </x-metadata>
                                    </div>

                                    <div class="col-span-3">
                                        <x-metadata type="number"
                                            min="1"
                                            max="12"
                                            x-bind:name="'grid_modules[' + idx + '][row_span]'"
                                            x-model.number="cell.row_span"
                                            :label="lexicon('label_grids_RowSpan', 'Row Span')" />
                                    </div>

                                    <div class="col-span-1 flex flex-row justify-end">
                                        <x-button type="button"
                                            variant="danger"
                                            size="sm"
                                            icon="bi-trash"
                                            x-show="modals.grid.grid_modules.length > 1"
                                            :tooltip="lexicon('tooltip_grids_RemoveCell', 'Remove this grid cell slot')"
                                            @click="removeGridModule(idx)" />
                                    </div>
                                </div>
                            </template>
                        </div>
                    </x-tab>

                    <x-slot:bottom>
                        <x-button type="button"
                            variant="secondary"
                            :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                            @click="closeModal('grid')">
                            {{ lexicon('btn_common_Cancel', 'Cancel') }}
                        </x-button>
                        <x-button type="submit"
                            variant="primary"
                            icon="bi-save"
                            :tooltip="lexicon('tooltip_common_Save', 'Save grid changes')">
                            {{ lexicon('btn_common_Save', 'Save Grid') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            </x-modal>
        </x-slot:code>
    </x-grid-wrapper>
</div>
@endsection