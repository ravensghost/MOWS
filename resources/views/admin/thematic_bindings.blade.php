{{-- resources/views/admin/thematic_bindings.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('admin_label_ThematicBindings', 'Thematic Bindings & Skin Engine'))

@section('content')
<div x-data="thematicBindingManager()"
     @ajax-success.window="refreshDOM()"
     x-ref="thematicBindingsWrapper"
     class="flex flex-col gap-lg">

    <x-grid-wrapper :book="$systemBook">
        <x-slot:top>
            <x-page-header :title="lexicon('admin_label_ThematicBindings', 'Thematic Bindings & Skin Engine')"
                           :subtitle="lexicon('desc_admin_thematic_bindings', 'Manage installed site skins, custom head injections, and visual theme CSS tokens.')"
                           icon="bi-palette">
                <x-slot:actions>
                    @can('manage_thematic_bindings')
                        <x-button type="button"
                                  variant="success"
                                  size="sm"
                                  icon="bi-cloud-arrow-up"
                                  :tooltip="lexicon('tooltip_ThematicBindings_UploadSkin', 'Upload a new thematic binding (.zip) skin package')"
                                  @click="openUploadModal('{{ route('admin.thematic_bindings.upload') }}')">
                            {{ lexicon('btn_ThematicBindings_UploadSkin', 'Upload Skin Package') }}
                        </x-button>
                    @endcan
                </x-slot:actions>
            </x-page-header>
        </x-slot:top>

        <x-slot:middle>
            <div class="flex flex-col gap-lg">
                {{-- ACCORDION 1: Installed Skins Manager --}}
                <x-tab type="accordion"
                       :title="lexicon('label_ThematicBindings_InstalledSkins', 'Installed Thematic Binding Packages')"
                       icon="bi-box-seam"
                       :open="true">
                    <div id="skins-table-wrapper" x-ref="skinsTableWrapper">
                        <x-table type="admin"
                                 :headers="[
                                     lexicon('label_ThematicBindings_SkinName', 'Binding Title'),
                                     lexicon('label_ThematicBindings_DirectoryVersion', 'Directory / Version'),
                                     lexicon('label_common_Status', 'Status'),
                                     lexicon('label_common_Actions', 'Actions')
                                 ]"
                                 :emptyText="lexicon('msg_ThematicBindings_NoSkins', 'No custom thematic bindings installed.')">
                            @foreach($skins ?? [] as $skin)
                                <tr class="border-b-table-row hover-bg-panel-hover transition-colors">
                                    <td class="p-4 font-bold text-h">{{ $skin->binding_title }}</td>
                                    <td class="p-4 font-mono text-xs text-muted">
                                        <div class="flex flex-row items-center gap-xs">
                                            <span>/skins/{{ $skin->directory_name }}</span>
                                            <x-button type="button"
                                                      variant="ghost"
                                                      size="sm"
                                                      icon="bi-clipboard"
                                                      :tooltip="lexicon('tooltip_ThematicBindings_CopyPath', 'Copy skin directory path')"
                                                      x-clipboard="'/skins/{{ addslashes($skin->directory_name) }}'" />
                                        </div>
                                        <span class="block text-xs text-muted">v{{ $skin->package_version ?? '1.0' }}</span>
                                    </td>
                                    <td class="p-4">
                                        @if($skin->is_global_default)
                                            <x-badge type="pill"
                                                     variant="success"
                                                     icon="bi-check-circle"
                                                     :tooltip="lexicon('tooltip_ThematicBindings_GlobalDefault', 'Active global default skin')">
                                                {{ lexicon('label_ThematicBindings_StatusActive', 'Global Default') }}
                                            </x-badge>
                                        @else
                                            <x-badge type="pill"
                                                     variant="muted"
                                                     :tooltip="lexicon('tooltip_ThematicBindings_StatusInactive', 'Installed but not set as global default')">
                                                {{ lexicon('msg_ThematicBindings_StatusInactive', 'Inactive') }}
                                            </x-badge>
                                        @endif
                                    </td>
                                    <td class="p-4 text-right">
                                        <div class="flex flex-row flex-wrap justify-end items-center gap-xs">
                                            @can('manage_thematic_bindings')
                                                @if(!$skin->is_global_default)
                                                    <x-meta type="default"
                                                            :action="route('admin.thematic_bindings.activate', $skin->id)"
                                                            method="POST"
                                                            :loadingTitle="lexicon('msg_ThematicBindings_ActivatingSkin', 'Activating Skin...')">
                                                        <x-button type="submit"
                                                                  variant="primary"
                                                                  size="sm"
                                                                  icon="bi-lightning-charge"
                                                                  :tooltip="lexicon('tooltip_ThematicBindings_ActivateSkin', 'Set this skin as the global site default')">
                                                            {{ lexicon('btn_ThematicBindings_Activate', 'Activate') }}
                                                        </x-button>
                                                    </x-meta>
                                                @endif
                                            @endcan

                                            <x-button variant="secondary"
                                                      size="sm"
                                                      href="{{ route('admin.thematic_bindings.export', $skin->id) }}"
                                                      icon="bi-download"
                                                      :tooltip="lexicon('tooltip_ThematicBindings_ExportSkin', 'Download this skin package as a .zip archive')">
                                                {{ lexicon('btn_ThematicBindings_Export', 'Export') }}
                                            </x-button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </x-table>
                    </div>
                </x-tab>

                {{-- GLOBAL THEME VARIABLE & CUSTOM HEAD FORM --}}
                <x-meta type="default"
                        :action="route('admin.thematic_bindings.css')"
                        method="POST"
                        :loadingTitle="lexicon('msg_ThematicBindings_SavingCss', 'Saving Theme Variables...')">

                    {{-- ACCORDION 2: Custom Head Injection --}}
                    <x-tab type="accordion"
                           :title="lexicon('label_ThematicBindings_CustomHead', 'Custom <head> Injection (Fonts, CDNs, Meta)')"
                           icon="bi-code-square"
                           :open="false">
                        <x-slot:top>
                            <span class="text-xs text-muted">{{ lexicon('msg_ThematicBindings_CustomHeadSub', 'Manage external scripts, fonts, and meta tags.') }}</span>
                        </x-slot:top>

                        <x-metadata type="textarea"
                                    name="custom_head_injection"
                                    class="font-mono"
                                    :value="old('custom_head_injection', ($skins ?? collect())->where('is_global_default', 1)->first()->custom_head_injection ?? '')"
                                    :placeholder="lexicon('label_ThematicBindings_CustomHeadPlaceholder', '<link href=\'https://fonts.googleapis.com/css2?family=Roboto&display=swap\' rel=\'stylesheet\'>')"
                                    :tooltip="lexicon('tooltip_ThematicBindings_CustomHeadInput', 'Enter custom HTML link or meta tags for the active skin')"
                                    x-init="window.Autosize && window.Autosize.init($el)" />

                        <span class="block text-xs text-muted border-l-2 border-accent pl-2">
                            {{ lexicon('msg_ThematicBindings_CustomHeadHint', 'These tags will be injected directly into the master layout for the active skin. Do not include your core CSS files here.') }}
                        </span>

                        @can('manage_thematic_bindings')
                            <div class="border-t-actions pt-2 flex flex-row justify-end">
                                <x-button type="submit"
                                          variant="primary"
                                          size="sm"
                                          icon="bi-floppy"
                                          :tooltip="lexicon('tooltip_ThematicBindings_SaveCustomHead', 'Save custom head injection tags')">
                                    {{ lexicon('btn_ThematicBindings_SaveCustomHead', 'Save Custom Head') }}
                                </x-button>
                            </div>
                        @endcan
                    </x-tab>

                    {{-- ACCORDION 3: Visual Theme Customiser --}}
                    <x-tab type="accordion"
                           :title="lexicon('label_ThematicBindings_Editor', 'Visual Theme Token Customiser')"
                           icon="bi-sliders"
                           :open="true">
                        <x-slot:top>
                            <div @click.stop class="w-64">
                                <label for="theme-var-search" class="sr-only">
                                    {{ lexicon('label_ThematicBindings_SearchVars', 'Search Theme Variables') }}
                                </label>
                                <x-metadata type="search"
                                            name="theme_var_search"
                                            id="theme-var-search"
                                            :bare="true"
                                            xModel="searchQuery"
                                            :placeholder="lexicon('label_ThematicBindings_SearchVarsPlaceholder', 'Search by token, label, or usage...')"
                                            :tooltip="lexicon('tooltip_ThematicBindings_SearchVars', 'Instantaneously filter theme variables using fuzzy search')" />
                            </div>
                        </x-slot:top>

                        <div class="flex flex-col gap-lg">
                            @foreach($groupedVars ?? [] as $groupName => $vars)
                                <div class="flex flex-col gap-md"
                                     x-show="hasVisibleVarsInGroup({{ Js::from(array_keys($vars)) }})">
                                    <span class="block font-bold text-accent pb-2 border-b-panel uppercase text-wider text-sm">
                                        {{ $groupName }}
                                    </span>

                                    <div class="grid grid-cols-1 lg-grid-cols-3 gap-md w-full">
                                        @foreach($vars as $key => $varData)
                                            <div data-search-item
                                                 data-theme-var-item
                                                 data-id="{{ $key }}"
                                                 data-key="{{ $key }}"
                                                 data-label="{{ $varData['label'] ?? $key }}"
                                                 data-usage="{{ $varData['shortUsageText'] ?? '' }}"
                                                 x-show="isItemVisible('{{ addslashes($key) }}')">
                                                <x-var :varKey="$key"
                                                       :varData="$varData"
                                                       :structuralOptions="$structuralOptions ?? []" />
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach

                            <div x-show="searchQuery.trim() !== '' && filteredIds !== null && filteredIds.length === 0"
                                 x-cloak
                                 class="bg-panel-sub border-dashed-panel border-rounded p-panel-body text-center">
                                <span class="text-sm text-muted font-italic">
                                    {{ lexicon('msg_ThematicBindings_NoMatchingVars', 'No theme variables match your search.') }}
                                </span>
                            </div>
                        </div>

                        @can('manage_thematic_bindings')
                            <div class="border-t-actions pt-2 flex flex-row justify-end">
                                <x-button type="submit"
                                          variant="primary"
                                          size="lg"
                                          icon="bi-floppy"
                                          :tooltip="lexicon('tooltip_ThematicBindings_SaveCss', 'Save custom head tags and theme variables')">
                                    {{ lexicon('btn_ThematicBindings_SaveCss', 'Save Theme Variables') }}
                                </x-button>
                            </div>
                        @endcan
                    </x-tab>
                </x-meta>
            </div>
        </x-slot:middle>

        <x-slot:bottom>
            {{-- MODAL: UPLOAD SKIN PACKAGE --}}
            @can('manage_thematic_bindings')
                <x-modal show="modals.uploadSkin.open" onClose="closeUploadModal()" maxWidth="max-w-lg">
                    <x-slot:top>
                        <span>{{ lexicon('label_ThematicBindings_UploadNew', 'Upload Skin Package (.zip)') }}</span>
                    </x-slot:top>

                    <div class="flex flex-col gap-md" @upload-completed.window="refreshDOM()">
                        <x-tab type="sub">
                            <span class="text-xs font-bold text-h">{{ lexicon('msg_ThematicBindings_UploadDesc', 'Your .zip file must match this exact folder structure:') }}</span>
                            <ul class="font-mono text-xs text-muted flex flex-col gap-xs pl-2 m-0">
                                <li><i class="bi bi-folder2-open text-accent"></i> css/theme.css</li>
                                <li><i class="bi bi-folder2-open text-accent"></i> images/site/ (banner.png, logo.png, favicon.png)</li>
                            </ul>
                        </x-tab>

                        <x-dropzone :url="route('admin.thematic_bindings.upload')"
                                    id="skin-package-dropzone"
                                    paramName="skin_package"
                                    :maxFiles="1"
                                    :maxFilesize="10"
                                    acceptedFiles=".zip,application/zip,application/x-zip-compressed"
                                    :title="lexicon('label_ThematicBindings_Package', 'Drop Skin Archive (.zip) here')"
                                    :tooltip="lexicon('tooltip_ThematicBindings_DropzoneUpload', 'Drag and drop a .zip archive (max 10 MB) or click to browse')" />
                    </div>

                    <x-slot:bottom>
                        <x-button type="button"
                                  variant="secondary"
                                  @click="closeUploadModal()">
                            {{ lexicon('btn_common_Close', 'Close') }}
                        </x-button>
                    </x-slot:bottom>
                </x-modal>
            @endcan
        </x-slot:bottom>
    </x-grid-wrapper>
</div>
@endsection