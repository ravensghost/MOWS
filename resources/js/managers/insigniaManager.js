// resources/js/managers/insigniaManager.js
import {
    buildBadgeImageUrl,
    createBadgeLayerDefaults,
    fetchBadgeImages,
} from '../utility/badgeLayerHelper';

/**
 * Create a fresh default state object for the Insignia create/edit modal.
 *
 * @param {string} defaultDivisionColour
 * @param {string} baseLayer
 * @returns {Object}
 */
function createDefaultInsigniaState(defaultDivisionColour = '#991b1bFF', baseLayer = '#1a1a1aFF') {
    const resolvedBase = baseLayer || '#1a1a1aFF';

    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        insignia_catalogue_id: '',
        insignia_title: '',
        abbreviated_title: '',
        insignia_sort_order: 0,
        insignia_synopsis: '',
        ...createBadgeLayerDefaults({
            midMode: 'css',
            midHue: resolvedBase,
            topMode: 'image',
            topHue: '#ffffffFF',
        }),
        catalogue_title: '',
        division_colour: defaultDivisionColour,
        is_visible: true,
        action: '/admin/insignia',
        method: 'POST',
    };
}

/**
 * Create a fresh default state object for the Insignia Catalogue / Division Assignment modal.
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
        assignedIds: [],
        is_visible: true,
        action: '/admin/insignia/catalogues',
        method: 'POST',
    };
}

/**
 * Create a fresh default state object for the Insignia JSON Import modal.
 *
 * @returns {Object}
 */
function createDefaultImportState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        importMode: 'merge',
        action: '/admin/insignia/import',
        method: 'POST',
    };
}

/**
 * Insignia & Catalogue Manager
 * Manages 3-layer insignia badges, catalogues, division assignments, and JSON imports.
 *
 * @param {string} [defaultDivisionColour='#991b1bFF']
 * @param {string} [baseLayer='#1a1a1aFF']
 */
export default function insigniaManager(defaultDivisionColour = '#991b1bFF', baseLayer = '#1a1a1aFF') {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            insignia: createDefaultInsigniaState(defaultDivisionColour, baseLayer),
            catalogue: createDefaultCatalogueState(),
            import: createDefaultImportState(),
        },
        defaultDivisionColour,
        baseLayer,
        imageError: { mid: false, top: false },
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

        // 3. Search, Filtering & Reactive Preview Getters
        initSearch() {
            const selector = '[data-search-item], [data-insignia-item]';
            if (window.Search && this.$el?.querySelector(selector)) {
                try {
                    this.searchHelperInstance = window.Search.create(
                        selector,
                        ['insignia_title', 'abbreviated_title', 'catalogue_title', 'insignia_synopsis'],
                        { threshold: 0.35 }
                    );
                } catch (error) {
                    console.error('[InsigniaManager] Search initialisation failed:', error);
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

        get midImageUrl() {
            return buildBadgeImageUrl(
                this.modals.insignia.mid_layer_mode,
                ['images', 'insignia', this.modals.insignia.catalogue_title],
                this.modals.insignia.mid_layer_asset
            );
        },

        get topImageUrl() {
            return buildBadgeImageUrl(
                this.modals.insignia.top_layer_mode,
                ['images', 'insignia', this.modals.insignia.catalogue_title],
                this.modals.insignia.top_layer_asset
            );
        },

        async loadImages(preserveMid = '', preserveTop = '') {
            const catalogueTitle = String(this.modals.insignia.catalogue_title || '').trim();
            if (!catalogueTitle) {
                this.modals.insignia.available_images = [];
                return;
            }

            this.modals.insignia.loading_images = true;

            const endpoint = `/admin/insignia/images?catalogue_title=${encodeURIComponent(catalogueTitle)}`;
            const result = await fetchBadgeImages(endpoint);

            this.modals.insignia.available_images = result.images;
            this.modals.insignia.loading_images = false;

            if (result.ok) {
                this.$nextTick(() => {
                    if (preserveMid) {
                        this.modals.insignia.mid_layer_asset = preserveMid;
                        this.imageError.mid = false;
                    }
                    if (preserveTop) {
                        this.modals.insignia.top_layer_asset = preserveTop;
                        this.imageError.top = false;
                    }
                });
            }
        },

        // 4. Modal & Action Handlers (Using window.Modal utility)
        openModal(mode = 'create', data = {}, target = 'insignia') {
            if (target === 'catalogue') {
                const catalogueBaseUrl = '/admin/insignia/catalogues';
                if (mode === 'edit' || mode === 'assign') {
                    window.Modal.edit(
                        this.modals.catalogue,
                        {
                            ...createDefaultCatalogueState(),
                            ...data,
                            assignedIds: Array.isArray(data.assignedIds)
                                ? data.assignedIds.map(String)
                                : [],
                            is_visible: data.is_visible !== undefined ? Boolean(data.is_visible) : true,
                        },
                        (id) => (mode === 'assign'
                            ? `${catalogueBaseUrl}/${id}/assign`
                            : `${catalogueBaseUrl}/${id}`)
                    );
                    if (mode === 'assign') {
                        this.modals.catalogue.method = 'POST';
                    }
                } else {
                    window.Modal.create(
                        this.modals.catalogue,
                        createDefaultCatalogueState(),
                        catalogueBaseUrl
                    );
                }
                return;
            }

            if (target === 'import') {
                window.Modal.create(
                    this.modals.import,
                    createDefaultImportState(),
                    '/admin/insignia/import'
                );
                return;
            }

            this.imageError = { mid: false, top: false };
            const baseUrl = '/admin/insignia';

            if (mode === 'create') {
                window.Modal.create(
                    this.modals.insignia,
                    {
                        ...createDefaultInsigniaState(this.defaultDivisionColour, this.baseLayer),
                        ...data,
                    },
                    baseUrl
                );
                return;
            }

            const savedMidImage = data.mid_layer_asset || '';
            const savedTopImage = data.top_layer_asset || '';

            window.Modal.edit(
                this.modals.insignia,
                {
                    ...createDefaultInsigniaState(this.defaultDivisionColour, this.baseLayer),
                    ...data,
                    insignia_synopsis: data.insignia_synopsis ?? '',
                    division_colour: data.division_colour || this.defaultDivisionColour,
                    mid_layer_asset: savedMidImage,
                    top_layer_asset: savedTopImage,
                    mid_layer_hue: data.mid_layer_hue || this.baseLayer || '#1a1a1aFF',
                    top_layer_hue: data.top_layer_hue || '#ffffffFF',
                    is_visible: data.is_visible !== undefined ? Boolean(data.is_visible) : true,
                    available_images: [],
                    loading_images: false,
                },
                (id) => `${baseUrl}/${id}`
            );

            this.loadImages(savedMidImage, savedTopImage);
        },

        closeModal(target = null) {
            window.Modal.close(this.modals, target);
        },

        onCatalogueChange(event) {
            const option = event.target?.options?.[event.target.selectedIndex];
            if (!option) {
                return;
            }

            this.modals.insignia.catalogue_title = option.dataset.catalogueTitle || '';
            this.modals.insignia.division_colour = option.dataset.colour || this.defaultDivisionColour;
            this.modals.insignia.mid_layer_asset = '';
            this.modals.insignia.top_layer_asset = '';
            this.imageError = { mid: false, top: false };
            this.loadImages();
        },

        async handleImportSuccess(response) {
            this.closeModal('import');
            window.Swal?.toast?.('success', response?.message || 'Insignia have been imported successfully.');
            await this.refreshDOM();
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['insigniaList', 'insigniaCatalogueSelect', 'assignDivisionsList', 'insigniaTableWrapper'],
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