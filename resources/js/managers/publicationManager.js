// resources/js/managers/publicationManager.js

/**
 * Create a fresh default state object for the Shelf modal.
 *
 * @returns {Object}
 */
function createDefaultShelfState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        shelf_title: '',
        action: '/admin/shelves',
        method: 'POST',
    };
}

/**
 * Create a fresh default state object for the Volume modal.
 *
 * @returns {Object}
 */
function createDefaultVolumeState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        volume_title: '',
        volume_synopsis: '',
        publication_state_id: '',
        ic_day: '',
        ic_time: '',
        shelf_id: '',
        action: '/admin/volumes',
        method: 'POST',
    };
}

/**
 * Create a fresh default state object for the Move Folio modal.
 *
 * @returns {Object}
 */
function createDefaultMoveFolioState() {
    return {
        isOpen: false,
        open: false,
        mode: 'edit',
        id: '',
        folio_id: '',
        volume_id: '',
        action: '',
        method: 'PUT',
    };
}

/**
 * Create a fresh default state object for the Publication State modal.
 *
 * @returns {Object}
 */
function createDefaultPublicationState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        state_title: '',
        state_token: 'primary',
        state_sort_order: 0,
        action: '/admin/publication-states',
        method: 'POST',
    };
}

/**
 * Publication Library Manager
 * Manages narrative Shelves, story Volumes, Folio relocation, and Publication States.
 */
export default function publicationManager() {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            shelf: createDefaultShelfState(),
            volume: createDefaultVolumeState(),
            move: createDefaultMoveFolioState(),
            status: createDefaultPublicationState(),
        },
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,
        matchedShelfIds: null,
        isLoading: false,

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
            this.$watch('searchQuery', () => this.filterLibrary());

            window.addEventListener('open-volume-modal', (event) => {
                if (event.detail) {
                    this.openModal(event.detail.mode || 'edit', event.detail, 'volume');
                }
            });

            window.addEventListener('open-move-folio-modal', (event) => {
                if (event.detail) {
                    this.openModal('edit', event.detail, 'move');
                }
            });
        },

        // 3. Search & Filtering (Fuse.js Integration)
        initSearch() {
            if (this.$refs?.publicationSearchData && window.Search) {
                try {
                    const items = JSON.parse(this.$refs.publicationSearchData.textContent || '[]');
                    this.searchHelperInstance = window.Search.create(
                        items,
                        ['shelf_title', 'volumes.volume_title', 'volumes.volume_synopsis'],
                        { threshold: 0.35 }
                    );
                } catch (error) {
                    console.error('[PublicationManager] Search initialisation failed:', error);
                    this.searchHelperInstance = null;
                }
            }

            this.filterLibrary();
        },

        filterLibrary() {
            const query = this.searchQuery.trim();
            if (!query || !this.searchHelperInstance) {
                this.matchedShelfIds = null;
                this.filteredIds = null;
                return;
            }

            const results = this.searchHelperInstance.search(query);
            const ids = Array.isArray(results) ? results.map(Number) : [];
            this.matchedShelfIds = ids;
            this.filteredIds = ids;
        },

        isItemVisible(id) {
            return this.matchesShelf(id);
        },

        matchesShelf(id, title = '') {
            const query = this.searchQuery.trim().toLowerCase();
            if (!query) {
                return true;
            }

            return this.matchedShelfIds !== null
                ? this.matchedShelfIds.includes(Number(id))
                : String(title || '').toLowerCase().includes(query);
        },

        matchesVolume(title = '', synopsis = '') {
            const query = this.searchQuery.trim().toLowerCase();
            if (!query) {
                return true;
            }

            return String(title || '').toLowerCase().includes(query)
                || String(synopsis || '').toLowerCase().includes(query);
        },

        // 4. Modal Handlers (Using window.Modal utility)
        openModal(mode = 'create', data = {}, target = 'shelf') {
            if (target === 'shelf') {
                const baseUrl = '/admin/shelves';
                if (mode === 'edit') {
                    window.Modal.edit(
                        this.modals.shelf,
                        { ...createDefaultShelfState(), ...data },
                        (id) => `${baseUrl}/${id}`
                    );
                } else {
                    window.Modal.create(this.modals.shelf, createDefaultShelfState(), baseUrl);
                }
                return;
            }

            if (target === 'status' || target === 'publication-state') {
                const baseUrl = '/admin/publication-states';
                if (mode === 'edit') {
                    window.Modal.edit(
                        this.modals.status,
                        { ...createDefaultPublicationState(), ...data },
                        (id) => `${baseUrl}/${id}`
                    );
                } else {
                    window.Modal.create(this.modals.status, createDefaultPublicationState(), baseUrl);
                }
                return;
            }

            if (target === 'volume') {
                const baseUrl = '/admin/volumes';
                if (mode === 'edit') {
                    window.Modal.edit(
                        this.modals.volume,
                        {
                            ...createDefaultVolumeState(),
                            ...data,
                            publication_state_id: String(data.publication_state_id ?? ''),
                            shelf_id: String(data.shelf_id ?? ''),
                        },
                        (id) => `${baseUrl}/${id}`
                    );
                } else {
                    window.Modal.create(
                        this.modals.volume,
                        {
                            ...createDefaultVolumeState(),
                            shelf_id: String(data.shelf_id ?? ''),
                        },
                        baseUrl
                    );
                }

                this.$nextTick(() => {
                    if (this.$refs?.volumeSynopsisTextarea && window.Autosize) {
                        window.Autosize.update(this.$refs.volumeSynopsisTextarea);
                    }
                });
                return;
            }

            if (target === 'move') {
                const folioId = data.id ?? data.folio_id ?? '';
                window.Modal.edit(
                    this.modals.move,
                    {
                        ...createDefaultMoveFolioState(),
                        id: folioId,
                        folio_id: folioId,
                        volume_id: String(data.volume_id ?? ''),
                    },
                    (id) => `/admin/folios/${id}/move`
                );
            }
        },

        closeModal(target = null) {
            window.Modal.close(this.modals, target);
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM(responseData = {}) {
            const refs = [
                'publicationSearchData',
                'shelvesWrapper',
                'looseVolumesWrapper',
                'statusesWrapper',
            ];

            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    refs,
                    () => {
                        this.closeModal();
                        this.initSearch();

                        if (responseData?.trigger_review && responseData?.data) {
                            window.dispatchEvent(new CustomEvent('open-volume-review', {
                                detail: {
                                    volumeId: responseData.data.id,
                                    volumeTitle: responseData.data.volume_title,
                                },
                            }));
                        }
                    },
                    false
                );
            } else {
                this.closeModal();
                this.initSearch();
            }
        },
    };
}