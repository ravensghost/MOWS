// resources/js/managers/bulletinManager.js

/**
 * Create a fresh default state object for the Bulletin modal.
 *
 * @param {string} [baseUrl='/admin/bulletins']
 * @returns {Object}
 */
function createDefaultBulletinState(baseUrl = '/admin/bulletins') {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        bulletin_title: '',
        bulletin_text: '',
        action: baseUrl,
        method: 'POST',
    };
}

/**
 * Portal Bulletins & Announcements Manager
 * Handles bulletin fuzzy search, TipTap editor synchronisation, and modal CRUD.
 */
export default function bulletinManager() {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            bulletin: createDefaultBulletinState(),
        },
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
            this.$watch('searchQuery', () => {
                this.performSearch();
            });
        },

        // 3. Search & Filtering (Fuse.js Integration)
        initSearch() {
            const selector = '[data-search-item], [data-news-item]';
            if (window.Search && this.$el?.querySelector(selector)) {
                try {
                    this.searchHelperInstance = window.Search.create(
                        selector,
                        ['bulletin_title', 'date'],
                        { threshold: 0.35 }
                    );
                } catch (error) {
                    console.error('[BulletinManager] Search initialisation failed:', error);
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
            this.filteredIds = Array.isArray(results) ? results.map(Number) : [];
        },

        isItemVisible(id) {
            if (!this.searchQuery.trim() || this.filteredIds === null) {
                return true;
            }

            return this.filteredIds.includes(Number(id));
        },

        // 4. Modal Handlers (Using window.Modal utility)
        openModal(mode = 'create', data = {}, baseUrl = '/admin/bulletins') {
            if (mode === 'create') {
                window.Modal.create(
                    this.modals.bulletin,
                    createDefaultBulletinState(baseUrl),
                    baseUrl
                );
            } else {
                window.Modal.edit(
                    this.modals.bulletin,
                    {
                        ...createDefaultBulletinState(baseUrl),
                        ...data,
                        bulletin_title: data.bulletin_title ?? '',
                        bulletin_text: data.bulletin_text ?? '',
                    },
                    (id) => `${baseUrl}/${id}`
                );
            }

            this.$nextTick(() => {
                window.dispatchEvent(new CustomEvent('set-editor-content', {
                    detail: { content: this.modals.bulletin.bulletin_text || '' },
                }));
            });
        },

        closeModal() {
            window.Modal.close(this.modals.bulletin);
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['newsTableContent', 'bulletinsTableContent'],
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