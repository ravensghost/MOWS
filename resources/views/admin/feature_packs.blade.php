{{-- resources/views/admin/feature_packs.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('admin_label_FeaturePacks', 'Feature Packs & Package Installer'))

@section('content')
<div x-data="featurePackManager()"
     @ajax-success.window="refreshDOM()"
     @dropzone-success.window="refreshDOM()"
     class="stack-lg">

    <x-grid-wrapper :book="$systemBook">
        <x-slot:page_header>
            <x-page-header
                :title="lexicon('admin_label_FeaturePacks', 'Feature Packs & Package Installer')"
                :subtitle="lexicon('desc_admin_FeaturePacks', 'Install Ed25519-verified Feature Pack ZIPs, toggle active packs, uninstall non-destructively, or permanently purge pack data.')"
                icon="bi-box-seam" />
        </x-slot:page_header>

        <x-slot:page_action>
            <x-page-action type="bar"
                search="searchQuery"
                search-id="feature-pack-search"
                :search-placeholder="lexicon('placeholder_FeaturePacks_Search', 'Search installed packs...')">
                <x-button type="button"
                    variant="primary"
                    size="sm"
                    icon="bi-cloud-arrow-up"
                    :tooltip="lexicon('tooltip_FeaturePacks_InstallZip', 'Upload and verify a signed Feature Pack ZIP archive')"
                    @click="openInstallModal()">
                    + {{ lexicon('btn_FeaturePacks_Install', 'Install Pack ZIP') }}
                </x-button>
            </x-page-action>
        </x-slot:page_action>

        <x-slot:content>
            <div x-ref="featurePacksContent" class="stack-lg">
                @if(! empty($isSafeMode))
                    <x-alert type="warning" icon="bi-shield-exclamation" :title="lexicon('label_FeaturePacks_SafeModeTitle', 'Safe Mode Active (MOWS_SAFE_MODE=true)')">
                        {{ lexicon('msg_FeaturePacks_SafeModeBody', 'All Track 2+ Feature Packs are currently bypassed at boot. Remove MOWS_SAFE_MODE from .env to resume normal pack loading.') }}
                    </x-alert>
                @endif

                @if(! empty($bootFailures))
                    <x-alert type="danger" icon="bi-exclamation-octagon" :title="lexicon('label_FeaturePacks_BootFailures', 'Degraded Feature Packs Detected')">
                        @foreach($bootFailures as $failedSlug => $errorMsg)
                            <div class="text-xs font-mono">{{ $failedSlug }}: {{ $errorMsg }}</div>
                        @endforeach
                    </x-alert>
                @endif

                <x-tab type="accordion" :title="lexicon('heading_FeaturePacks_Installed', 'Installed Feature Packs')" icon="bi-boxes" :open="true">
                    <x-table type="admin"
                        :headers="[
                            lexicon('col_FeaturePacks_Pack', 'Feature Pack'),
                            lexicon('col_FeaturePacks_Version', 'Version'),
                            lexicon('col_common_Status', 'Status'),
                            lexicon('col_common_Actions', 'Actions'),
                        ]"
                        :emptyText="lexicon('msg_FeaturePacks_Empty', 'No Feature Packs are currently installed on this Pure Blank Core site.')">
                        @foreach($packs ?? [] as $pack)
                            <x-table type="row"
                                data-search-item
                                data-id="{{ $pack->pack_slug }}"
                                data-title="{{ $pack->pack_title }}"
                                data-slug="{{ $pack->pack_slug }}"
                                x-show="isItemVisible('{{ $pack->pack_slug }}')">
                                <td>
                                    <span class="font-bold text-h block">{{ $pack->pack_title }}</span>
                                    <span class="font-mono text-xs text-muted">{{ $pack->pack_slug }}</span>
                                </td>
                                <td class="font-mono text-xs text-accent">v{{ $pack->version }}</td>
                                <td>
                                    <x-badge type="pill" :variant="$pack->is_enabled ? 'success' : 'muted'">
                                        {{ $pack->is_enabled ? lexicon('status_common_Active', 'Enabled') : lexicon('status_common_Inactive', 'Disabled') }}
                                    </x-badge>
                                </td>
                                <x-slot:actions>
                                    <x-button type="button"
                                        :variant="$pack->is_enabled ? 'secondary' : 'success'"
                                        size="sm"
                                        :icon="$pack->is_enabled ? 'bi-pause-circle' : 'bi-play-circle'"
                                        :tooltip="lexicon('tooltip_FeaturePacks_Toggle', 'Enable or disable this Feature Pack non-destructively')"
                                        @click="togglePack('{{ $pack->pack_slug }}', {{ $pack->is_enabled ? 'false' : 'true' }})">
                                        {{ $pack->is_enabled ? lexicon('btn_common_Disable', 'Disable') : lexicon('btn_common_Enable', 'Enable') }}
                                    </x-button>

                                    <x-button type="button"
                                        variant="warning"
                                        size="sm"
                                        icon="bi-box-arrow-up"
                                        :tooltip="lexicon('tooltip_FeaturePacks_Uninstall', 'Remove pack files whilst preserving database tables and permissions')"
                                        @click="uninstallPack('{{ $pack->pack_slug }}', '{{ addslashes($pack->pack_title) }}')">
                                        {{ lexicon('btn_FeaturePacks_Uninstall', 'Uninstall') }}
                                    </x-button>

                                    @if(! $pack->is_enabled)
                                        <x-button type="button"
                                            variant="danger"
                                            size="sm"
                                            icon="bi-trash"
                                            :tooltip="lexicon('tooltip_FeaturePacks_Purge', 'Permanently drop pack database tables and remove its permissions')"
                                            @click="openPurgeModal('{{ $pack->pack_slug }}', '{{ addslashes($pack->pack_title) }}')">
                                            {{ lexicon('btn_FeaturePacks_Purge', 'Purge Data') }}
                                        </x-button>
                                    @endif
                                </x-slot:actions>
                            </x-table>
                        @endforeach
                    </x-table>
                </x-tab>
            </div>
        </x-slot:content>

        <x-slot:code>
            {{-- MODAL 1: INSTALL PACK ZIP --}}
            <x-modal show="modals.install.isOpen" onClose="closeModal('install')" maxWidth="max-w-lg">
                <x-slot:top>
                    <span>{{ lexicon('modal_FeaturePacks_InstallTitle', 'Install Feature Pack ZIP') }}</span>
                </x-slot:top>

                <x-dropzone url="{{ route('admin.feature_packs.install') }}"
                    id="feature-pack-dropzone"
                    paramName="package"
                    :maxFiles="1"
                    :maxFilesize="64"
                    acceptedFiles=".zip,application/zip"
                    :title="lexicon('label_FeaturePacks_Dropzone', 'Drop signed Feature Pack .zip archive here')"
                    :tooltip="lexicon('tooltip_FeaturePacks_Dropzone', 'Upload an Ed25519-signed MOWS Feature Pack ZIP')" />

                <x-slot:bottom>
                    <x-button type="button" variant="secondary" @click="closeModal('install')">
                        {{ lexicon('btn_common_Close', 'Close') }}
                    </x-button>
                </x-slot:bottom>
            </x-modal>

            {{-- MODAL 2: PASSWORD-CONFIRMED PURGE DATA --}}
            <x-modal show="modals.purge.isOpen" onClose="closeModal('purge')" maxWidth="max-w-lg">
                <x-slot:top>
                    <span x-text="'{{ addslashes(lexicon('modal_FeaturePacks_PurgeTitle', 'Purge Pack Data')) }}: ' + modals.purge.pack_title"></span>
                </x-slot:top>

                <x-meta type="modal" xAction="modals.purge.action" method="POST">
                    <x-alert type="danger" icon="bi-exclamation-triangle" :title="lexicon('label_FeaturePacks_PurgeWarn', 'Permanent Data Deletion')">
                        {{ lexicon('msg_FeaturePacks_PurgeWarn', 'This permanently drops all database tables and Spatie permissions declared by this Feature Pack. Enter your password to confirm.') }}
                    </x-alert>

                    <x-metadata type="password"
                        name="password"
                        id="purge-pack-password"
                        xModel="modals.purge.password"
                        :label="lexicon('label_common_CurrentPassword', 'Confirm Your Password')"
                        :required="true" />

                    <x-slot:bottom>
                        <x-button type="button" variant="secondary" @click="closeModal('purge')">
                            {{ lexicon('btn_common_Cancel', 'Cancel') }}
                        </x-button>
                        <x-button type="submit" variant="danger" icon="bi-trash">
                            {{ lexicon('btn_FeaturePacks_ConfirmPurge', 'Permanently Purge Data') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            </x-modal>
        </x-slot:code>
    </x-grid-wrapper>
</div>
@endsection