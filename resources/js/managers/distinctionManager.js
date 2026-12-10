// resources/js/managers/distinctionManager.js
import {
    buildBadgeImageUrl,
    createBadgeLayerDefaults,
    fetchBadgeImages,
    normaliseLayerModifier,
} from '../utility/badgeLayerHelper';

/**
 * Create a fresh default state object for the Distinction create/edit modal.
 *
 * @param {Array<string>} [availableImages=[]]
 * @returns {Object}
 */
function createDefaultDistinctionState(availableImages = []) {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: null,
        distinction_title: '',
        distinction_synopsis: '',
        scope_target: 'BOTH',
        distinction_catalogue_id: '',
        distinction_base_colour: '#1a1a1aFF',
        ...createBadgeLayerDefaults({
            midMode: 'css',
            midHue: '#1a1a1aFF',
            topMode: 'image',
            topHue: '#ffffffFF',
        }),
        available_images: [...availableImages],
        action: '/admin/distinctions',
        method: 'POST',
    };
}

/**
 * Create a fresh default state object for the Distinction Catalogue modal.
 *
 * @returns {Object}
 */
function createDefaultCatalogueState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: null,
        catalogue_title: '',
        action: '/admin/distinctions/catalogues',
        method: 'POST',
    };
}

/**
 * Distinction & Catalogue Manager
 * Manages 3-layer IC/OOC distinction badges, live previews, and subgroup catalogues.
 */
export default function distinctionManager() {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            distinction: createDefaultDistinctionState(),
            catalogue: createDefaultCatalogueState(),
        },
        available_images: [],
        active_skin: 'default',
        loading_images: false,
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,

        // 2. Lifecycle Hook
        init() {
            this.loadImages();
            this.initSearch();
            this.$watch('searchQuery', () => {
                this.performSearch();
            });
        },

        // 3. Search, Filtering & Reactive Preview Getters
        initSearch() {
            const selector = '[data-search-item], [data-distinction-item]';
            if (window.Search && this.$el?.querySelector(selector)) {
                try {
                    this.searchHelperInstance = window.Search.create(
                        selector,
                        ['distinction_title', 'distinction_synopsis'],
                        { threshold: 0.35 }
                    );
                } catch (error) {
                    console.error('[DistinctionManager] Search initialisation failed:', error);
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
                this.modals.distinction.mid_layer_mode,
                ['skins', this.active_skin || 'default', 'images', 'distinctions'],
                this.modals.distinction.mid_layer_asset
            );
        },

        get topImageUrl() {
            return buildBadgeImageUrl(
                this.modals.distinction.top_layer_mode,
                ['skins', this.active_skin || 'default', 'images', 'distinctions'],
                this.modals.distinction.top_layer_asset
            );
        },

        updateColourFromPicker(field, value) {
            if (this.modals.distinction && field in this.modals.distinction) {
                this.modals.distinction[field] = value;
            }
        },

        async loadImages() {
            this.loading_images = true;
            this.modals.distinction.loading_images = true;

            const result = await fetchBadgeImages('/admin/distinctions/images');

            this.available_images = result.images;
            this.active_skin = result.activeSkin;
            this.modals.distinction.available_images = [...result.images];
            this.modals.distinction.loading_images = false;
            this.loading_images = false;
        },

        // 4. Modal Handlers (Using window.Modal utility)
        openModal(mode = 'create', data = {}, target = 'distinction') {
            if (target === 'catalogue') {
                const catalogueBaseUrl = '/admin/distinctions/catalogues';
                if (mode === 'edit') {
                    window.Modal.edit(
                        this.modals.catalogue,
                        { ...createDefaultCatalogueState(), ...data },
                        (id) => `${catalogueBaseUrl}/${id}`
                    );
                } else {
                    window.Modal.create(
                        this.modals.catalogue,
                        createDefaultCatalogueState(),
                        catalogueBaseUrl
                    );
                }
                return;
            }

            const baseUrl = '/admin/distinctions';

            if (mode === 'create') {
                window.Modal.create(
                    this.modals.distinction,
                    {
                        ...createDefaultDistinctionState(this.available_images),
                        ...data,
                    },
                    baseUrl
                );
                return;
            }

            const normMidMod = normaliseLayerModifier(data.mid_layer_modifier, 'distinction-ml-');
            const normTopMod = normaliseLayerModifier(data.top_layer_modifier, 'distinction-tl-');
            const savedMidAsset = data.mid_layer_asset || '';
            const savedTopAsset = data.top_layer_asset || '';

            window.Modal.edit(
                this.modals.distinction,
                {
                    ...createDefaultDistinctionState(this.available_images),
                    ...data,
                    distinction_synopsis: data.distinction_synopsis ?? '',
                    distinction_catalogue_id: data.distinction_catalogue_id
                        ? String(data.distinction_catalogue_id)
                        : '',
                    distinction_base_colour: data.distinction_base_colour || '#1a1a1aFF',
                    mid_layer_mode: (data.mid_layer_mode || 'none').toLowerCase(),
                    mid_layer_asset: savedMidAsset,
                    mid_layer_modifier: normMidMod,
                    mid_layer_hue: data.mid_layer_hue || '#1a1a1aFF',
                    top_layer_mode: (data.top_layer_mode || 'none').toLowerCase(),
                    top_layer_asset: savedTopAsset,
                    top_layer_modifier: normTopMod,
                    top_layer_hue: data.top_layer_hue || '#ffffffFF',
                    available_images: [...this.available_images],
                    loading_images: false,
                },
                (id) => `${baseUrl}/${id}`
            );

            // Re-sync selects after Alpine finishes rendering x-for image options
            this.$nextTick(() => {
                this.modals.distinction.mid_layer_asset = savedMidAsset;
                this.modals.distinction.top_layer_asset = savedTopAsset;
                this.modals.distinction.mid_layer_modifier = normMidMod;
                this.modals.distinction.top_layer_modifier = normTopMod;
            });
        },

        closeModal(target = null) {
            window.Modal.close(this.modals, target);
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['distinctionsTableWrapper', 'cataloguesTableWrapper', 'catalogueSelectWrapper'],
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