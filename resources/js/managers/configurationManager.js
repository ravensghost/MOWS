// resources/js/managers/configurationManager.js

/**
 * Create a fresh default state object for the declarative Global Configuration modal.
 *
 * @returns {Object}
 */
function createDefaultConfigModalState() {
    return {
        isOpen: false,
        open: false,
        mode: 'edit',
        id: '',
        configuration_token: '',
        configuration_payload: '',
        label: '',
        hint: '',
        input_type: 'text',
        options: [],
        placeholder: '',
        has_stored_secret: false,
        clear_secret: false,
        notice: null,
        rsv_r: '0',
        rsv_s: '0',
        rsv_v: '0',
        action: '/admin/configurations/update',
        method: 'POST',
    };
}

/**
 * Create a fresh default state object for the Chronological Engine modal.
 *
 * @returns {Object}
 */
function createDefaultEngineModalState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        engine_title: '',
        calculation_algorithm: 'stardate',
        date_prefix: '',
        date_suffix: '',
        base_earth_year: 2026,
        base_earth_modifier: 0,
        base_system_value: 0,
        temporal_multiplier: 1,
        is_active: false,
        action: '/admin/chronological-engines',
        method: 'POST',
    };
}

/**
 * Global Configurations & Chronological Engines Manager
 * Drives declarative pack-ready configuration tables, 3-mode AI hosting,
 * 3-pillar R-S-V policy editing, and Chronological Engine CRUD.
 */
export default function configurationManager(
    initialAiMode = 'off',
    initialMailMailer = 'smtp',
    initialAiLocalDriver = 'lm_studio'
) {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            config: createDefaultConfigModalState(),
            engine: createDefaultEngineModalState(),
        },
        ai_mode: initialAiMode,
        mail_mailer: initialMailMailer,
        ai_local_driver: initialAiLocalDriver,
        fieldDefinitions: {},
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,
        isLoading: false,
        isTestingMediaStorage: false,

        // 2. Lifecycle Hook
        init() {
            this.loadFieldDefinitions();
            this.initSearch();
            this.$watch('searchQuery', (val) => {
                if (!val.trim() || !this.searchHelperInstance) {
                    this.filteredIds = null;
                    return;
                }
                const results = this.searchHelperInstance.search(val.trim());
                this.filteredIds = results ? results.map((res) => String(res.id ?? res)) : [];
            });
        },

        get composedRsvRating() {
            return `${Number(this.modals.config.rsv_r || 0)}-${Number(this.modals.config.rsv_s || 0)}-${Number(this.modals.config.rsv_v || 0)}`;
        },

        loadFieldDefinitions() {
            const el = this.$el?.querySelector('[data-config-definitions]');
            if (!el) {
                this.fieldDefinitions = {};
                return;
            }

            try {
                this.fieldDefinitions = JSON.parse(el.textContent || '{}') || {};
                if (this.fieldDefinitions.ai_mode?.value) {
                    this.ai_mode = String(this.fieldDefinitions.ai_mode.value);
                }
                if (this.fieldDefinitions.ai_local_driver?.value) {
                    this.ai_local_driver = String(this.fieldDefinitions.ai_local_driver.value);
                }
            } catch (error) {
                console.error('[ConfigurationManager] Failed to parse configFieldDefinitions:', error);
                this.fieldDefinitions = {};
            }
        },

        // 3. Search & Filtering (Fuse.js Integration)
        initSearch() {
            if (window.Search && this.$el && this.$el.querySelector('[data-search-item], [data-config-item]')) {
                try {
                    this.searchHelperInstance = window.Search.create(
                        '[data-search-item], [data-config-item]',
                        ['key', 'token', 'configuration_token', 'label'],
                        { threshold: 0.35 }
                    );
                } catch (error) {
                    this.searchHelperInstance = null;
                }
            }
        },

        isItemVisible(idOrToken) {
            const q = this.searchQuery.trim().toLowerCase();
            if (!q) return true;
            if (this.filteredIds !== null) {
                return this.filteredIds.includes(String(idOrToken));
            }
            return String(idOrToken || '').toLowerCase().includes(q);
        },

        hasVisibleItemsInSection(tokens = []) {
            if (!this.searchQuery.trim() || this.filteredIds === null) {
                return true;
            }
            return Array.isArray(tokens) && tokens.some((token) => this.isItemVisible(token));
        },

        // 4. Modal Handlers (Using window.Modal utility)
        openConfigModal(token) {
            const def = this.fieldDefinitions[token];
            if (!def || def.locked) {
                return;
            }

            const rawPayload = String(def.value ?? '');
            let rsvR = '0';
            let rsvS = '0';
            let rsvV = '0';

            if (def.input_type === 'rsv_select') {
                const match = rawPayload.trim().match(/^(\d+)-(\d+)-(\d+)$/);
                if (match) {
                    rsvR = String(Math.max(0, Math.min(3, Number(match[1]))));
                    rsvS = String(Math.max(0, Math.min(3, Number(match[2]))));
                    rsvV = String(Math.max(0, Math.min(3, Number(match[3]))));
                }
            }

            const defaultEndpointMap = {
                lm_studio: 'http://127.0.0.1:1234/v1',
                ollama: 'http://127.0.0.1:11434/v1',
                custom: 'https://your-local-endpoint/v1',
            };
            const placeholder = def.token === 'ai_local_endpoint' && !def.placeholder
                ? (defaultEndpointMap[this.ai_local_driver] || 'http://127.0.0.1:1234/v1')
                : String(def.placeholder ?? '');

            window.Modal.edit(
                this.modals.config,
                {
                    ...createDefaultConfigModalState(),
                    id: def.token,
                    configuration_token: def.token,
                    configuration_payload: rawPayload,
                    label: def.label || '',
                    hint: def.hint || '',
                    input_type: def.input_type || 'text',
                    options: Array.isArray(def.options) ? def.options : [],
                    placeholder,
                    has_stored_secret: Boolean(def.has_stored_secret),
                    clear_secret: false,
                    notice: def.notice || null,
                    rsv_r: rsvR,
                    rsv_s: rsvS,
                    rsv_v: rsvV,
                },
                () => '/admin/configurations/update'
            );
            this.modals.config.method = 'POST';

            // Re-sync select value on next tick after dynamic <template x-for> options render
            this.$nextTick(() => {
                this.modals.config.configuration_payload = rawPayload;
            });
        },

        openModal(mode = 'edit', data = {}, target = 'config') {
            if (target === 'engine') {
                const baseUrl = '/admin/chronological-engines';
                if (mode === 'edit') {
                    window.Modal.edit(
                        this.modals.engine,
                        {
                            ...createDefaultEngineModalState(),
                            ...data,
                            is_active: Boolean(data.is_active),
                        },
                        (id) => `${baseUrl}/${id}`
                    );
                } else {
                    window.Modal.create(
                        this.modals.engine,
                        createDefaultEngineModalState(),
                        baseUrl
                    );
                }
                return;
            }

            const token = data.configuration_token ?? data.token ?? data.id ?? '';
            if (token && this.fieldDefinitions[token]) {
                this.openConfigModal(token);
                return;
            }

            window.Modal.edit(
                this.modals.config,
                {
                    ...createDefaultConfigModalState(),
                    id: token,
                    configuration_token: token,
                    configuration_payload: data.configuration_payload ?? data.value ?? '',
                    label: data.label ?? '',
                    hint: data.hint ?? '',
                },
                () => '/admin/configurations/update'
            );
            this.modals.config.method = 'POST';
        },

        closeModal(target = null) {
            window.Modal.close(this.modals, target);
        },

        async testMediaStorage() {
            if (this.isTestingMediaStorage) {
                return;
            }

            this.isTestingMediaStorage = true;

            try {
                const { ok, data } = await window.Fetch.post(
                    '/admin/configurations/test-media-storage',
                    {},
                    { loading: false, showError: false }
                );

                if (ok) {
                    window.Swal?.toast?.('success', data?.message || 'Media storage connection succeeded.');
                } else {
                    window.Swal?.error?.('Media Storage Test Failed', data?.message || 'Unable to connect to the active media storage driver.');
                }
            } finally {
                this.isTestingMediaStorage = false;
            }
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (this.isLoading) {
                return;
            }

            this.isLoading = true;
            this.closeModal();

            try {
                if (typeof window.updateDOM === 'function') {
                    await window.updateDOM(this.$refs, ['configurationsWrapper', 'enginesTableContent'], () => {
                        this.$nextTick(() => {
                            this.loadFieldDefinitions();
                            this.initSearch();
                            if (this.searchQuery.trim() && this.searchHelperInstance) {
                                const results = this.searchHelperInstance.search(this.searchQuery.trim());
                                this.filteredIds = results ? results.map((res) => String(res.id ?? res)) : [];
                            }
                        });
                    }, false);
                }
            } finally {
                this.isLoading = false;
            }
        },
    };
}