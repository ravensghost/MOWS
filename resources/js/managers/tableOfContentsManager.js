// resources/js/managers/tableOfContentsManager.js

/**
 * Create a fresh default state object for the Table of Contents entry modal.
 *
 * @param {string} [baseUrl='/admin/table-of-contents']
 * @returns {Object}
 */
function createDefaultEntryState(baseUrl = '/admin/table-of-contents') {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        parent_entry_id: '',
        group_title: '',
        group_sort_order: 0,
        translation_code_key: '',
        destination_url: '',
        display_location: 'primary',
        access_clearance: 'public',
        required_permission: '',
        window_target: '_self',
        entry_sort_order: 0,
        is_visible: true,
        expected_updated_at: '',
        action: baseUrl,
        method: 'POST',
    };
}

/**
 * Table of Contents Manager
 * Manages primary navigation links, nested dropdowns, context drawer groups,
 * optimistic concurrency timestamps, and Fuse.js search filtering.
 */
export default function tableOfContentsManager() {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            entry: createDefaultEntryState(),
        },
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,
        isLoading: false,

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
        },

        // 3. Search & Filtering (Fuse.js Integration)
        initSearch() {
            const selector = '[data-search-item], [data-navigation-item]';
            if (!window.Search || !this.$el?.querySelector(selector)) {
                return;
            }

            const keys = ['group_title', 'destination_url', 'translation_code_key'];

            if (typeof window.Search.bind === 'function') {
                window.Search.bind(this, selector, keys, { threshold: 0.35 });
                return;
            }

            try {
                this.searchHelperInstance = window.Search.create(selector, keys, { threshold: 0.35 });
            } catch {
                this.searchHelperInstance = null;
            }

            if (!this._searchWatcherBound) {
                this._searchWatcherBound = true;
                this.$watch('searchQuery', (val) => {
                    if (!val.trim() || !this.searchHelperInstance) {
                        this.filteredIds = null;
                        return;
                    }
                    const results = this.searchHelperInstance.search(val.trim());
                    this.filteredIds = results ? results.map((res) => String(res.id ?? res)) : [];
                });
            }
        },

        isItemVisible(id) {
            if (!this.searchQuery.trim() || this.filteredIds === null) {
                return true;
            }

            return this.filteredIds.includes(String(id));
        },

        // 4. Modal Handlers (Using window.Modal utility)
        openModal(mode = 'create', data = {}, baseUrl = '/admin/table-of-contents') {
            if (mode === 'edit') {
                window.Modal.edit(
                    this.modals.entry,
                    {
                        ...createDefaultEntryState(baseUrl),
                        ...data,
                        parent_entry_id: String(data.parent_entry_id ?? ''),
                        group_title: String(data.group_title ?? ''),
                        display_location: String(data.display_location ?? 'primary'),
                        access_clearance: String(data.access_clearance ?? 'public'),
                        required_permission: String(data.required_permission ?? ''),
                        window_target: String(data.window_target ?? '_self'),
                        is_visible: data.is_visible !== undefined ? Boolean(data.is_visible) : true,
                        expected_updated_at: String(data.expected_updated_at ?? ''),
                    },
                    (id) => `${baseUrl}/${id}`
                );
            } else {
                window.Modal.create(
                    this.modals.entry,
                    {
                        ...createDefaultEntryState(baseUrl),
                        ...data,
                        expected_updated_at: '',
                    },
                    baseUrl
                );
            }

            this.$nextTick(() => {
                if (window.Select) {
                    window.Select.setValue('#modal_parent_entry_id', this.modals.entry.parent_entry_id, true);
                    window.Select.setValue('#modal_group_title', this.modals.entry.group_title, true);
                    window.Select.setValue('#modal_display_location', this.modals.entry.display_location, true);
                    window.Select.setValue('#modal_access_clearance', this.modals.entry.access_clearance, true);
                    window.Select.setValue('#modal_window_target', this.modals.entry.window_target, true);
                    window.Select.setValue('#modal_required_permission', this.modals.entry.required_permission, true);
                }
            });
        },

        closeModal() {
            window.Modal.close(this.modals.entry);
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['tableOfContentsContent'],
                    () => {
                        this.closeModal();
                        this.$nextTick(() => {
                            this.initSearch();
                        });
                    },
                    false
                );
            } else {
                this.closeModal();
            }
        },
    };
}