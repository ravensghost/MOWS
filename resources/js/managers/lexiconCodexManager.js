// resources/js/managers/lexiconCodexManager.js

/**
 * Create fresh default modal state objects for individual modal resets.
 */
function createDefaultTermState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        semantic_token: '',
        prefix_group_title: '',
        group_title: '',
        default_lexicon_string: '',
        translation_payloads: {},
        action: '/admin/lexicon-codex',
        method: 'POST',
    };
}

function createDefaultAddLangState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        langType: 'common',
        action: '/admin/lexicon-codex/language',
        method: 'POST',
    };
}

function createDefaultImportLangState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        langCode: '',
        action: '/admin/lexicon-codex/import',
        method: 'POST',
    };
}

function createDefaultEditLangState() {
    return {
        isOpen: false,
        open: false,
        mode: 'edit',
        id: '',
        code: '',
        label: '',
        action: '/admin/lexicon-codex/language',
        method: 'PUT',
    };
}

/**
 * Lexicon Codex Manager
 * Manages semantic translation tokens, locale packs, TomSelect dropdowns,
 * Dropzone JSON imports, and grouped prefix/subgroup filtering.
 */
export default function lexiconCodexManager() {
    return {
        // 1. State Properties Upfront (Unified this.modals.<key> Contract)
        modals: {
            term: createDefaultTermState(),
            addLang: createDefaultAddLangState(),
            importLang: createDefaultImportLangState(),
            editLang: createDefaultEditLangState(),
        },
        activeTab: 'gb',
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,
        termsList: [],
        matchedIds: new Set(),
        matchedMasters: new Set(),
        matchedSubgroups: new Set(),
        tomSelectInstance: null,
        isLoading: false,

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
            this.initTomSelect();

            this.$watch('searchQuery', () => {
                this.performSearch();
            });
        },

        // 3. Search & Filtering (Fuse.js Integration)
        initSearch() {
            const rows = this.$el
                ? Array.from(this.$el.querySelectorAll('[data-search-item], [data-term-row]'))
                : [];

            this.termsList = rows.map((row) => {
                let translationsObj = {};
                try {
                    translationsObj = JSON.parse(row.dataset.translationPayloads || '{}');
                } catch (error) {
                    console.error('[LexiconCodexManager] Failed to parse translation payloads:', error);
                    translationsObj = {};
                }

                return {
                    id: Number(row.dataset.id),
                    master: row.dataset.prefixGroupTitle || '',
                    sub: row.dataset.groupTitle || '',
                    key: row.dataset.semanticToken || '',
                    translations: Object.values(translationsObj).join(' '),
                };
            });

            if (window.Search && rows.length > 0) {
                try {
                    this.searchHelperInstance = window.Search.create(
                        '[data-search-item], [data-term-row]',
                        ['semantic_token', 'prefix_group_title', 'group_title', 'translations'],
                        { threshold: 0.3 }
                    );
                } catch (error) {
                    console.error('[LexiconCodexManager] Search initialisation failed:', error);
                    this.searchHelperInstance = null;
                }
            }

            this.performSearch();
        },

        performSearch() {
            const query = this.searchQuery.trim();
            if (!query || !this.searchHelperInstance) {
                this.matchedIds = new Set(this.termsList.map((t) => t.id));
                this.matchedMasters = new Set(this.termsList.map((t) => t.master));
                this.matchedSubgroups = new Set(this.termsList.map((t) => `${t.master}::${t.sub}`));
                return;
            }

            const matchedIdsArray = (this.searchHelperInstance.search(query) || []).map(Number);
            this.matchedIds = new Set(matchedIdsArray);

            const matchedItems = this.termsList.filter((t) => this.matchedIds.has(t.id));
            this.matchedMasters = new Set(matchedItems.map((t) => t.master));
            this.matchedSubgroups = new Set(matchedItems.map((t) => `${t.master}::${t.sub}`));
        },

        isItemVisible(id) {
            if (!this.searchQuery.trim()) {
                return true;
            }

            return this.matchedIds.has(Number(id));
        },

        masterVisible(master) {
            if (!this.searchQuery.trim()) {
                return true;
            }

            return this.matchedMasters.has(master);
        },

        subgroupVisible(master, sub) {
            if (!this.searchQuery.trim()) {
                return true;
            }

            return this.matchedSubgroups.has(`${master}::${sub}`);
        },

        initTomSelect() {
            if (this.$refs?.commonLangSelect && window.Select) {
                this.tomSelectInstance = window.Select.init(this.$refs.commonLangSelect, {
                    create: false,
                    sortField: { field: 'text', direction: 'asc' },
                });
            }
        },

        handleImportSuccess(detail) {
            this.closeModals();
            window.Swal?.toast?.('success', detail?.message || 'Lexicon imported successfully.');
            this.refreshDOM();
        },

        // 4. Modal Handlers (Using window.Modal utility)
        openTermModal(mode = 'create', id = '', semanticToken = '', prefixGroup = '', groupTitle = '', translations = {}) {
            const baseUrl = '/admin/lexicon-codex';
            const resolvedTranslations = translations && typeof translations === 'object'
                ? { ...translations }
                : { gb: '' };

            if (mode === 'edit') {
                window.Modal.edit(
                    this.modals.term,
                    {
                        ...createDefaultTermState(),
                        id,
                        semantic_token: semanticToken,
                        prefix_group_title: prefixGroup,
                        group_title: groupTitle,
                        translation_payloads: resolvedTranslations,
                    },
                    () => baseUrl
                );
                this.modals.term.method = 'POST';
            } else {
                window.Modal.create(
                    this.modals.term,
                    createDefaultTermState(),
                    baseUrl
                );
            }
        },

        openAddLangModal(langType = 'common') {
            window.Modal.create(
                this.modals.addLang,
                { ...createDefaultAddLangState(), langType },
                '/admin/lexicon-codex/language'
            );
        },

        openImportLangModal(langCode = '') {
            window.Modal.create(
                this.modals.importLang,
                { ...createDefaultImportLangState(), langCode },
                '/admin/lexicon-codex/import'
            );
        },

        openEditLangModal(code = '', label = '') {
            window.Modal.edit(
                this.modals.editLang,
                { ...createDefaultEditLangState(), code, label },
                () => '/admin/lexicon-codex/language'
            );
        },

        closeModals() {
            window.Modal.close(this.modals);
            this.modals.importLang.langCode = '';
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM(isClearAction = false) {
            const setProgress = (percent, statusText) => {
                if (!isClearAction || !window.Swal) {
                    return;
                }
                const html = `${statusText} <strong>(${percent}%)</strong>`;
                if (typeof window.Swal.isVisible === 'function' && window.Swal.isVisible()) {
                    window.Swal.update({ html });
                } else {
                    window.Swal.loading?.('Rebuilding UI...', html);
                }
            };

            try {
                if (isClearAction) {
                    setProgress(10, 'Auto-discovering fresh terms...');
                    await window.Fetch.get(window.location.href);
                    setProgress(55, 'Refreshing lexicon table...');
                }

                if (typeof window.updateDOM === 'function') {
                    await window.updateDOM(
                        this.$refs,
                        ['lexiconTabsHeader', 'lexiconActiveToolbar', 'lexiconTableContent'],
                        () => {
                            setProgress(90, 'Re-initialising search index...');
                            this.closeModals();
                            this.$nextTick(() => this.initSearch());
                        },
                        false
                    );
                } else {
                    this.closeModals();
                    this.$nextTick(() => this.initSearch());
                }

                if (isClearAction) {
                    setProgress(100, 'Complete!');
                    await new Promise((resolve) => setTimeout(resolve, 250));
                }
            } finally {
                if (isClearAction) {
                    window.Swal?.close?.();
                }
            }
        },
    };
}