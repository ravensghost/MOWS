// resources/js/managers/encyclopediaCodexManager.js

/**
 * Create a fresh default state object for the Encyclopedia Codex article modal.
 *
 * @returns {Object}
 */
function createDefaultArticleState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        method: 'POST',
        action: '/admin/encyclopedia-codex',
        id: null,
        article_title: '',
        article_category: 'General',
        article_text: '',
        is_visible: true,
    };
}

/**
 * Encyclopedia Codex Manager
 * Powers both the Admin Encyclopedia Codex Hub (CRUD + TipTap modal)
 * and the public Encyclopedia Codex module (fuzzy search + category filtering).
 */
export default function encyclopediaCodexManager() {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            article: createDefaultArticleState(),
        },
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,
        isLoading: false,

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
            this.$watch('searchQuery', () => {
                this.performSearch();
            });
        },

        // 3. Search & Filtering (Fuse.js Integration)
        initSearch() {
            const selector = '[data-search-item]';
            if (window.Search && this.$el?.querySelector(selector)) {
                try {
                    this.searchHelperInstance = window.Search.create(
                        selector,
                        [
                            'article_title',
                            'article_category',
                            'article_text',
                            'articleTitle',
                            'articleCategory',
                            'articleText',
                        ],
                        { threshold: 0.35 }
                    );
                } catch (error) {
                    console.error('[EncyclopediaCodexManager] Search initialisation failed:', error);
                    this.searchHelperInstance = null;
                }
            }

            this.performSearch();
        },

        performSearch() {
            const query = this.searchQuery.trim();
            if (!query || !this.searchHelperInstance) {
                this.filteredIds = null;
                return;
            }

            const results = this.searchHelperInstance.search(query);
            this.filteredIds = Array.isArray(results)
                ? results.map((res) => String(res?.item?.id ?? res?.id ?? res))
                : [];
        },

        isItemVisible(id) {
            if (!this.searchQuery.trim() || this.filteredIds === null) {
                return true;
            }

            return this.filteredIds.includes(String(id));
        },

        // 4. Modal Handlers (Using window.Modal utility)
        openModal(mode = 'create', data = {}, baseUrl = '/admin/encyclopedia-codex') {
            if (mode === 'edit') {
                window.Modal.edit(
                    this.modals.article,
                    {
                        ...createDefaultArticleState(),
                        ...data,
                        article_title: data.article_title ?? '',
                        article_category: data.article_category ?? 'General',
                        article_text: data.article_text ?? '',
                        is_visible: data.is_visible !== undefined ? Boolean(data.is_visible) : true,
                    },
                    (id) => `${baseUrl}/${id}`
                );
            } else {
                window.Modal.create(
                    this.modals.article,
                    createDefaultArticleState(),
                    baseUrl
                );
            }

            this.$nextTick(() => {
                window.dispatchEvent(new CustomEvent('set-editor-content', {
                    detail: { content: this.modals.article.article_text || '' },
                }));
            });
        },

        closeModal() {
            window.Modal.close(this.modals.article);
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['codexTableContent', 'codexModalContent'],
                    () => {
                        this.closeModal();
                        this.$nextTick(() => this.initSearch());
                    },
                    false
                );
            } else {
                this.closeModal();
                this.$nextTick(() => this.initSearch());
            }
        },
    };
}