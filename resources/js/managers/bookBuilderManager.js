// resources/js/managers/bookBuilderManager.js

/**
 * Books & Hybrid Grids Builder Manager
 * Manages Portal Books, 12-column Hybrid Grids, module manifest syncing,
 * optimistic concurrency timestamps, and per-book module content editing.
 *
 * @param {Array<Object>} [initialGrids=[]]
 * @param {Array<Object>} [availableModules=[]]
 * @param {Object} [moduleRegistry={}]
 * @param {Object} [builderConfig={}]
 */
export default function bookBuilderManager(
    initialGrids = [],
    availableModules = [],
    moduleRegistry = {},
    builderConfig = {}
) {
    return {
        // 1. State Properties Upfront (Unified Modals & State Contract)
        modals: {
            grid: {
                isOpen: false,
                open: false,
                mode: 'create',
                id: '',
                grid_title: '',
                grid_synopsis: '',
                expected_updated_at: '',
                grid_modules: [
                    { id: '', grid_module_title: 'content', column_span: 12, row_span: 1 },
                ],
                action: '/admin/grids',
                method: 'POST',
            },
            book: {
                isOpen: false,
                open: false,
                mode: 'create',
                id: '',
                book_title: '',
                book_url: '',
                grid_id: '',
                is_published: true,
                expected_updated_at: '',
                action: '/admin/books',
                method: 'POST',
            },
            module: {
                isOpen: false,
                open: false,
                mode: 'edit',
                id: '',
                module_title: '',
                module_token: '',
                access_clearance: '',
                is_visible: true,
                book_config: {},
                action: '/admin/modules',
                method: 'PUT',
            },
            moduleContent: {
                isOpen: false,
                moduleId: null,
                moduleTitle: '',
                moduleToken: '',
                fields: [],
                values: {},
            },
        },
        availableGrids: initialGrids || [],
        bookId: builderConfig.bookId ?? null,
        expectedUpdatedAt: String(builderConfig.expectedUpdatedAt ?? ''),
        moduleData: Object.keys(moduleRegistry || {}).length > 0 ? moduleRegistry : (availableModules || {}),
        selectedGridId: String(builderConfig.selectedGridId ?? ''),
        gridCellMap: builderConfig.gridCellMap || {},
        moduleConfigs: builderConfig.moduleConfigs || {},
        moduleManifests: builderConfig.moduleManifests || {},
        isSyncing: false,
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,

        get activeGridCells() {
            return this.gridCellMap[String(this.selectedGridId)] || [];
        },

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
        },

        // 3. Search & Filtering (Fuse.js Integration)
        initSearch() {
            const selector = '[data-search-item], [data-grid-item], [data-book-item]';
            if (!window.Search || !this.$el?.querySelector(selector)) {
                return;
            }

            const keys = ['title', 'name', 'book_title', 'grid_title', 'book_url'];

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

        // 4. Modal & Action Handlers (Using window.Modal & window.Fetch)
        addGridModule() {
            if (!Array.isArray(this.modals.grid.grid_modules)) {
                this.modals.grid.grid_modules = [];
            }
            this.modals.grid.grid_modules.push({
                id: '',
                grid_module_title: '',
                column_span: 12,
                row_span: 1,
            });
        },

        removeGridModule(index) {
            if (Array.isArray(this.modals.grid.grid_modules) && this.modals.grid.grid_modules.length > 1) {
                this.modals.grid.grid_modules.splice(index, 1);
            }
        },

        applyThreeSlotPreset() {
            // [FUTURE: Track 1 | Full-Page 7-Slot Grid] Replace 3-slot preset with canonical 7-slot shell preset.
            this.modals.grid.grid_modules = [
                { id: '', grid_module_title: 'top', column_span: 12, row_span: 1 },
                { id: '', grid_module_title: 'middle', column_span: 12, row_span: 1 },
                { id: '', grid_module_title: 'bottom', column_span: 12, row_span: 1 },
            ];
        },

        openModuleContentModal(moduleId, moduleTitle, moduleToken) {
            const key = String(moduleId);
            const manifestFields = this.moduleManifests[moduleToken] || {};
            const currentValues = this.moduleConfigs[key] || {};

            const fields = Object.entries(manifestFields).map(([fieldKey, def]) => ({
                key: fieldKey,
                type: def.type || 'text',
                label: def.label || fieldKey,
                defaultValue: def.default ?? '',
            }));

            const values = {};
            fields.forEach((f) => {
                values[f.key] = currentValues[f.key] !== undefined ? currentValues[f.key] : f.defaultValue;
            });

            this.modals.moduleContent.moduleId = key;
            this.modals.moduleContent.moduleTitle = moduleTitle;
            this.modals.moduleContent.moduleToken = moduleToken;
            this.modals.moduleContent.fields = fields;
            this.modals.moduleContent.values = values;
            this.modals.moduleContent.isOpen = true;

            const richField = fields.find((f) => f.type === 'richtext');
            if (richField) {
                this.$nextTick(() => {
                    window.dispatchEvent(new CustomEvent('set-editor-content', {
                        detail: { content: String(values[richField.key] ?? '') },
                    }));
                });
            }
        },

        async saveModuleContent() {
            const key = String(this.modals.moduleContent.moduleId || '');
            if (!key) {
                return;
            }

            // Read live HTML directly from <x-tt-tb>'s hidden input (modal teleports to <body>)
            const richField = (this.modals.moduleContent.fields || []).find((f) => f.type === 'richtext');
            if (richField) {
                const hiddenInput = document.querySelector('input[name="module_richtext_content"]');
                if (hiddenInput) {
                    this.modals.moduleContent.values[richField.key] = hiddenInput.value;
                }
            }

            const cleanValues = {};
            Object.entries(this.modals.moduleContent.values || {}).forEach(([k, v]) => {
                cleanValues[k] = typeof v === 'string' || typeof v === 'number' ? String(v) : '';
            });

            this.moduleConfigs[key] = cleanValues;

            // If editing an existing Book, save directly to the database via AJAX
            if (this.bookId) {
                try {
                    const { ok, data } = await window.Fetch.put(
                        `/admin/books/${this.bookId}/modules/${key}/config`,
                        {
                            book_config: cleanValues,
                            expected_updated_at: this.expectedUpdatedAt || '',
                        },
                        {
                            loading: true,
                            loadingTitle: 'Saving Module Content...',
                            loadingHtml: 'Updating module configuration in the database...',
                        }
                    );

                    if (ok) {
                        if (data?.data?.updated_at) {
                            this.expectedUpdatedAt = String(data.data.updated_at);
                        }
                        this.modals.moduleContent.isOpen = false;
                        if (window.Swal && typeof window.Swal.toast === 'function') {
                            window.Swal.toast('success', data?.message || 'Module content saved successfully.');
                        }
                    } else if (window.Swal && typeof window.Swal.error === 'function') {
                        window.Swal.error('Error', data?.message || 'Failed to save module content.');
                    }
                } catch (err) {
                    console.error('[BookBuilderManager] Failed to save module config:', err);
                }
                return;
            }

            // New unsaved book fallback: stage in memory until Create Book is clicked
            this.modals.moduleContent.isOpen = false;
            if (window.Swal && typeof window.Swal.toast === 'function') {
                window.Swal.toast('info', 'Module content staged. Click Create Book to save.');
            }
        },

        openModal(mode = 'create', data = {}, target = 'grid') {
            if (target === 'book') {
                const baseUrl = '/admin/books';
                if (mode === 'edit') {
                    window.Modal.edit(
                        this.modals.book,
                        {
                            ...data,
                            expected_updated_at: data.expected_updated_at ?? '',
                        },
                        (id) => `${baseUrl}/${id}`
                    );
                } else {
                    window.Modal.create(
                        this.modals.book,
                        {
                            book_title: '',
                            book_url: '',
                            grid_id: '',
                            is_published: true,
                            expected_updated_at: '',
                        },
                        baseUrl
                    );
                }
                return;
            }

            if (target === 'module') {
                const baseUrl = '/admin/modules';
                window.Modal.edit(this.modals.module, data, (id) => `${baseUrl}/${id}`);
                return;
            }

            const baseUrl = '/admin/grids';
            if (mode === 'edit') {
                const clonedCells = Array.isArray(data.grid_modules) && data.grid_modules.length > 0
                    ? data.grid_modules.map((cell) => ({
                        id: cell.id ?? '',
                        grid_module_title: cell.grid_module_title ?? '',
                        column_span: Number(cell.column_span ?? 12),
                        row_span: Number(cell.row_span ?? 1),
                    }))
                    : [{ id: '', grid_module_title: 'content', column_span: 12, row_span: 1 }];

                window.Modal.edit(
                    this.modals.grid,
                    {
                        ...data,
                        expected_updated_at: data.expected_updated_at ?? '',
                        grid_modules: clonedCells,
                    },
                    (id) => `${baseUrl}/${id}`
                );
            } else {
                window.Modal.create(
                    this.modals.grid,
                    {
                        grid_title: '',
                        grid_synopsis: '',
                        expected_updated_at: '',
                        grid_modules: [
                            { id: '', grid_module_title: 'content', column_span: 12, row_span: 1 },
                        ],
                    },
                    baseUrl
                );
            }
        },

        closeModal(target = null) {
            window.Modal.close(this.modals, target);
        },

        async syncModules() {
            if (this.isSyncing) {
                return;
            }
            this.isSyncing = true;

            try {
                const { ok, data } = await window.Fetch.post('/admin/modules/sync', {}, {
                    loading: true,
                    loadingTitle: 'Synchronising Modules...',
                    loadingHtml: 'Scanning resources/views/modules for manifest declarations...',
                });

                if (ok) {
                    if (window.Swal && typeof window.Swal.toast === 'function') {
                        window.Swal.toast('success', data?.message || 'Modules synchronised successfully.');
                    }
                    await this.refreshDOM();
                }
            } catch (err) {
                console.error('[BookBuilderManager] Module sync error:', err);
            } finally {
                this.isSyncing = false;
            }
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['booksContent'],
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