// resources/js/managers/schematicAtlasManager.js

/**
 * Create a fresh default state object for the Schematic Atlas compartment pin modal.
 *
 * @param {string} [schematicKey='main']
 * @returns {Object}
 */
function createDefaultNodeState(schematicKey = 'main') {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        schematic_key: schematicKey || 'main',
        x_percent: 50,
        y_percent: 50,
        codex_id: '',
        node_state: 'nominal',
        status_note: '',
        ambient_lighting_hex: '#0ea5e9FF',
        target_schematic_key: '',
        action: '/admin/modules/schematic-pin',
        method: 'POST',
    };
}

/**
 * Interactive Spatial Atlas & Cutaway Schematic Manager
 * Manages multi-layer schematic tabs, click-to-pin compartment editing, and AI auto-plotting.
 *
 * @param {Object} [initialSchematics={}]
 * @param {string} [defaultKey='main']
 */
export default function schematicAtlasManager(initialSchematics = {}, defaultKey = 'main') {
    const safeSchematics = initialSchematics && typeof initialSchematics === 'object'
        ? initialSchematics
        : {};
    const initialActiveKey = defaultKey || Object.keys(safeSchematics)[0] || 'main';

    return {
        // 1. State Properties Upfront (Unified Modals Contract)
        modals: {
            node: createDefaultNodeState(initialActiveKey),
        },
        schematics: safeSchematics,
        activeKey: initialActiveKey,
        editMode: false,
        isAutoPlotting: false,
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,

        // 2. Lifecycle Hook
        init() {
            const keys = Object.keys(this.schematics);
            if (keys.length > 0 && !this.schematics[this.activeKey]) {
                this.activeKey = keys[0];
            }
        },

        // 3. Search & Filtering (Canvas pin view — kept for 5-section contract parity)
        initSearch() {
            // Reserved for future compartment pin filtering
        },

        isItemVisible() {
            return true;
        },

        // 4. Modal & Action Handlers (Using window.Modal & window.Fetch)
        openNodeModal(xPercent = 50, yPercent = 50, schematicKey = null) {
            const targetKey = schematicKey || this.activeKey || 'main';
            const payload = {
                ...createDefaultNodeState(targetKey),
                x_percent: Number(xPercent),
                y_percent: Number(yPercent),
            };

            window.Modal.create(this.modals.node, payload, '/admin/modules/schematic-pin');
        },

        closeModal() {
            window.Modal.close(this.modals.node);
        },

        async autoPlotNodes() {
            if (this.isAutoPlotting || !window.Fetch) {
                return;
            }

            this.isAutoPlotting = true;

            try {
                const { ok, data } = await window.Fetch.post(
                    '/admin/modules/schematic-auto-plot',
                    { schematic_key: this.activeKey },
                    {
                        loading: true,
                        loadingTitle: 'Auto-Plotting Compartments...',
                        loadingHtml: 'Mapping Encyclopedia Codex Atlas entries onto schematic...',
                        showError: true,
                    }
                );

                if (ok) {
                    window.Swal?.toast?.(
                        'success',
                        data?.message || 'Compartment pins auto-plotted successfully.'
                    );
                    await this.refreshDOM();
                } else {
                    window.Swal?.error?.(
                        'Error',
                        data?.message || 'Unable to auto-plot compartment pins.'
                    );
                }
            } catch (error) {
                console.error('[SchematicAtlasManager] Auto-plot failed:', error);
            } finally {
                this.isAutoPlotting = false;
            }
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            this.closeModal();
            if (typeof window.updateDOM === 'function' && this.$refs?.schematicAtlasWrapper) {
                await window.updateDOM(this.$refs, ['schematicAtlasWrapper'], null, false);
            }
        },
    };
}