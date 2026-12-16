{{-- resources/views/admin/encyclopedia_codex.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('admin_label_EncyclopediaCodexManager', 'Encyclopedia Codex Manager'))

@section('content')
<div x-data="encyclopediaCodexManager()"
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
                                  variant="success"
                                  size="sm"
                                  icon="bi-plus-lg"
                                  :tooltip="lexicon('tooltip_EncyclopediaCodex_CreateArticle', 'Create a new encyclopedia codex article')"
                                  @click="openModal('create')">
                            + {{ lexicon('btn_EncyclopediaCodex_CreateArticle', 'Create Article') }}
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
                <div id="codex-table-content" x-ref="codexTableContent">
                    <x-table type="admin"
                             :headers="[
                                 lexicon('label_common_Title', 'Article Title'),
                                 lexicon('label_common_Category', 'Category'),
                                 lexicon('label_common_Status', 'Status'),
                                 lexicon('label_common_Actions', 'Actions')
                             ]"
                             :emptyText="lexicon('msg_EncyclopediaCodex_NoArticles', 'No encyclopedia codex articles found.')">
                        @foreach($articles ?? [] as $article)
                            @php
                                $statusTooltip =$article->is_visible
                                    ? lexicon('tooltip_EncyclopediaCodex_StatusPublished', 'This article is live and visible')
                                    : lexicon('tooltip_EncyclopediaCodex_StatusHidden', 'This article is hidden from view');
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
                                    <x-badge type="pill"
                                             :variant="$article->is_visible ? 'success' : 'warning'"
                                             :tooltip="$statusTooltip">
                                        {{ $article->is_visible ? lexicon('label_common_Published', 'Published') : lexicon('label_common_Hidden', 'Hidden') }}
                                    </x-badge>
                                </td>
                                <x-slot:actions>
                                    @can('manage_encyclopedia_codex')
                                                                                <x-button type="button"
                                                                                          variant="ghost"
                                                                                          size="sm"
                                                                                          icon="bi-pencil"
                                                                                          :tooltip="lexicon('tooltip_common_Edit', 'Edit this codex article')"
                                                                                          @click="openModal('edit', {{ Js::from([
                                                                                              'id' => $article->id,
                                                                                              'article_title' => $article->article_title,
                                                                                              'article_category' => $article->article_category,
                                                                                              'article_text' => $article->article_text,
                                                                                              'is_visible' => (bool) $article->is_visible,
                                                                                          ]) }})">
                                                                                    {{ lexicon('btn_common_Edit', 'Edit') }}
                                                                                </x-button>

                                                                                <x-button type="button"
                                                                                          variant="danger"
                                                                                          size="sm"
                                                                                          icon="bi-trash"
                                                                                          :tooltip="lexicon('tooltip_common_Delete', 'Delete this article permanently')"
                                                                                          x-data="deleteAction('/admin/encyclopedia-codex/{{ $article->id }}', 'DELETE', '{{ addslashes($article->article_title) }}')"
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
                <div x-ref="codexModalContent">
                    <x-modal show="modals.article.open" onClose="closeModal()" maxWidth="4xl">
                        <x-slot:top>
                            <span x-text="modals.article.mode === 'create'
                                ? '{{ addslashes(lexicon('label_EncyclopediaCodex_CreateTitle', 'Create Encyclopedia Article')) }}'
                                : '{{ addslashes(lexicon('label_EncyclopediaCodex_EditTitle', 'Edit Encyclopedia Article')) }}'"></span>
                        </x-slot:top>

                        <x-meta type="modal" xAction="modals.article.action" xMethod="modals.article.method">
                            <div class="cols-2">
                                <x-metadata type="text"
                                            name="article_title"
                                            id="codex_article_title"
                                            xModel="modals.article.article_title"
                                            :label="lexicon('label_common_Title', 'Article Title')"
                                            :tooltip="lexicon('tooltip_EncyclopediaCodex_TitleInput', 'Enter article title')"
                                            :required="true" />

                                <x-metadata type="text"
                                            name="article_category"
                                            id="codex_article_category"
                                            xModel="modals.article.article_category"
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
                                     @tiptap-update="modals.article.article_text = $event.detail"
                                     @set-editor-content.window="setEditorContent($event.detail.content)">
                                    <x-tt-tb name="article_text" />
                                </div>
                            </div>

                            <input type="hidden" name="is_visible" value="0">
                            <x-metadata type="checkbox"
                                        id="codex_is_visible"
                                        name="is_visible"
                                        value="1"
                                        xModel="modals.article.is_visible"
                                        :label="lexicon('label_common_ShowOnSite', 'Show on Site (Published)')" />

                            <x-slot:bottom>
                                <x-button type="button"
                                          variant="secondary"
                                          :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                                          @click="closeModal()">
                                    {{ lexicon('btn_common_Cancel', 'Cancel') }}
                                </x-button>

                                <x-button type="submit"
                                          variant="primary"
                                          icon="bi-save"
                                          :tooltip="lexicon('tooltip_EncyclopediaCodex_SaveArticle', 'Save encyclopedia article')">
                                    <span x-text="modals.article.mode === 'create'
                                        ? '{{ addslashes(lexicon('btn_EncyclopediaCodex_SaveArticle', 'Save Article')) }}'
                                        : '{{ addslashes(lexicon('btn_EncyclopediaCodex_UpdateArticle', 'Update Article')) }}'"></span>
                                </x-button>
                            </x-slot:bottom>
                        </x-meta>
                    </x-modal>
                </div>
            @endcan
        </x-slot:bottom>
    </x-grid-wrapper>
</div>
@endsection