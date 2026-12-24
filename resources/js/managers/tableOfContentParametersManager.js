// resources/js/managers/tableOfContentParametersManager.js

/**
 * Create a fresh default state object for the Table of Contents parameter modal.
 *
 * @param {string} [baseUrl='/admin/table-of-contents/options']
 * @returns {Object}
 */
function createDefaultParameterState(baseUrl = '/admin/table-of-contents/options') {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: null,
        parameterId: null,
        parameter_mode: 'group',
        parameter_value: '',
        parameter_title: '',
        parameter_sort_order: 0,
        expected_updated_at: '',
        action: baseUrl,
        method: 'POST',
    };
}

/**
 * Table of Contents Parameters Manager
 * Manages custom navigation groups, display locations, access clearance options,
 * optimistic concurrency timestamps, and Fuse.js search filtering.
 */
export default function tableOfContentParametersManager() {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            parameter: createDefaultParameterState(),
        },
        isSubmitting: false,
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
            const selector = '[data-search-item], [data-toc-parameter-item]';
            if (!window.Search || !this.$el?.querySelector(selector)) {
                return;
            }

            const keys = ['parameter_title', 'parameter_value', 'parameter_mode'];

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
        openModal(mode = 'create', data = {}, baseUrl = '/admin/table-of-contents/options') {
            if (mode === 'edit') {
                const recordId = data.parameterId ?? data.id ?? null;
                window.Modal.edit(
                    this.modals.parameter,
                    {
                        ...createDefaultParameterState(baseUrl),
                        ...data,
                        id: recordId,
                        parameterId: recordId,
                        expected_updated_at: String(data.expected_updated_at ?? ''),
                    },
                    (id) => `${baseUrl}/${id}`
                );
            } else {
                window.Modal.create(
                    this.modals.parameter,
                    {
                        ...createDefaultParameterState(baseUrl),
                        parameter_mode: data.parameter_mode || 'group',
                        expected_updated_at: '',
                    },
                    baseUrl
                );
            }
        },

        closeModal() {
            window.Modal.close(this.modals.parameter);
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['tableOfContentParametersContent'],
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