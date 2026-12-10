// resources/js/managers/chronologicalRegisterManager.js

/**
 * Canonical endpoint lookup for Chronological Register action tabs.
 *
 * @type {Record<string, string>}
 */
const TAB_ACTION_ENDPOINTS = {
    promotion: '/admin/chronological-registers/promotion',
    transfer: '/admin/chronological-registers/transfer',
    status_change: '/admin/chronological-registers/status-change',
    manual_entry: '/admin/chronological-registers/manual-entry',
    distinction: '/admin/chronological-registers/distinction',
    award: '/admin/chronological-registers/distinction',
};

/**
 * Create a fresh default state object for the Chronological Register modal.
 *
 * @param {string} [action='/admin/chronological-registers/distinction']
 * @returns {Object}
 */
function createDefaultRegisterState(action = TAB_ACTION_ENDPOINTS.distinction) {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        persona_id: '',
        user_id: '',
        distinction_id: '',
        scope_target: 'IC',
        register_event_mode: 'award',
        chronicle_text: '',
        action,
        method: 'POST',
    };
}

/**
 * Chronological Register Manager
 * Handles issuing distinctions, promotions, transfers, duty status changes,
 * and manual biographical entries with scoped distinction filtering.
 *
 * @param {Array<Object>} [distinctionsList=[]]
 */
export default function chronologicalRegisterManager(distinctionsList = []) {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            register: createDefaultRegisterState(),
        },
        actionTab: 'award',
        recipientType: 'character',
        awards: Array.isArray(distinctionsList) ? [...distinctionsList] : [],
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,
        isLoading: false,

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
            this.$watch('searchQuery', () => {
                this.performSearch();
            });
            this.$watch('actionTab', (tab) => {
                if (this.modals.register.mode === 'create') {
                    this.modals.register.action = this.resolveTabActionUrl(tab);
                }
            });
        },

        // 3. Search & Filtering (Fuse.js Integration)
        initSearch() {
            const selector = '[data-search-item], [data-service-record-item]';
            if (window.Search && this.$el?.querySelector(selector)) {
                try {
                    this.searchHelperInstance = window.Search.create(
                        selector,
                        ['recipient', 'register_event_mode', 'award_name', 'chronicle_text'],
                        { threshold: 0.35 }
                    );
                } catch (error) {
                    console.error('[ChronologicalRegisterManager] Search initialisation failed:', error);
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

        get filteredAwards() {
            const expectedScope = this.recipientType === 'user' ? 'OOC' : 'IC';

            return this.awards.filter((award) => {
                const scope = String(award.scope_target || 'BOTH').toUpperCase();
                return scope === expectedScope || scope === 'BOTH';
            });
        },

        resolveTabActionUrl(tab) {
            return TAB_ACTION_ENDPOINTS[tab] || TAB_ACTION_ENDPOINTS.distinction;
        },

        // 4. Modal & Action Handlers (Using window.Modal utility)
        openModal(tab = 'award', mode = 'create', data = {}) {
            this.actionTab = tab;
            const baseUrl = '/admin/chronological-registers';

            if (mode === 'edit') {
                window.Modal.edit(
                    this.modals.register,
                    {
                        ...createDefaultRegisterState(baseUrl),
                        id: data.id,
                        persona_id: data.persona_id ?? '',
                        user_id: data.user_id ?? '',
                        distinction_id: data.distinction_id ?? '',
                        scope_target: data.scope_target ?? 'IC',
                        register_event_mode: data.register_event_mode ?? tab,
                        chronicle_text: data.chronicle_text ?? '',
                    },
                    (id) => `${baseUrl}/${id}`
                );
                return;
            }

            const createUrl = this.resolveTabActionUrl(tab);
            window.Modal.create(
                this.modals.register,
                {
                    ...createDefaultRegisterState(createUrl),
                    scope_target: this.recipientType === 'user' ? 'OOC' : 'IC',
                    register_event_mode: tab,
                    ...data,
                },
                createUrl
            );
        },

        closeModal() {
            window.Modal.close(this.modals.register);
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['serviceRecordsSearchData', 'chronologicalRegistersWrapper'],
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