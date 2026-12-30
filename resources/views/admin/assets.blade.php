{{-- resources/views/admin/assets.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('admin_label_Assets', 'General Media Assets'))

@section('content')
<div x-data="assetManager()"
     @ajax-success.window="refreshDOM()"
     @dropzone-success.window="refreshDOM()"
     class="w-full stack-lg">

    <x-grid-wrapper :book="$systemBook ?? null">
        <x-slot:content>
            <div class="stack-lg w-full">

                {{-- Page Header --}}
                <x-page-header :title="lexicon('admin_label_Assets', 'General Media Assets')"
                               :subtitle="lexicon('desc_admin_Assets', 'Upload, search, copy URLs, and manage general site images stored in /public/images/general/.')"
                               icon="bi-images">
                    <x-slot:actions>
                        <x-metadata type="search"
                                    name="asset_search"
                                    :bare="true"
                                    xModel="searchQuery"
                                    :placeholder="lexicon('placeholder_Assets_Search', 'Search assets by filename...')"
                                    :tooltip="lexicon('tooltip_Assets_Search', 'Filter uploaded site assets by filename or URL')" />

                        <x-button type="button"
                                  variant="primary"
                                  size="sm"
                                  icon="bi-cloud-arrow-up"
                                  :tooltip="lexicon('tooltip_Assets_Upload', 'Upload new general site images')"
                                  @click="openUploadModal()">
                            + {{ lexicon('btn_Assets_Upload', 'Upload Asset') }}
                        </x-button>
                    </x-slot:actions>
                </x-page-header>

                {{-- Asset Gallery Grid --}}
                <x-tab type="accordion"
                       :title="lexicon('heading_Assets_Gallery', 'Site Media Library')"
                       icon="bi-collection"
                       :open="true">

                    <div x-ref="assetsContent" class="w-full stack-md">

                        {{-- Loading State --}}
                        <template x-if="isLoading">
                            <div class="bg-panel-sub border-dashed-panel border-rounded p-6 text-center">
                                <span class="text-sm text-muted font-italic">
                                    {{ lexicon('msg_common_Loading', 'Loading assets...') }}
                                </span>
                            </div>
                        </template>

                        {{-- Empty State --}}
                        <template x-if="!isLoading && images.length === 0">
                            <div class="bg-panel-sub border-dashed-panel border-rounded p-6 text-center stack-sm items-center justify-center">
                                <i class="bi bi-images text-2xl text-muted" aria-hidden="true"></i>
                                <span class="text-sm text-muted font-italic">
                                    {{ lexicon('msg_Assets_Empty', 'No general site assets have been uploaded yet.') }}
                                </span>
                            </div>
                        </template>

                        {{-- Responsive Asset Cards Grid --}}
                        <div x-show="!isLoading && images.length > 0"
                             x-cloak
                             class="cols-4 w-full">

                            <template x-for="img in images" :key="img.filename || img.name || img.url">
                                <div class="bg-panel-sub border-panel border-rounded shadow-panel overflow-hidden flex flex-col hover-border-accent transition-colors"
                                     data-search-item
                                     data-asset-item
                                     :data-id="img.filename || img.name"
                                     :data-name="img.name || img.filename"
                                     :data-filename="img.filename || img.name"
                                     :data-url="img.url"
                                     x-show="isItemVisible(img.filename || img.name)">

                                    {{-- Image Thumbnail --}}
                                    <a :href="img.url"
                                       class="glightbox block w-full overflow-hidden border-b-panel"
                                       data-gallery="general-assets"
                                       :aria-label="img.filename || img.name"
                                       :title="img.filename || img.name">
                                        <img :src="img.url"
                                             :alt="img.filename || img.name"
                                             class="w-full h-48 object-cover block">
                                    </a>

                                    {{-- Card Details & Actions --}}
                                    <div class="p-3 stack-sm flex-grow justify-between">
                                        <div class="stack-xs">
                                            <span class="text-sm font-bold text-h block"
                                                  x-text="img.filename || img.name"></span>
                                            <span class="text-xs font-mono text-muted block"
                                                  x-text="img.url"></span>
                                        </div>

                                        <div class="flex flex-row flex-wrap items-center justify-between gap-xs pt-2 border-t-actions">
                                            <x-button type="button"
                                                      variant="secondary"
                                                      size="sm"
                                                      icon="bi-clipboard"
                                                      :tooltip="lexicon('tooltip_Assets_CopyUrl', 'Copy asset URL to clipboard')"
                                                      @click="copyUrl(img.url)">
                                                {{ lexicon('btn_common_CopyUrl', 'Copy URL') }}
                                            </x-button>

                                            <x-button type="button"
                                                      variant="danger"
                                                      size="sm"
                                                      icon="bi-trash"
                                                      :tooltip="lexicon('tooltip_Assets_Delete', 'Delete this asset file')"
                                                      @click="deleteImage(img.filename || img.name)">
                                                {{ lexicon('btn_common_Delete', 'Delete') }}
                                            </x-button>
                                        </div>
                                    </div>
                                </div>
                                </template>
                            </div>
                        </div>
                    </x-tab>

                    {{-- Module 8: Browser Orphaned Media Scanner & Pruner (24-Hour Grace Window) --}}
                    <x-tab type="accordion"
                        :title="lexicon('heading_Assets_OrphanPruner', 'Scan & Prune Orphaned Media (24-Hour Grace Window)')"
                        icon="bi-trash2"
                        :open="false">
                        <div class="stack-md">
                            <p class="text-xs text-muted m-0">
                                {{ lexicon('desc_Assets_OrphanPruner', 'Scans local public and private media folders for files no longer referenced in media_credit or active packages. Files uploaded within the last 24 hours are automatically skipped to protect unsaved drafts.') }}
                            </p>

                            <div class="cluster-sm">
                                <x-button type="button"
                                    variant="secondary"
                                    size="sm"
                                    icon="bi-search"
                                    :tooltip="lexicon('tooltip_Assets_ScanOrphans', 'Run a dry-run scan for orphaned media files')"
                                    x-bind:disabled="orphanTool.isScanning || orphanTool.isPruning"
                                    @click="scanOrphans()">
                                    <span x-text="orphanTool.isScanning ? '{{ addslashes(lexicon('msg_common_Scanning', 'Scanning...')) }}' : '{{ addslashes(lexicon('btn_Assets_ScanOrphans', 'Scan for Orphans')) }}'"></span>
                                </x-button>

                                <x-button type="button"
                                    variant="danger"
                                    size="sm"
                                    icon="bi-trash"
                                    x-show="orphanTool.scanned && orphanTool.orphanCount > 0"
                                    x-cloak
                                    :tooltip="lexicon('tooltip_Assets_PruneOrphans', 'Permanently delete discovered orphaned media files')"
                                    x-bind:disabled="orphanTool.isPruning"
                                    @click="pruneOrphans()">
                                    <span x-text="orphanTool.isPruning ? '{{ addslashes(lexicon('msg_common_Pruning', 'Pruning...')) }}' : '{{ addslashes(lexicon('btn_Assets_PruneOrphans', 'Prune Orphans')) }}'"></span>
                                </x-button>
                            </div>

                            <template x-if="orphanTool.scanned">
                                <x-tab type="sub" layout="row">
                                    <div class="cluster-xs">
                                        <x-badge type="pill" variant="warning">
                                            <span x-text="orphanTool.orphanCount + ' {{ addslashes(lexicon('label_Assets_OrphansFound', 'orphans')) }}'"></span>
                                        </x-badge>
                                        <x-badge type="pill" variant="info">
                                            <span x-text="orphanTool.skippedRecentCount + ' {{ addslashes(lexicon('label_Assets_SkippedRecent', 'skipped (recently uploaded)')) }}'"></span>
                                        </x-badge>
                                        <x-badge type="pill" variant="success">
                                            <span x-text="(orphanTool.reclaimableBytes / 1024).toFixed(1) + ' KB {{ addslashes(lexicon('label_Assets_Reclaimable', 'reclaimable')) }}'"></span>
                                        </x-badge>
                                    </div>
                                </x-tab>
                            </template>
                        </div>
                    </x-tab>

                    {{-- Module 8: Paced AJAX Legacy Image-to-WebP Batch Converter --}}
                    <x-tab type="accordion"
                        :title="lexicon('heading_Assets_WebpConverter', 'Legacy Image-to-WebP Batch Converter')"
                        icon="bi-file-earmark-image"
                        :open="false">
                        <div class="stack-md">
                            <p class="text-xs text-muted m-0">
                                {{ lexicon('desc_Assets_WebpConverter', 'Converts legacy JPG, PNG, GIF, and BMP images into <100 KB .webp assets in paced AJAX batches (excluding favicons, apple-touch-icons, and SVGs) and updates media_credit references automatically.') }}
                            </p>

                            <x-metadata type="checkbox"
                                name="keep_originals"
                                id="webp-keep-originals"
                                xModel="webpTool.keepOriginals"
                                :label="lexicon('label_Assets_KeepOriginals', 'Keep original legacy files until verified (recommended)')"
                                :tooltip="lexicon('tooltip_Assets_KeepOriginals', 'Leave source files on disk after generating .webp copies')" />

                            <div class="cluster-sm">
                                <x-button type="button"
                                    variant="secondary"
                                    size="sm"
                                    icon="bi-search"
                                    :tooltip="lexicon('tooltip_Assets_ScanLegacyWebp', 'Preview how many legacy raster images can be converted to WebP')"
                                    x-bind:disabled="webpTool.isScanning || webpTool.isConverting"
                                    @click="scanLegacyWebp()">
                                    <span x-text="webpTool.isScanning ? '{{ addslashes(lexicon('msg_common_Scanning', 'Scanning...')) }}' : '{{ addslashes(lexicon('btn_Assets_ScanLegacyWebp', 'Dry-Run Scan')) }}'"></span>
                                </x-button>

                                <x-button type="button"
                                    variant="primary"
                                    size="sm"
                                    icon="bi-lightning-charge"
                                    x-show="webpTool.scanned && webpTool.totalCandidates > 0 && webpTool.webpSupported"
                                    x-cloak
                                    :tooltip="lexicon('tooltip_Assets_RunWebpConverter', 'Run paced AJAX batches converting legacy images to WebP')"
                                    x-bind:disabled="webpTool.isConverting"
                                    @click="runLegacyWebpConversion()">
                                    <span x-text="webpTool.isConverting ? '{{ addslashes(lexicon('msg_Assets_Converting', 'Converting...')) }}' : '{{ addslashes(lexicon('btn_Assets_RunWebpConverter', 'Convert to WebP')) }}'"></span>
                                </x-button>
                            </div>

                            <template x-if="webpTool.scanned && !webpTool.webpSupported">
                                <x-alert type="warning"
                                    icon="bi-exclamation-triangle"
                                    :title="lexicon('label_Assets_WebpUnavailable', 'PHP WebP Support Unavailable')">
                                    {{ lexicon('msg_Assets_WebpUnavailable', 'This PHP runtime does not have imagewebp() or Imagick WebP support enabled.') }}
                                </x-alert>
                            </template>

                            <template x-if="webpTool.scanned">
                                <x-tab type="sub" layout="row">
                                    <div class="cluster-xs">
                                        <x-badge type="pill" variant="info">
                                            <span x-text="webpTool.totalCandidates + ' {{ addslashes(lexicon('label_Assets_LegacyCandidates', 'eligible images')) }}'"></span>
                                        </x-badge>
                                        <x-badge type="pill" variant="success">
                                            <span x-text="'~' + (webpTool.estimatedSavingsBytes / 1024).toFixed(1) + ' KB {{ addslashes(lexicon('label_Assets_EstimatedSavings', 'est. savings')) }}'"></span>
                                        </x-badge>
                                        <template x-if="webpTool.convertedTotal > 0">
                                            <x-badge type="pill" variant="primary">
                                                <span x-text="webpTool.convertedTotal + ' {{ addslashes(lexicon('label_Assets_ConvertedCount', 'converted')) }} (' + (webpTool.savedBytesTotal / 1024).toFixed(1) + ' KB)'"></span>
                                            </x-badge>
                                        </template>
                                    </div>
                                </x-tab>
                            </template>
                        </div>
                    </x-tab>
                </div>
            </x-slot:content>
    </x-grid-wrapper>

    {{-- Upload Asset Modal --}}
    <x-modal show="modals.upload.isOpen" onClose="closeUploadModal()" maxWidth="lg">
        <x-slot:top>
            <i class="bi bi-cloud-arrow-up text-accent" aria-hidden="true"></i>
            <span>{{ lexicon('label_Assets_UploadModalTitle', 'Upload Site Asset') }}</span>
        </x-slot:top>

        <div class="stack-md w-full">
            <x-dropzone url="/admin/assets"
                        id="general-assets-dropzone"
                        paramName="image"
                        :maxFiles="10"
                        :maxFilesize="5"
                        acceptedFiles="image/*"
                        :title="lexicon('label_Assets_DropzoneTitle', 'Drop image files here or click to upload')"
                        :tooltip="lexicon('tooltip_Assets_Dropzone', 'Upload PNG, JPG, GIF, or WebP site assets')" />
        </div>

        <x-slot:bottom>
            <x-button type="button"
                      variant="secondary"
                      :tooltip="lexicon('tooltip_common_Close', 'Close upload dialog')"
                      @click="closeUploadModal()">
                {{ lexicon('btn_common_Close', 'Close') }}
            </x-button>
        </x-slot:bottom>
    </x-modal>
</div>
@endsection