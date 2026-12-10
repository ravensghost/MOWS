// resources/js/managers/divisionManager.js

/**
 * Create a fresh default state object for the Division modal.
 *
 * @returns {Object}
 */
function createDefaultDivisionState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        division_title: '',
        division_base_colour: '#374151FF',
        division_synopsis: '',
        division_sort_order: 0,
        is_visible: true,
        division_catalogue_id: '',
        insignia_catalogue_id: '',
        action: '/admin/divisions',
        method: 'POST',
    };
}

/**
 * Create a fresh default state object for the Assignment modal.
 *
 * @returns {Object}
 */
function createDefaultAssignmentState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        division_id: '',
        division_title: '',
        division_base_colour: '#374151FF',
        assignment_title: '',
        assignment_synopsis: '',
        assignment_sort_order: 0,
        maximum_occupants: 1,
        is_recruitment_open: true,
        is_visible: true,
        action: '/admin/assignments',
        method: 'POST',
    };
}

/**
 * Create a fresh default state object for the Division Catalogue modal.
 *
 * @returns {Object}
 */
function createDefaultCatalogueState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        catalogue_title: '',
        catalogue_synopsis: '',
        is_visible: true,
        action: '/admin/divisions/catalogues',
        method: 'POST',
    };
}

/**
 * Create a fresh default state object for the Assign Divisions to Catalogue modal.
 *
 * @returns {Object}
 */
function createDefaultAssignCatalogueState() {
    return {
        isOpen: false,
        open: false,
        mode: 'edit',
        id: '',
        catalogue_title: '',
        division_ids: [],
        action: '/admin/divisions/catalogues',
        method: 'POST',
    };
}

/**
 * Create a fresh default state object for the Divisions JSON Import modal.
 *
 * @returns {Object}
 */
function createDefaultImportState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        action: '/admin/divisions/import',
        method: 'POST',
    };
}

/**
 * Organisational Divisions, Assignments & Catalogues Manager
 * Handles CRUD modals, AI synopsis generation, TomSelect bindings, and JSON manifest imports.
 *
 * @param {Object} [config={}]
 * @param {string} [config.aiEndpoint='/admin/divisions/generate-synopsis']
 * @param {string} [config.emptyNameMsg='Please enter a Division Title first.']
 */
export default function divisionManager({
    aiEndpoint = '/admin/divisions/generate-synopsis',
    emptyNameMsg = 'Please enter a Division Title first.',
} = {}) {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            division: createDefaultDivisionState(),
            assignment: createDefaultAssignmentState(),
            catalogue: createDefaultCatalogueState(),
            assignCatalogue: createDefaultAssignCatalogueState(),
            import: createDefaultImportState(),
        },
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,
        isGeneratingAi: false,
        divisionTomSelect: null,
        aiEndpoint,
        emptyNameMsg,
        importMode: 'merge',

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
            this.$watch('searchQuery', () => {
                this.performSearch();
            });
            this.$nextTick(() => {
                this.initTomSelect();
            });
        },

        // 3. Search & Filtering (Fuse.js Integration)
        initSearch() {
            const selector = '[data-search-item], [data-division-item]';
            if (window.Search && this.$el?.querySelector(selector)) {
                try {
                    this.searchHelperInstance = window.Search.create(
                        selector,
                        ['division_title', 'division_synopsis', 'assignments'],
                        { threshold: 0.35 }
                    );
                } catch (error) {
                    console.error('[DivisionManager] Search initialisation failed:', error);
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

        isAssignmentVisible(assignmentTitle = '', assignmentSynopsis = '', divisionTitle = '') {
            const query = this.searchQuery.trim().toLowerCase();
            if (!query) {
                return true;
            }

            return [divisionTitle, assignmentTitle, assignmentSynopsis].some((value) =>
                String(value || '').toLowerCase().includes(query)
            );
        },

        initTomSelect() {
            const selectEl = document.getElementById('edit_assignment_division_id');
            if (selectEl && window.Select && !this.divisionTomSelect) {
                this.divisionTomSelect = window.Select.init(selectEl, {
                    create: false,
                    onChange: (val) => {
                        this.modals.assignment.division_id = val;
                    },
                });
            }
        },

        syncDivisionSelect(divisionId) {
            const selectEl = document.getElementById('edit_assignment_division_id');
            if (selectEl && window.Select) {
                window.Select.setValue(selectEl, divisionId ? String(divisionId) : '', true);
            }
        },

        refreshAutosize() {
            this.$nextTick(() => {
                if (!window.Autosize || !this.$el) {
                    return;
                }

                this.$el
                    .querySelectorAll(
                        'textarea[name="division_synopsis"], textarea[name="assignment_synopsis"], textarea[name="catalogue_synopsis"]'
                    )
                    .forEach((el) => window.Autosize.update(el));
            });
        },

        // 4. Modal & Action Handlers (Using window.Modal & window.Fetch)
        openModal(mode = 'create', data = {}, target = 'division') {
            const divisionBaseUrl = '/admin/divisions';
            const assignmentBaseUrl = '/admin/assignments';

            if (target === 'division') {
                if (mode === 'create') {
                    window.Modal.create(
                        this.modals.division,
                        {
                            ...createDefaultDivisionState(),
                            division_catalogue_id: data.division_catalogue_id ? String(data.division_catalogue_id) : '',
                            insignia_catalogue_id: data.insignia_catalogue_id ? String(data.insignia_catalogue_id) : '',
                        },
                        divisionBaseUrl
                    );
                } else {
                    window.Modal.edit(
                        this.modals.division,
                        {
                            ...createDefaultDivisionState(),
                            id: data.id,
                            division_title: data.division_title ?? '',
                            division_base_colour: data.division_base_colour || '#374151FF',
                            division_synopsis: data.division_synopsis ?? '',
                            division_sort_order: Number(data.division_sort_order ?? 0),
                            is_visible: data.is_visible !== undefined ? Boolean(data.is_visible) : true,
                            division_catalogue_id: data.division_catalogue_id ? String(data.division_catalogue_id) : '',
                            insignia_catalogue_id: data.insignia_catalogue_id ? String(data.insignia_catalogue_id) : '',
                        },
                        (id) => `${divisionBaseUrl}/${id}`
                    );
                }

                this.refreshAutosize();
                return;
            }

            if (target === 'assignment') {
                const divisionId = data.division_id ? String(data.division_id) : '';

                if (mode === 'create') {
                    window.Modal.create(
                        this.modals.assignment,
                        {
                            ...createDefaultAssignmentState(),
                            division_id: divisionId,
                            division_title: data.division_title ?? '',
                            division_base_colour: data.division_base_colour || '#374151FF',
                        },
                        assignmentBaseUrl
                    );
                } else {
                    window.Modal.edit(
                        this.modals.assignment,
                        {
                            ...createDefaultAssignmentState(),
                            id: data.id,
                            division_id: divisionId,
                            assignment_title: data.assignment_title ?? '',
                            assignment_synopsis: data.assignment_synopsis ?? '',
                            assignment_sort_order: Number(data.assignment_sort_order ?? 0),
                            maximum_occupants: Number(data.maximum_occupants ?? 1),
                            is_recruitment_open: data.is_recruitment_open !== undefined
                                ? Boolean(data.is_recruitment_open)
                                : true,
                            is_visible: data.is_visible !== undefined ? Boolean(data.is_visible) : true,
                        },
                        (id) => `${assignmentBaseUrl}/${id}`
                    );
                }

                this.$nextTick(() => {
                    this.syncDivisionSelect(divisionId);
                    this.refreshAutosize();
                });
                return;
            }

            if (target === 'catalogue') {
                const catalogueBaseUrl = `${divisionBaseUrl}/catalogues`;

                if (mode === 'edit') {
                    window.Modal.edit(
                        this.modals.catalogue,
                        {
                            ...createDefaultCatalogueState(),
                            id: data.id,
                            catalogue_title: data.catalogue_title ?? '',
                            catalogue_synopsis: data.catalogue_synopsis ?? '',
                            is_visible: data.is_visible !== undefined ? Boolean(data.is_visible) : true,
                        },
                        (id) => `${catalogueBaseUrl}/${id}`
                    );
                } else {
                    window.Modal.create(
                        this.modals.catalogue,
                        createDefaultCatalogueState(),
                        catalogueBaseUrl
                    );
                }

                this.refreshAutosize();
                return;
            }

            if (target === 'assignCatalogue') {
                const catalogueBaseUrl = `${divisionBaseUrl}/catalogues`;

                window.Modal.edit(
                    this.modals.assignCatalogue,
                    {
                        ...createDefaultAssignCatalogueState(),
                        id: data.id ?? '',
                        catalogue_title: data.catalogue_title ?? '',
                        division_ids: Array.isArray(data.division_ids)
                            ? data.division_ids.map(String)
                            : [],
                    },
                    (id) => `${catalogueBaseUrl}/${id}/assign`
                );
                this.modals.assignCatalogue.method = 'POST';
                return;
            }

            if (target === 'import') {
                window.Modal.create(
                    this.modals.import,
                    createDefaultImportState(),
                    `${divisionBaseUrl}/import`
                );
            }
        },

        closeModal(target = null) {
            window.Modal.close(this.modals, target);
        },

        async generateAiSynopsis() {
            const title = String(this.modals.division.division_title || '').trim();
            if (!title) {
                if (window.Swal?.fire) {
                    const swalConfig = typeof window.Swal.themeConfig === 'function'
                        ? window.Swal.themeConfig()
                        : {};
                    window.Swal.fire({
                        icon: 'warning',
                        title: this.emptyNameMsg,
                        ...swalConfig,
                    });
                }
                return;
            }

            this.isGeneratingAi = true;

            try {
                const { ok, data } = await window.Fetch.post(
                    this.aiEndpoint,
                    { division_title: title },
                    {
                        loading: false,
                        showError: true,
                    }
                );

                const payload = data?.data ?? data;
                const generated = payload?.division_synopsis ?? payload?.synopsis ?? payload?.description;

                if (ok && generated) {
                    this.modals.division.division_synopsis = generated;
                    this.refreshAutosize();
                }
            } catch (error) {
                console.error('[DivisionManager] AI synopsis generation failed:', error);
            } finally {
                this.isGeneratingAi = false;
            }
        },

        async handleImportSuccess(response) {
            this.closeModal('import');
            window.Swal?.toast?.(
                'success',
                response?.message || 'Divisions and assignments imported successfully.'
            );
            await this.refreshDOM();
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    [
                        'divisionsContainer',
                        'cataloguesTableWrapper',
                        'divisionCatalogueSelectWrapper',
                        'assignCatalogueList',
                    ],
                    () => {
                        this.closeModal();
                        this.$nextTick(() => this.initSearch());
                    },
                    false
                );
            } else {
                this.closeModal();
            }
        },
    };
}