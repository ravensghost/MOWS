// resources/js/managers/lexiconCodexManager.js

/**
 * Create fresh default modal states for the Lexicon Codex Manager.
 *
 * @returns {Object}
 */
function createDefaultModalsState() {
    return {
        term: {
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
        },
        addLang: {
            isOpen: false,
            open: false,
            mode: 'create',
            langType: 'common',
            action: '/admin/lexicon-codex/language',
            method: 'POST',
        },
        importLang: {
            isOpen: false,
            open: false,
            mode: 'create',
            langCode: '',
            action: '/admin/lexicon-codex/import',
            method: 'POST',
        },
        editLang: {
            isOpen: false,
            open: false,
            mode: 'edit',
            code: '',
            label: '',
            action: '/admin/lexicon-codex/language',
            method: 'PUT',
        },
    };
}

/**
 * Lexicon Codex Manager
 * Manages semantic translation tokens, locale packs, TomSelect dropdowns,
 * Dropzone JSON imports, and grouped prefix/subgroup filtering.
 */
export default function lexiconCodexManager() {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: createDefaultModalsState(),
        activeTab: 'gb',
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,
        termsList: [],
        matchedIds: new Set(),
        matchedMasters: new Set(),
        matchedSubgroups: new Set(),
        tomSelectInstance: null,
        dropzoneInstance: null,
        isLoading: false,

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
            this.initTomSelect();
            this.initDropzone();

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

        initDropzone() {
            if (!this.$refs?.lexiconDropzone || !window.DropzoneHelper) {
                return;
            }

            this.dropzoneInstance = window.DropzoneHelper.create(this.$refs.lexiconDropzone, {
                url: '/admin/lexicon-codex/import',
                paramName: 'import_file',
                maxFiles: 1,
                maxFilesize: 10,
                acceptedFiles: '.json,application/json,text/plain',
                autoProcessQueue: false,
                addRemoveLinks: true,
                init() {
                    this.on('maxfilesexceeded', function (file) {
                        this.removeAllFiles();
                        this.addFile(file);
                    });
                },
            });

            if (!this.dropzoneInstance) {
                return;
            }

            this.dropzoneInstance.on('sending', (file, xhr, formData) => {
                if (this.modals.importLang.langCode) {
                    formData.append('import_lang_code', this.modals.importLang.langCode);
                }
                window.Swal?.loading?.('Importing Lexicon...', 'Parsing JSON and merging records...');
            });

            this.dropzoneInstance.on('success', (file, response) => {
                this.dropzoneInstance.removeAllFiles();
                this.closeModals();
                window.Swal?.toast?.('success', response?.message || 'Lexicon imported successfully.');
                this.refreshDOM();
            });

            this.dropzoneInstance.on('error', (file, errorMessage) => {
                this.dropzoneInstance.removeFile(file);
                const message = typeof errorMessage === 'object' && errorMessage?.message
                    ? errorMessage.message
                    : (typeof errorMessage === 'string' ? errorMessage : 'Failed to import lexicon file.');

                window.Swal?.error?.('Import Error', message);
            });
        },

        submitImport() {
            if (!this.dropzoneInstance || this.dropzoneInstance.getQueuedFiles().length === 0) {
                const swalConfig = typeof window.Swal?.themeConfig === 'function'
                    ? window.Swal.themeConfig()
                    : {};

                window.Swal?.fire?.({
                    icon: 'warning',
                    title: 'Missing File',
                    text: 'Please select a JSON file to import.',
                    ...swalConfig,
                });
                return;
            }

            this.dropzoneInstance.processQueue();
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
                        ...createDefaultModalsState().term,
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
                    createDefaultModalsState().term,
                    baseUrl
                );
            }
        },

        openAddLangModal(langType = 'common') {
            window.Modal.create(
                this.modals.addLang,
                { ...createDefaultModalsState().addLang, langType },
                '/admin/lexicon-codex/language'
            );
        },

        openImportLangModal(langCode = '') {
            window.Modal.create(
                this.modals.importLang,
                { ...createDefaultModalsState().importLang, langCode },
                '/admin/lexicon-codex/import'
            );
        },

        openEditLangModal(code = '', label = '') {
            window.Modal.edit(
                this.modals.editLang,
                { ...createDefaultModalsState().editLang, code, label },
                () => '/admin/lexicon-codex/language'
            );
        },

        closeModals() {
            window.Modal.close(this.modals);
            this.modals.importLang.langCode = '';
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM(isClearAction = false) {
            if (isClearAction) {
                window.Swal?.loading?.('Rebuilding UI...', 'Auto-discovering fresh terms. Almost done!');
                await window.Fetch.get(window.location.href);
            }

            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['lexiconTabsHeader', 'lexiconActiveToolbar', 'lexiconTableContent'],
                    () => {
                        this.closeModals();
                        this.$nextTick(() => this.initSearch());
                    },
                    false
                );
            } else {
                this.closeModals();
                this.$nextTick(() => this.initSearch());
            }
        },
    };
}