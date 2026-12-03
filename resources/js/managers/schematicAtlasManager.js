// resources/js/managers/schematicAtlasManager.js

export default function schematicAtlasManager(initialSchematics = {}, defaultKey = 'main') {
    const defaultNodeState = {
        isOpen: false,
        open: false,
        mode: 'create',
        schematic_key: defaultKey || 'main',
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

    return {
        // 1. State Properties Upfront (Unified Modals Contract)
        modals: {
            node: { ...defaultNodeState },
        },
        schematics: initialSchematics && typeof initialSchematics === 'object' ? initialSchematics : {},
        activeKey: defaultKey || Object.keys(initialSchematics || {})[0] || 'main',
        editMode: false,
        isAutoPlotting: false,

        // 2. Lifecycle Hook
        init() {
            // Ensure activeKey points to a valid schematic tab if available
            const keys = Object.keys(this.schematics);
            if (keys.length > 0 && !this.schematics[this.activeKey]) {
                this.activeKey = keys[0];
            }
        },

        // 3. Search & Filtering (Not applicable to pin canvas; kept for 5-section contract parity)
        performSearch() { },

        // 4. Modal & Action Handlers (Using window.Modal & window.Fetch)
        openNodeModal(xPercent = 50, yPercent = 50, schematicKey = null) {
            const targetKey = schematicKey || this.activeKey || 'main';
            const payload = {
                ...defaultNodeState,
                schematic_key: targetKey,
                x_percent: Number(xPercent),
                y_percent: Number(yPercent),
            };

            if (window.Modal && typeof window.Modal.create === 'function') {
                window.Modal.create(this.modals.node, payload, '/admin/modules/schematic-pin');
            } else {
                Object.assign(this.modals.node, payload, { isOpen: true, open: true });
            }
        },

        closeModal() {
            if (window.Modal && typeof window.Modal.close === 'function') {
                window.Modal.close(this.modals.node);
            } else {
                this.modals.node.isOpen = false;
                this.modals.node.open = false;
            }
        },

        async autoPlotNodes() {
            if (this.isAutoPlotting) return;
            this.isAutoPlotting = true;

            try {
                const response = window.Fetch
                    ? await window.Fetch.post('/admin/modules/schematic-auto-plot', {
                        schematic_key: this.activeKey,
                    })
                    : null;

                if (response && response.status === 'success') {
                    window.Swal?.toast?.('success', response.message || 'Compartment pins auto-plotted successfully.');
                    await this.refreshDOM();
                } else {
                    window.Swal?.error?.('Error', response?.message || 'Unable to auto-plot compartment pins.');
                }
            } catch (error) {
                window.Swal?.error?.('Error', error?.message || 'A network error occurred while auto-plotting pins.');
            } finally {
                this.isAutoPlotting = false;
            }
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            this.closeModal();
            if (typeof window.updateDOM === 'function' && this.$refs?.schematicAtlasWrapper) {
                await window.updateDOM(this.$refs, ['schematicAtlasWrapper'], null, false);
            } else {
                window.location.reload();
            }
        },
    };
}