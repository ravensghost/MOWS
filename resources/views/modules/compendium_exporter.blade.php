{{-- resources/views/modules/compendium_exporter.blade.php --}}
{{-- @WidgetManifest({ "name": "Starter-Pack Compendium Exporter", "description": "Master Site-only starter-pack .zip compiler, granular JSON manifest exporter, and universe preset registry manager.", "icon": "bi-box-seam", "hidden": true, "fields": { "title": { "type": "text", "label": "Module Title", "default": "Starter-Pack Compendium Exporter" } } }) --}}
@php
    $rawOptions = $moduleSettings
        ?? $module?->pivot?->book_config
        ?? $module?->pivot?->instance_options
        ?? $widget?->pivot?->instance_options
        ?? [];
    $options = is_string($rawOptions) ? (json_decode($rawOptions, true) ?: []) : (is_array($rawOptions) ? $rawOptions : []);

    $rawTitle = trim((string) ($options['title'] ?? ''));
    $title = $rawTitle !== '' ? $rawTitle : lexicon('label_Compendium_DefaultTitle', 'Starter-Pack Compendium Exporter');

    $user = auth()->user();
    $canExport = auth()->check() && $user && (
        $user->role === 'webmaster'
        || (method_exists($user, 'hasRole') && $user->hasRole('webmaster'))
        || $user->can('manage_configurations')
        || $user->can('manage_settings')
    );

    $allPresets = collect();
    if ($canExport && \Illuminate\Support\Facades\Schema::hasTable('compendium_presets')) {
        $allPresets = \App\Models\CompendiumPreset::ordered()->get();
    }

    $activePresets = $allPresets->where('is_active', true)->values();
    $defaultPresetSlug = $activePresets->first()?->preset_slug ?? 'blank';

    $installedSkins = collect();
    if ($canExport && \Illuminate\Support\Facades\Schema::hasTable('thematic_bindings')) {
        $installedSkins = \App\Models\ThematicBinding::orderBy('binding_title')->get(['directory_name', 'binding_title']);
    }

    $granularDomains = [
        ['key' => 'divisions', 'icon' => 'bi-diagram-3', 'label' => lexicon('btn_Compendium_Divisions', 'Divisions'), 'tooltip' => lexicon('tooltip_Compendium_ExportDivisions', 'Export Divisions & Assignments JSON manifest')],
        ['key' => 'insignia', 'icon' => 'bi-shield-check', 'label' => lexicon('btn_Compendium_Insignia', 'Insignia'), 'tooltip' => lexicon('tooltip_Compendium_ExportInsignia', 'Export Insignia Catalogues JSON manifest')],
        ['key' => 'distinctions', 'icon' => 'bi-award', 'label' => lexicon('btn_Compendium_Distinctions', 'Distinctions'), 'tooltip' => lexicon('tooltip_Compendium_ExportDistinctions', 'Export Distinctions & Catalogues JSON manifest')],
        ['key' => 'lineages', 'icon' => 'bi-people', 'label' => lexicon('btn_Compendium_Lineages', 'Lineages'), 'tooltip' => lexicon('tooltip_Compendium_ExportLineages', 'Export Lineage Catalogues JSON manifest')],
        ['key' => 'chronological_engines', 'icon' => 'bi-clock-history', 'label' => lexicon('btn_Compendium_ChronologicalEngines', 'Chronological Engines'), 'tooltip' => lexicon('tooltip_Compendium_ExportChronologicalEngines', 'Export Chronological Engines JSON manifest')],
        ['key' => 'metadata', 'icon' => 'bi-ui-radios', 'label' => lexicon('btn_Compendium_Metadata', 'Metadata'), 'tooltip' => lexicon('tooltip_Compendium_ExportMetadata', 'Export Petition & Persona Metadata JSON manifest')],
        ['key' => 'configurations', 'icon' => 'bi-sliders', 'label' => lexicon('btn_Compendium_Configurations', 'Configurations'), 'tooltip' => lexicon('tooltip_Compendium_ExportConfigurations', 'Export Safe Configurations & Comms Templates JSON manifest')],
        ['key' => 'lexicon_overrides', 'icon' => 'bi-book', 'label' => lexicon('btn_Compendium_LexiconOverrides', 'Lexicon Overrides'), 'tooltip' => lexicon('tooltip_Compendium_ExportLexiconOverrides', 'Export UI Terminology Overrides JSON manifest')],
        ['key' => 'conlangs', 'icon' => 'bi-translate', 'label' => lexicon('btn_Compendium_Conlangs', 'Conlangs'), 'tooltip' => lexicon('tooltip_Compendium_ExportConlangs', 'Export Conlang Profiles & Dialect Vocabulary JSON manifest')],
        ['key' => 'codex', 'icon' => 'bi-journal-bookmark', 'label' => lexicon('btn_Compendium_Codex', 'Codex'), 'tooltip' => lexicon('tooltip_Compendium_ExportCodex', 'Export Encyclopedia Codex JSON manifest')],
        ['key' => 'schematics', 'icon' => 'bi-map', 'label' => lexicon('btn_Compendium_Schematics', 'Schematics'), 'tooltip' => lexicon('tooltip_Compendium_ExportSchematics', 'Export Spatial Atlas Schematics JSON manifest')],
        ['key' => 'credits', 'icon' => 'bi-card-checklist', 'label' => lexicon('btn_Compendium_Credits', 'Portrait Credits'), 'tooltip' => lexicon('tooltip_Compendium_ExportCredits', 'Export Portrait Attribution Credits JSON manifest')],
    ];
@endphp

@if($canExport)
    <div x-data="compendiumExporterManager(@js($defaultPresetSlug))"
         @ajax-success.window="refreshDOM()"
         x-ref="compendiumExporterWrapper"
         class="flex flex-col gap-lg w-full">

        {{-- ACCORDION 1: Starter-Pack Compiler & Granular Export Toolbox --}}
        <x-tab type="accordion"
               :title="$title"
               icon="bi-box-seam"
               :open="true">
            <x-slot:top>
                <x-badge type="pill"
                         variant="info"
                         icon="bi-hdd-network"
                         :tooltip="lexicon('tooltip_Compendium_InodeOptimised', 'Selectively bundles only mapped .woff2 fonts and assets for 30,000 inode compliance')">
                    {{ lexicon('label_Compendium_InodeSafe', '30k Inode Optimised') }}
                </x-badge>

                <x-button type="button"
                          variant="primary"
                          size="sm"
                          icon="bi-plus-lg"
                          :tooltip="lexicon('tooltip_Compendium_AddPreset', 'Add a new universe starter-pack preset to the registry')"
                          @click="openModal('create')">
                    + {{ lexicon('btn_Compendium_AddPreset', 'New Preset') }}
                </x-button>
            </x-slot:top>

            <div class="grid grid-cols-1 md-grid-cols-2 gap-md w-full">
                {{-- Full Starter-Pack .ZIP Compiler --}}
                <x-tab type="sub"
                       :title="lexicon('label_Compendium_FullPackageHeading', 'Compile Starter-Pack Compendium (.zip)')"
                       icon="bi-file-earmark-zip">
                    <x-meta action="/admin/compendium/export"
                            method="POST"
                            :ajax="false">
                        <div class="flex flex-col gap-md w-full">
                            <x-metadata type="select"
                                        name="preset"
                                        id="compendium_preset_select"
                                        :label="lexicon('label_Compendium_SelectPreset', 'Universe Starter-Pack Preset')"
                                        xModel="preset"
                                        :tooltip="lexicon('tooltip_Compendium_SelectPreset', 'Choose the preset recipe governing bundled skins, fonts, assets, and scoped seed manifests')">
                                @if($activePresets->isEmpty())
                                    <option value="blank">{{ lexicon('label_Compendium_PresetBlank', 'Blank Core Engine (Default Binding)') }}</option>
                                @else
                                    @foreach($activePresets as $activePreset)
                                        <option value="{{ $activePreset->preset_slug }}">
                                            {{ $activePreset->display_name }}
                                            @if($activePreset->faction_era_tag)
                                                — {{ $activePreset->faction_era_tag }}
                                            @endif
                                        </option>
                                    @endforeach
                                @endif
                            </x-metadata>

                            <x-metadata type="select"
                                        name="skin_directory"
                                        id="compendium_skin_override"
                                        :label="lexicon('label_Compendium_SkinOverride', 'Skin Directory Override (Optional)')"
                                        xModel="skin_directory"
                                        :tooltip="lexicon('tooltip_Compendium_SkinOverride', 'Leave blank to use the selected preset target skin automatically')">
                                <option value="">— {{ lexicon('label_Compendium_UsePresetSkin', 'Use Preset Target Skin') }} —</option>
                                @foreach($installedSkins as $skin)
                                    <option value="{{ $skin->directory_name }}">{{ $skin->binding_title }} (/skins/{{ $skin->directory_name }})</option>
                                @endforeach
                            </x-metadata>

                            <div class="border-t-actions pt-4 flex flex-row justify-end">
                                <x-button type="submit"
                                          variant="primary"
                                          icon="bi-download"
                                          :tooltip="lexicon('tooltip_Compendium_CompileZip', 'Build and download ready-to-deploy MOWS starter pack .zip')"
                                          @click="startBuild()">
                                    {{ lexicon('btn_Compendium_CompileZip', 'Compile & Download .ZIP') }}
                                </x-button>
                            </div>
                        </div>
                    </x-meta>
                </x-tab>

                {{-- Granular Asset Export Toolbox (All 12 Canonical Manifests) --}}
                <x-tab type="sub"
                       :title="lexicon('label_Compendium_GranularToolbox', 'Granular Manifest Export Toolbox (12 Domains)')"
                       icon="bi-tools">
                    <span class="text-xs text-muted block">
                        {{ lexicon('msg_Compendium_GranularHint', 'Download standalone JSON seed manifests scoped to the currently selected preset.') }}
                    </span>

                    <div class="flex flex-row flex-wrap items-center gap-sm">
                        @foreach($granularDomains as $domainItem)
                            <x-button href="/admin/compendium/manifest/{{ $domainItem['key'] }}"
                                      ::href="getManifestUrl('{{ $domainItem['key'] }}')"
                                      variant="secondary"
                                      size="sm"
                                      :icon="$domainItem['icon']"
                                      :tooltip="$domainItem['tooltip']">
                                {{ $domainItem['label'] }}
                            </x-button>
                        @endforeach
                    </div>
                </x-tab>
            </div>
        </x-tab>

        {{-- ACCORDION 2: Universe Preset Registry (compendium_presets) --}}
        <x-tab type="accordion"
               :title="lexicon('heading_Compendium_PresetRegistry', 'Universe Preset Registry')"
               icon="bi-collection"
               :open="true">
            <x-slot:top>
                <div @click.stop class="w-full md-w-64">
                    <x-metadata type="search"
                                name="preset_search"
                                id="compendium-preset-search"
                                :bare="true"
                                xModel="searchQuery"
                                :placeholder="lexicon('placeholder_Compendium_SearchPresets', 'Search presets by name, slug, or genre...')"
                                :tooltip="lexicon('tooltip_Compendium_SearchPresets', 'Filter registered universe presets using fuzzy search')" />
                </div>
            </x-slot:top>

            <div x-ref="presetsTableWrapper" class="w-full">
                <x-table type="admin"
                         :headers="[
                             lexicon('label_Compendium_PresetName', 'Preset'),
                             lexicon('label_Compendium_GenreEra', 'Genre / Era'),
                             lexicon('label_Compendium_TargetSkin', 'Target Skin'),
                             lexicon('label_Compendium_FontsStatus', 'Fonts & Status'),
                             lexicon('label_common_Actions', 'Actions'),
                         ]"
                         :emptyText="lexicon('msg_Compendium_NoPresets', 'No universe presets registered yet. Click + New Preset to create your first build recipe.')">
                    @foreach($allPresets as $presetItem)
                        @php
                            $fontsCount = count($presetItem->bundledFonts());
                        @endphp
                        <tr class="border-b-table-row hover-bg-panel-hover transition-colors"
                            data-search-item
                            data-preset-item
                            data-id="{{ $presetItem->id }}"
                            data-preset_slug="{{ $presetItem->preset_slug }}"
                            data-display_name="{{ $presetItem->display_name }}"
                            data-genre_family="{{ $presetItem->genre_family ?? '' }}"
                            data-target_skin="{{ $presetItem->target_skin }}"
                            x-show="isItemVisible({{ $presetItem->id }})">
                            <td class="p-4">
                                <span class="font-bold text-h block">{{ $presetItem->display_name }}</span>
                                <span class="font-mono text-xs text-accent block">{{ $presetItem->preset_slug }}</span>
                            </td>
                            <td class="p-4">
                                <span class="text-sm text-p block">{{ $presetItem->genre_family ?: '—' }}</span>
                                @if($presetItem->faction_era_tag)
                                    <span class="text-xs text-muted block">{{ $presetItem->faction_era_tag }}</span>
                                @endif
                            </td>
                            <td class="p-4 font-mono text-xs text-p">
                                /skins/{{ $presetItem->target_skin }}
                            </td>
                            <td class="p-4">
                                <div class="flex flex-row flex-wrap items-center gap-xs">
                                    <x-badge type="pill"
                                             :variant="$presetItem->is_active ? 'success' : 'muted'"
                                             :tooltip="lexicon('tooltip_Compendium_PresetStatus', 'Active presets appear in the compiler dropdown')">
                                        {{ $presetItem->is_active ? lexicon('status_common_Active', 'Active') : lexicon('status_common_Inactive', 'Inactive') }}
                                    </x-badge>

                                    <x-badge type="pill"
                                             variant="info"
                                             :tooltip="lexicon('tooltip_Compendium_BundledFontsCount', 'Extra .woff2 fonts bundled alongside universal Inter and Open Dyslexic')">
                                        {{ $fontsCount }} {{ lexicon('label_Compendium_FontsSuffix', 'extra fonts') }}
                                    </x-badge>
                                </div>
                            </td>
                            <td class="p-4 text-right">
                                <div class="flex flex-row flex-wrap items-center justify-end gap-xs">
                                    <x-button type="button"
                                              variant="ghost"
                                              size="sm"
                                              icon="bi-pencil"
                                              :tooltip="lexicon('tooltip_Compendium_EditPreset', 'Edit this universe preset recipe')"
                                              @click="openModal('edit', {{ Js::from([
                                                  'id' => $presetItem->id,
                                                  'preset_slug' => $presetItem->preset_slug,
                                                  'display_name' => $presetItem->display_name,
                                                  'genre_family' => $presetItem->genre_family ?? '',
                                                  'faction_era_tag' => $presetItem->faction_era_tag ?? '',
                                                  'target_skin' => $presetItem->target_skin ?? 'default',
                                                  'bundled_fonts_json' => $presetItem->bundledFonts(),
                                                  'asset_folders_json' => $presetItem->assetFolders(),
                                                  'scope_rules_json' => $presetItem->scopeRules(),
                                                  'is_active' => (bool) $presetItem->is_active,
                                                  'sort_order' => (int) $presetItem->sort_order,
                                              ]) }})">
                                        {{ lexicon('btn_common_Edit', 'Edit') }}
                                    </x-button>

                                    <x-button type="button"
                                              variant="danger"
                                              size="sm"
                                              icon="bi-trash"
                                              :tooltip="lexicon('tooltip_Compendium_DeletePreset', 'Delete this universe preset from the registry')"
                                              x-data="deleteAction(
                                                  '/admin/compendium/presets/{{ $presetItem->id }}',
                                                  'DELETE',
                                                  '{{ addslashes($presetItem->display_name) }}',
                                                  '{{ addslashes(lexicon('msg_Compendium_ConfirmDeletePreset', 'Are you sure you want to remove this preset recipe? No files on disk will be deleted.')) }}'
                                              )"
                                              @click="confirmDelete()">
                                        {{ lexicon('btn_common_Delete', 'Delete') }}
                                    </x-button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </x-table>
            </div>
        </x-tab>

        {{-- MODAL: CREATE / EDIT COMPENDIUM PRESET --}}
        <x-modal show="modals.preset.open" onClose="closeModal()" maxWidth="4xl">
            <x-slot:top>
                <i class="bi bi-box-seam text-accent" aria-hidden="true"></i>
                <span x-text="modals.preset.mode === 'edit'
                    ? '{{ addslashes(lexicon('label_Compendium_EditPresetTitle', 'Edit Universe Preset')) }}: ' + (modals.preset.display_name || '')
                    : '{{ addslashes(lexicon('label_Compendium_CreatePresetTitle', 'Create Universe Preset')) }}'"></span>
            </x-slot:top>

            <x-meta type="modal" xAction="modals.preset.action" xMethod="modals.preset.method">
                <div class="grid grid-cols-1 md-grid-cols-2 gap-md w-full">
                    <x-metadata type="text"
                                name="preset_slug"
                                id="preset_slug"
                                xModel="modals.preset.preset_slug"
                                :label="lexicon('label_Compendium_PresetSlug', 'Preset Slug')"
                                :placeholder="lexicon('placeholder_Compendium_PresetSlug', 'e.g. blank, star_trek_tos, dune')"
                                :tooltip="lexicon('tooltip_Compendium_PresetSlug', 'Unique machine-safe identifier used in .zip filenames and seed override folders')"
                                :required="true" />

                    <x-metadata type="text"
                                name="display_name"
                                id="preset_display_name"
                                xModel="modals.preset.display_name"
                                :label="lexicon('label_Compendium_DisplayName', 'Display Name')"
                                :placeholder="lexicon('placeholder_Compendium_DisplayName', 'e.g. Star Trek: The Original Series (TOS)')"
                                :tooltip="lexicon('tooltip_Compendium_DisplayName', 'Human-readable preset label displayed in the exporter dropdown')"
                                :required="true" />

                    <x-metadata type="text"
                                name="genre_family"
                                id="preset_genre_family"
                                xModel="modals.preset.genre_family"
                                :label="lexicon('label_Compendium_GenreFamily', 'Genre Family')"
                                :placeholder="lexicon('placeholder_Compendium_GenreFamily', 'e.g. Sci-Fi, High Fantasy, Urban Fantasy')"
                                :tooltip="lexicon('tooltip_Compendium_GenreFamily', 'Optional genre classification for organising presets')" />

                    <x-metadata type="text"
                                name="faction_era_tag"
                                id="preset_faction_era_tag"
                                xModel="modals.preset.faction_era_tag"
                                :label="lexicon('label_Compendium_FactionEra', 'Faction / Era Tag')"
                                :placeholder="lexicon('placeholder_Compendium_FactionEra', 'e.g. 23rd Century Starfleet')"
                                :tooltip="lexicon('tooltip_Compendium_FactionEra', 'Optional faction or era descriptor')" />

                    <x-metadata type="text"
                                name="target_skin"
                                id="preset_target_skin"
                                xModel="modals.preset.target_skin"
                                :label="lexicon('label_Compendium_TargetSkinDir', 'Target Skin Directory')"
                                :placeholder="lexicon('placeholder_Compendium_TargetSkinDir', 'e.g. default or star_trek_tos')"
                                :tooltip="lexicon('tooltip_Compendium_TargetSkinDir', 'Folder name inside /public/skins/ to bundle into this starter pack')" />

                    <x-metadata type="number"
                                name="sort_order"
                                id="preset_sort_order"
                                xModel="modals.preset.sort_order"
                                :label="lexicon('label_common_SortOrder', 'Sort Order')"
                                :tooltip="lexicon('tooltip_Compendium_SortOrder', 'Display order inside the exporter dropdown')" />
                </div>

                <input type="hidden" name="is_active" value="0">
                <x-metadata type="checkbox"
                            id="preset_is_active"
                            name="is_active"
                            value="1"
                            xModel="modals.preset.is_active"
                            :label="lexicon('label_Compendium_IsActive', 'Active (Show in Compiler Dropdown)')" />

                <x-metadata type="textarea"
                            name="bundled_fonts_json"
                            id="preset_bundled_fonts"
                            class="font-mono"
                            xModel="modals.preset.bundled_fonts_json"
                            :label="lexicon('label_Compendium_BundledFonts', 'Bundled .woff2 Fonts (Comma-separated or JSON array)')"
                            :placeholder="lexicon('placeholder_Compendium_BundledFonts', 'e.g. michroma-regular.woff2, enterprise.woff2, piqad.woff2')"
                            :tooltip="lexicon('tooltip_Compendium_BundledFonts', 'Universal Inter and Open Dyslexic .woff2 fonts are always bundled automatically')" />

                <div class="grid grid-cols-1 md-grid-cols-2 gap-md w-full">
                    <x-metadata type="textarea"
                                name="asset_folders_json"
                                id="preset_asset_folders"
                                class="font-mono"
                                xModel="modals.preset.asset_folders_json"
                                :label="lexicon('label_Compendium_AssetFoldersJson', 'Scoped Asset Folders (JSON Object)')"
                                :placeholder="lexicon('placeholder_Compendium_AssetFoldersJson', '{&quot;insignia&quot;: [], &quot;distinctions&quot;: [], &quot;lineages&quot;: []}')"
                                :tooltip="lexicon('tooltip_Compendium_AssetFoldersJson', 'Subfolders under /public/images/insignia, distinctions, and lineages to bundle')" />

                    <x-metadata type="textarea"
                                name="scope_rules_json"
                                id="preset_scope_rules"
                                class="font-mono"
                                xModel="modals.preset.scope_rules_json"
                                :label="lexicon('label_Compendium_ScopeRulesJson', 'Query Scope Rules (JSON Object)')"
                                :placeholder="lexicon('placeholder_Compendium_ScopeRulesJson', '{&quot;division_catalogue_titles&quot;: [], &quot;codex_categories&quot;: []}')"
                                :tooltip="lexicon('tooltip_Compendium_ScopeRulesJson', 'Optional database filters so exporting this universe never leaks rows from unrelated presets')" />
                </div>

                <x-slot:footer>
                    <x-button type="button"
                              variant="secondary"
                              :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                              @click="closeModal()">
                        {{ lexicon('btn_common_Cancel', 'Cancel') }}
                    </x-button>

                    <x-button type="submit"
                              variant="primary"
                              icon="bi-save"
                              :tooltip="lexicon('tooltip_Compendium_SavePreset', 'Save universe preset recipe')">
                        <span x-text="modals.preset.mode === 'create'
                            ? '{{ addslashes(lexicon('btn_Compendium_CreatePreset', 'Create Preset')) }}'
                            : '{{ addslashes(lexicon('btn_Compendium_UpdatePreset', 'Update Preset')) }}'"></span>
                    </x-button>
                </x-slot:footer>
            </x-meta>
        </x-modal>
    </div>
@endif