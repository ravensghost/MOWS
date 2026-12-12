// resources/js/managers/thematicBindingManager.js

/**
 * Create a fresh default state object for the Upload Skin modal.
 *
 * @param {string} [action='/admin/thematic-bindings/upload']
 * @returns {Object}
 */
function createDefaultUploadSkinState(action = '/admin/thematic-bindings/upload') {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        action,
        method: 'POST',
    };
}

/**
 * Thematic Bindings & Skin Engine Manager
 * Handles skin archive uploads, theme CSS variable search/filtering, and DOM refreshes.
 */
export default function thematicBindingManager() {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            uploadSkin: createDefaultUploadSkinState(),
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
            const selector = '[data-search-item], [data-theme-var-item], [data-var-search-item]';
            if (window.Search && this.$el?.querySelector(selector)) {
                try {
                    this.searchHelperInstance = window.Search.create(
                        selector,
                        ['label', 'key', 'usage'],
                        { threshold: 0.35, ignoreLocation: true }
                    );
                } catch (error) {
                    console.error('[ThematicBindingManager] Search initialisation failed:', error);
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
            this.filteredIds = Array.isArray(results) ? results.map(String) : [];
        },

        isItemVisible(idOrKey) {
            const query = this.searchQuery.trim().toLowerCase();
            if (!query) {
                return true;
            }

            // Changed: check !== null so an empty Fuse.js result [] returns false instead of falling back
            if (this.filteredIds !== null) {
                return this.filteredIds.includes(String(idOrKey));
            }

            // Fallback only runs if Fuse.js did not initialise (filteredIds === null)
            return String(idOrKey || '').toLowerCase().includes(query);
        },

        hasVisibleVarsInGroup(varKeys = []) {
            if (!this.searchQuery.trim() || this.filteredIds === null) {
                return true;
            }

            return Array.isArray(varKeys) && varKeys.some((key) => this.isItemVisible(key));
        },

        // 4. Modal Handlers (Using window.Modal utility)
        openUploadModal(baseUrl = '/admin/thematic-bindings/upload') {
            window.Modal.create(
                this.modals.uploadSkin,
                createDefaultUploadSkinState(baseUrl),
                baseUrl
            );
        },

        closeUploadModal() {
            window.Modal.close(this.modals.uploadSkin);
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            this.closeUploadModal();

            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['skinsTableWrapper', 'thematicBindingsWrapper'],
                    () => {
                        this.$nextTick(() => this.initSearch());
                    },
                    false
                );
            }
        },
    };
}