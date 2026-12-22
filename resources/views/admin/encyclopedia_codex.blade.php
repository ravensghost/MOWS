{{-- resources/views/admin/encyclopedia_codex.blade.php --}}
{{-- [FUTURE: Track 1 | Full-Page 7-Slot Grid] Migrate top/middle/bottom slots to page_header, page_action, content, and code slots. --}}
@extends('layouts.app')

@php
    $resolvedAutoSaveMs = (int) ($autoSaveInterval ?? 30000);
    $currentUserId = (int) (auth()->id() ?? 0);
@endphp

@section('title', lexicon('admin_label_EncyclopediaCodexManager', 'Encyclopedia Codex Manager'))

@section('content')
<div x-data="encyclopediaCodexManager({
        baseUrl: '{{ url('/admin/encyclopedia-codex') }}',
        i18n: @js([
            'forceUnlockTitle'   => lexicon('modal_EditLock_ForceUnlockTitle', 'Force-Unlock Article?'),
            'forceUnlockBody'    => lexicon('modal_EditLock_ForceUnlockBody', 'This will immediately clear the active editing lock held by another staff member and record the action in the Administrative Audit Trail.'),
            'forceUnlockConfirm' => lexicon('btn_EditLock_ForceUnlockConfirm', 'Yes, Force Unlock'),
        ])
    })"
    @ajax-success.window="refreshDOM()"
    class="stack-lg">

    <x-grid-wrapper :book="$systemBook">
        <x-slot:top>
            <x-page-header :title="lexicon('admin_label_EncyclopediaCodex', 'Encyclopedia Codex Manager')"
                :subtitle="lexicon('desc_admin_EncyclopediaCodex', 'Author and categorise in-universe lore entries, technical schematics, species dossiers, and historical archives.')"
                icon="bi-journal-bookmark">
                <x-slot:actions>
                    <x-metadata type="search"
                        name="codex_search"
                        id="codex_search"
                        :bare="true"
                        xModel="searchQuery"
                        :placeholder="lexicon('label_EncyclopediaCodex_SearchPlaceholder', 'Search by title, category, or lore text...')"
                        :tooltip="lexicon('tooltip_EncyclopediaCodex_SearchInput', 'Instantaneously filter codex articles using fuzzy search')" />

                    @can('manage_encyclopedia_codex')
                        <x-button type="button"
                            variant="primary"
                            size="sm"
                            icon="bi-plus-lg"
                            :tooltip="lexicon('tooltip_EncyclopediaCodex_CreateArticle', 'Create a new encyclopedia codex article')"
                            @click="openModal('create')">
                            {{ lexicon('btn_EncyclopediaCodex_CreateArticle', 'Create Article') }}
                        </x-button>
                    @endcan
                </x-slot:actions>
            </x-page-header>
        </x-slot:top>

        <x-slot:middle>
            <x-tab type="accordion"
                :title="lexicon('heading_EncyclopediaCodex_Articles', 'Encyclopedia Codex Entries')"
                icon="bi-collection"
                :open="true">
                <div id="codex-table-content" x-ref="encyclopediaCodexContent">
                    <x-table type="admin"
                        :headers="[
                            lexicon('label_common_Title', 'Article Title'),
                            lexicon('label_common_Category', 'Category'),
                            lexicon('label_common_Status', 'Status'),
                            lexicon('label_common_Actions', 'Actions'),
                        ]"
                        :emptyText="lexicon('msg_EncyclopediaCodex_NoArticles', 'No encyclopedia codex articles found.')">
                        @foreach($articles ?? [] as $article)
                            @php
                                $isLocked = $article->isEditLocked();
                                $lockedByOther = $article->isEditLockedByAnother(auth()->user());
                                $lockHolderName = $article->lockedBy?->name
                                    ?? lexicon('label_common_AnotherWriter', 'Another editor');
                            @endphp
                            <x-table type="row"
                                data-search-item
                                data-id="{{ $article->id }}"
                                data-article_title="{{ $article->article_title }}"
                                data-article_category="{{ $article->article_category }}"
                                data-article_text="{{ strip_tags((string) $article->article_text) }}"
                                x-show="isItemVisible({{ $article->id }})"
                                x-cloak>
                                <td class="font-bold text-h">{{ $article->article_title }}</td>
                                <td>
                                    <x-badge type="pill" variant="primary">{{ $article->article_category }}</x-badge>
                                </td>
                                <td>
                                    <div class="cluster-xs">
                                        <x-badge type="pill"
                                            :variant="$article->is_visible ? 'success' : 'warning'"
                                            :tooltip="$article->is_visible
                                                ? lexicon('tooltip_EncyclopediaCodex_StatusPublished', 'This article is live and visible')
                                                : lexicon('tooltip_EncyclopediaCodex_StatusHidden', 'This article is saved as an unpublished draft')">
                                            {{ $article->is_visible
                                                ? lexicon('label_common_Published', 'Published')
                                                : lexicon('label_common_Draft', 'Draft') }}
                                        </x-badge>

                                        @if($isLocked)
                                            <x-badge type="pill"
                                                :variant="$lockedByOther ? 'danger' : 'info'"
                                                icon="bi-lock-fill"
                                                :tooltip="lexicon('tooltip_EditLock_ActiveHolder', 'Currently being edited by') . ' ' . $lockHolderName">
                                                {{ lexicon('status_EditLock_LockedBy', 'Locked') }}: {{ $lockHolderName }}
                                            </x-badge>
                                        @endif
                                    </div>
                                </td>
                                <x-slot:actions>
                                    @can('manage_encyclopedia_codex')
                                        @if($lockedByOther)
                                            <x-button type="button"
                                                variant="secondary"
                                                size="sm"
                                                icon="bi-bell"
                                                :tooltip="lexicon('tooltip_EditLock_PingHolder', 'Notify the active editor to request access')"
                                                @click="pingLockHolder({{ $article->id }})">
                                                {{ lexicon('btn_EditLock_Ping', 'Ping') }}
                                            </x-button>

                                            <x-button type="button"
                                                variant="warning"
                                                size="sm"
                                                icon="bi-unlock"
                                                :tooltip="lexicon('tooltip_EditLock_ForceUnlock', 'Forcefully clear this edit lock (logged to Audit Trail)')"
                                                @click="forceUnlockArticle({{ $article->id }}, {{ Js::from($article->article_title) }})">
                                                {{ lexicon('btn_EditLock_ForceUnlock', 'Force Unlock') }}
                                            </x-button>
                                        @endif

                                        <x-button type="button"
                                            variant="ghost"
                                            size="sm"
                                            icon="bi-pencil"
                                            :tooltip="lexicon('tooltip_common_Edit', 'Edit this codex article')"
                                            @click="openModal('edit', {{ Js::from([
                                                'id'               => $article->id,
                                                'article_title'    => $article->article_title,
                                                'article_category' => $article->article_category,
                                                'article_text'     => $article->article_text,
                                                'is_visible'       => (bool) $article->is_visible,
                                            ]) }})">
                                            {{ lexicon('btn_common_Edit', 'Edit') }}
                                        </x-button>

                                        <x-button type="button"
                                            variant="danger"
                                            size="sm"
                                            icon="bi-trash"
                                            :tooltip="lexicon('tooltip_common_Delete', 'Delete this article permanently')"
                                            x-data="deleteAction('{{ route('admin.encyclopedia_codex.destroy', $article) }}', 'DELETE', '{{ addslashes($article->article_title) }}')"
                                            @click="confirmDelete()">
                                            {{ lexicon('btn_common_Delete', 'Delete') }}
                                        </x-button>
                                    @endcan
                                </x-slot:actions>
                            </x-table>
                        @endforeach
                    </x-table>
                </div>
            </x-tab>
        </x-slot:middle>

        <x-slot:bottom>
            {{-- MODAL: CREATE / EDIT ENCYCLOPEDIA CODEX ARTICLE --}}
            @can('manage_encyclopedia_codex')
                <x-modal show="modals.article.isOpen" onClose="closeModal()" maxWidth="4xl">
                    <x-slot:top>
                        <span x-text="modals.article.mode === 'create'
                            ? '{{ addslashes(lexicon('label_EncyclopediaCodex_CreateTitle', 'Create Encyclopedia Article')) }}'
                            : '{{ addslashes(lexicon('label_EncyclopediaCodex_EditTitle', 'Edit Encyclopedia Article')) }}'"></span>
                    </x-slot:top>

                    <div x-data="autoSave({
                            resource: 'encyclopedia_codex',
                            intervalMs: {{ $resolvedAutoSaveMs }},
                            debounceMs: 2500,
                            contentField: 'article_text',
                            idField: 'article_id',
                            createUrl: '{{ route('admin.encyclopedia_codex.autosave.new') }}',
                            updateUrlPattern: '{{ url('/admin/encyclopedia-codex') }}/{id}/autosave',
                            paused: true
                        })"
                        @codex-autosave-reset.window="resetAutoSave($event.detail || {})"
                        @codex-autosave-pause.window="pause()"
                        @codex-autosave-resume.window="resume()"
                        @codex-autosave-dirty.window="markDirty()"
                        @autosave-start="handleAutoSaveStart()"
                        @autosave-success="handleAutoSaveSuccess($event.detail)"
                        @autosave-locked="handleAutoSaveLocked($event.detail)"
                        @autosave-waiting="handleAutoSaveWaiting()"
                        @autosave-offline="handleAutoSaveOffline()"
                        @autosave-error="handleAutoSaveError()"
                        class="stack-md">

                        {{-- Active Edit-Lock Conflict Banner --}}
                        <div x-cloak x-show="lockState.locked_by_another">
                            <x-alert type="warning"
                                icon="bi-lock-fill"
                                :title="lexicon('heading_EditLock_Conflict', 'Article Locked by Another Editor')">
                                <p class="m-0">
                                    {{ lexicon('msg_EditLock_LockedByAnotherPrefix', 'This article is currently being edited by') }}
                                    <strong x-text="lockState.locked_by_name"></strong>.
                                    {{ lexicon('msg_EditLock_LockedByAnotherSuffix', 'Auto-save and saving are paused to prevent overwriting their work.') }}
                                </p>

                                <x-slot:actions>
                                    <x-button type="button"
                                        variant="secondary"
                                        size="sm"
                                        icon="bi-bell"
                                        :tooltip="lexicon('tooltip_EditLock_PingHolder', 'Notify the active editor to request access')"
                                        @click="pingLockHolder()">
                                        {{ lexicon('btn_EditLock_PingEditor', 'Ping Editor') }}
                                    </x-button>

                                    <x-button type="button"
                                        variant="warning"
                                        size="sm"
                                        icon="bi-unlock"
                                        :tooltip="lexicon('tooltip_EditLock_ForceUnlock', 'Forcefully clear this edit lock (logged to Audit Trail)')"
                                        @click="forceUnlockArticle(modals.article.id, modals.article.article_title)">
                                        {{ lexicon('btn_EditLock_ForceUnlock', 'Force Unlock') }}
                                    </x-button>
                                </x-slot:actions>
                            </x-alert>
                        </div>

                        {{-- Published-Article Buffered Auto-Save Recovery Banner --}}
                        <div x-cloak x-show="pendingBuffer && !lockState.locked_by_another">
                            <x-alert type="info"
                                icon="bi-clock-history"
                                :title="lexicon('heading_EncyclopediaCodex_BufferedDraftFound', 'Unsaved Auto-Save Buffer Available')">
                                <p class="m-0">
                                    {{ lexicon('msg_EncyclopediaCodex_BufferedDraftPrompt', 'You have buffered auto-saved edits for this published article. Live canon has not been modified yet.') }}
                                </p>

                                <x-slot:actions>
                                    <x-button type="button"
                                        variant="secondary"
                                        size="sm"
                                        icon="bi-trash"
                                        :tooltip="lexicon('tooltip_EncyclopediaCodex_DiscardBuffer', 'Discard buffered edits and keep live published canon')"
                                        @click="discardAutoSaveBuffer()">
                                        {{ lexicon('btn_EncyclopediaCodex_DiscardBuffer', 'Discard Buffer') }}
                                    </x-button>

                                    <x-button type="button"
                                        variant="primary"
                                        size="sm"
                                        icon="bi-arrow-counterclockwise"
                                        :tooltip="lexicon('tooltip_EncyclopediaCodex_RestoreBuffer', 'Load your buffered edits into the editor')"
                                        @click="restoreAutoSaveBuffer()">
                                        {{ lexicon('btn_EncyclopediaCodex_RestoreBuffer', 'Restore Draft') }}
                                    </x-button>
                                </x-slot:actions>
                            </x-alert>
                        </div>

                        <x-meta type="modal" xAction="modals.article.action" xMethod="modals.article.method">
                            <x-metadata type="hidden" name="article_id" x-bind:value="modals.article.id ?? ''" />

                            <div class="cols-2">
                                <x-metadata type="text"
                                    name="article_title"
                                    id="codex_article_title"
                                    xModel="modals.article.article_title"
                                    @input="handleFieldInput()"
                                    :label="lexicon('label_common_Title', 'Article Title')"
                                    :tooltip="lexicon('tooltip_EncyclopediaCodex_TitleInput', 'Enter article title')"
                                    :required="true" />

                                <x-metadata type="text"
                                    name="article_category"
                                    id="codex_article_category"
                                    xModel="modals.article.article_category"
                                    @input="handleFieldInput()"
                                    :label="lexicon('label_common_Category', 'Category Namespace')"
                                    :tooltip="lexicon('tooltip_EncyclopediaCodex_CategoryInput', 'Enter category namespace (e.g. Technology, Species, History)')"
                                    :required="true" />
                            </div>

                            <div class="stack-xs">
                                <label class="text-xs font-bold text-input-muted uppercase text-wider">
                                    {{ lexicon('label_common_Content', 'Article Content') }}
                                </label>
                                <div class="editor-container bg-panel-sub border-panel border-rounded flex flex-col overflow-hidden"
                                    x-data="tiptapHelper(modals.article.article_text)"
                                    @tiptap-update="handleEditorUpdate($event.detail)"
                                    @set-editor-content.window="setEditorContent($event.detail.content)">
                                    <x-tt-tb name="article_text" />
                                </div>
                            </div>

                            <x-metadata type="hidden" name="is_visible" value="0" />
                            <x-metadata type="checkbox"
                                id="codex_is_visible"
                                name="is_visible"
                                value="1"
                                xModel="modals.article.is_visible"
                                :label="lexicon('label_common_ShowOnSite', 'Show on Site (Published)')"
                                :tooltip="lexicon('tooltip_EncyclopediaCodex_IsVisible', 'Published articles buffer auto-saves safely until you click Update')" />

                            <x-slot:bottom>
                                <div class="bar-between w-full">
                                    <div class="cluster-xs">
                                        <template x-if="autoSaveState === 'saving'">
                                            <x-badge type="pill" variant="warning" icon="bi-arrow-repeat">
                                                {{ lexicon('msg_common_Saving', 'Saving...') }}
                                            </x-badge>
                                        </template>

                                        <template x-if="autoSaveState === 'buffered'">
                                            <x-badge type="pill"
                                                variant="info"
                                                icon="bi-shield-check"
                                                :tooltip="lexicon('tooltip_EncyclopediaCodex_BufferedStatus', 'Auto-saved to your private buffer without altering live canon')">
                                                {{ lexicon('status_EncyclopediaCodex_Buffered', 'Buffered (Live Canon Safe)') }}
                                            </x-badge>
                                        </template>

                                        <template x-if="autoSaveState === 'saved'">
                                            <x-badge type="pill" variant="success" icon="bi-check-lg">
                                                {{ lexicon('status_common_AutoSaved', 'Draft Auto-Saved') }}
                                            </x-badge>
                                        </template>

                                        <template x-if="autoSaveState === 'waiting'">
                                            <x-badge type="pill" variant="muted" icon="bi-pencil">
                                                {{ lexicon('status_EncyclopediaCodex_WaitingTitle', 'Enter title to auto-save') }}
                                            </x-badge>
                                        </template>

                                        <template x-if="autoSaveState === 'locked'">
                                            <x-badge type="pill" variant="danger" icon="bi-lock-fill">
                                                {{ lexicon('status_EditLock_Locked', 'Locked') }}
                                            </x-badge>
                                        </template>

                                        <template x-if="autoSaveState === 'offline' || autoSaveState === 'error'">
                                            <x-badge type="pill" variant="warning" icon="bi-wifi-off">
                                                {{ lexicon('status_common_OfflineBuffer', 'Saved Locally') }}
                                            </x-badge>
                                        </template>
                                    </div>

                                    <div class="cluster-sm">
                                        <x-button type="button"
                                            variant="secondary"
                                            :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                                            @click="closeModal()">
                                            {{ lexicon('btn_common_Cancel', 'Cancel') }}
                                        </x-button>

                                        <x-button type="submit"
                                            variant="primary"
                                            icon="bi-save"
                                            x-bind:disabled="lockState.locked_by_another"
                                            :tooltip="lexicon('tooltip_EncyclopediaCodex_SaveArticle', 'Save encyclopedia article')">
                                            <span x-text="modals.article.mode === 'create'
                                                ? '{{ addslashes(lexicon('btn_EncyclopediaCodex_SaveArticle', 'Save Article')) }}'
                                                : '{{ addslashes(lexicon('btn_EncyclopediaCodex_UpdateArticle', 'Update Article')) }}'"></span>
                                        </x-button>
                                    </div>
                                </div>
                            </x-slot:bottom>
                        </x-meta>
                    </div>
                </x-modal>
            @endcan
        </x-slot:bottom>
    </x-grid-wrapper>
</div>
@endsection