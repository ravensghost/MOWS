// resources/js/managers/lineageCatalogueManager.js

export default function lineageCatalogueManager() {
    const defaultLineageState = {
        isOpen: false,
        open: false,
        mode: 'create',
        id: null,
        lineage_title: '',
        lineage_synopsis: '',
        visual_trait_prompt: '',
        negative_visual_trait_prompt: '',
        default_skin_tint_hex: '#FFFFFF00',
        overlay_assets_json: '',
        is_playable: true,
        is_visible: true,
        action: '/admin/lineage-catalogues',
        method: 'POST',
    };

    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            lineage: { ...defaultLineageState },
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

        // 3. Search & Filtering
        initSearch() {
            if (!window.Search || typeof window.Search.create !== 'function') return;

            const container = this.$refs?.lineageTableWrapper || this.$el;
            const rows = Array.from(container.querySelectorAll('[data-search-item]'));
            const items = rows.map(el => ({
                id: String(el.dataset.id || ''),
                title: el.dataset.title || '',
                synopsis: el.dataset.synopsis || '',
            }));

            this.searchHelperInstance = window.Search.create(items, {
                keys: ['title', 'synopsis'],
                threshold: 0.35,
            });
            this.performSearch();
        },

        performSearch() {
            const q = String(this.searchQuery || '').trim();
            if (!q || !this.searchHelperInstance) {
                this.filteredIds = null;
                return;
            }
            const results = this.searchHelperInstance.search(q);
            this.filteredIds = new Set(results.map(r => String(r.item.id)));
        },

        isVisibleItem(id) {
            if (this.filteredIds === null) return true;
            return this.filteredIds.has(String(id));
        },

        // 4. Modal & Action Handlers (Using window.Modal utility)
        openModal(mode = 'create', data = {}) {
            const baseUrl = '/admin/lineage-catalogues';

            if (mode === 'edit') {
                let overlayStr = '';
                if (data.overlay_assets_json) {
                    overlayStr = typeof data.overlay_assets_json === 'string'
                        ? data.overlay_assets_json
                        : JSON.stringify(data.overlay_assets_json, null, 2);
                }

                window.Modal.edit(
                    this.modals.lineage,
                    {
                        ...defaultLineageState,
                        id: data.id,
                        lineage_title: data.lineage_title ?? '',
                        lineage_synopsis: data.lineage_synopsis ?? '',
                        visual_trait_prompt: data.visual_trait_prompt ?? '',
                        negative_visual_trait_prompt: data.negative_visual_trait_prompt ?? '',
                        default_skin_tint_hex: data.default_skin_tint_hex || '#FFFFFF00',
                        overlay_assets_json: overlayStr,
                        is_playable: data.is_playable !== undefined ? Boolean(data.is_playable) : true,
                        is_visible: data.is_visible !== undefined ? Boolean(data.is_visible) : true,
                    },
                    (id) => `${baseUrl}/${id}`
                );
            } else {
                window.Modal.create(this.modals.lineage, { ...defaultLineageState }, baseUrl);
            }

            this.$nextTick(() => {
                if (window.Autosize) {
                    this.$el.querySelectorAll('textarea').forEach(el => window.Autosize.update(el));
                }
            });
        },

        closeModal() {
            window.Modal.close(this.modals.lineage);
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(this.$refs, ['lineageTableWrapper'], () => {
                    this.closeModal();
                    this.$nextTick(() => {
                        this.initSearch();
                    });
                }, false);
            } else {
                this.closeModal();
            }
        },
    };
}