// resources/js/managers/encyclopediaCodexManager.js

/**
 * Create a fresh default state object for the Encyclopedia Codex article modal.
 *
 * @returns {Object}
 */
function createDefaultArticleState() {
    return {
        isOpen: false,
        mode: 'create',
        method: 'POST',
        action: '/admin/encyclopedia-codex',
        id: null,
        article_title: '',
        article_category: 'General',
        article_text: '',
        is_visible: true,
    };
}

/**
 * Create a fresh default edit-lock state object.
 *
 * @returns {Object}
 */
function createDefaultLockState() {
    return {
        is_locked: false,
        locked_by_another: false,
        locked_by_user_id: null,
        locked_by_name: null,
        locked_at: null,
        expires_at: null,
        ttl_minutes: 10,
    };
}

/**
 * Read a global data-i18n-* label from <body>.
 *
 * @param {string} key
 * @returns {string}
 */
function bodyI18n(key) {
    return document.body?.dataset?.[key] || '';
}

/**
 * Encyclopedia Codex Manager
 * Powers both the Admin Encyclopedia Codex Hub (CRUD, TipTap modal, shared edit locks,
 * debounced draft auto-save, and published-article buffer recovery) and the public
 * Encyclopedia Codex module (fuzzy search + category filtering).
 *
 * @param {Object} [config={}]
 */
export default function encyclopediaCodexManager(config = {}) {
    return {
        // 1. State Properties Upfront (Unified Modals, Search, Lock & Auto-Save Contract)
        modals: {
            article: createDefaultArticleState(),
        },
        baseUrl: config.baseUrl || '/admin/encyclopedia-codex',
        i18n: config.i18n || {},
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,
        isLoading: false,
        lockState: createDefaultLockState(),
        pendingBuffer: null,
        autoSaveState: 'idle', // idle | saving | saved | buffered | waiting | locked | offline | error
        autoSaveTime: null,
        draftCreatedViaAutoSave: false,

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
        },

        // 3. Search & Filtering (Fuse.js Integration via window.Search.bind)
        initSearch() {
            const selector = '[data-search-item]';
            const keys = [
                'article_title',
                'article_category',
                'article_text',
                'articleTitle',
                'articleCategory',
                'articleText',
            ];

            if (!window.Search || !this.$el?.querySelector(selector)) {
                return;
            }

            if (typeof window.Search.bind === 'function') {
                window.Search.bind(this, selector, keys, { threshold: 0.35 });
                return;
            }

            this.searchHelperInstance = window.Search.create(selector, keys, { threshold: 0.35 });
            if (!this._searchWatcherBound) {
                this._searchWatcherBound = true;
                this.$watch('searchQuery', (val) => {
                    const q = String(val || '').trim();
                    if (!q || !this.searchHelperInstance) {
                        this.filteredIds = null;
                        return;
                    }
                    const results = this.searchHelperInstance.search(q);
                    this.filteredIds = Array.isArray(results)
                        ? results.map((res) => String(res?.item?.id ?? res?.id ?? res))
                        : [];
                });
            }
        },

        isItemVisible(id) {
            if (!this.searchQuery.trim() || this.filteredIds === null) {
                return true;
            }

            return this.filteredIds.includes(String(id));
        },

        // 4. Modal, Edit Lock & Auto-Save Action Handlers
        async openModal(mode = 'create', data = {}, baseUrl = null) {
            const targetBaseUrl = baseUrl || this.baseUrl;
            this.lockState = createDefaultLockState();
            this.pendingBuffer = null;
            this.autoSaveState = 'idle';
            this.autoSaveTime = null;
            this.draftCreatedViaAutoSave = false;

            if (mode === 'edit') {
                window.Modal.edit(
                    this.modals.article,
                    {
                        ...createDefaultArticleState(),
                        ...data,
                        article_title: data.article_title ?? '',
                        article_category: data.article_category ?? 'General',
                        article_text: data.article_text ?? '',
                        is_visible: data.is_visible !== undefined ? Boolean(data.is_visible) : true,
                    },
                    (id) => `${targetBaseUrl}/${id}`
                );
            } else {
                window.Modal.create(
                    this.modals.article,
                    createDefaultArticleState(),
                    targetBaseUrl
                );
            }

            // Reset auto-save component paused while editor mounts & lock negotiates
            window.dispatchEvent(new CustomEvent('codex-autosave-reset', {
                detail: { paused: mode === 'edit', saveState: 'idle' },
            }));

            this.$nextTick(() => {
                window.dispatchEvent(new CustomEvent('set-editor-content', {
                    detail: { content: this.modals.article.article_text || '' },
                }));
            });

            if (mode === 'edit' && this.modals.article.id) {
                const locked = await this.acquireArticleLock(this.modals.article.id);
                if (locked) {
                    await this.checkAutoSaveBuffer(this.modals.article.id);
                    window.dispatchEvent(new CustomEvent('codex-autosave-resume'));
                } else {
                    window.dispatchEvent(new CustomEvent('codex-autosave-pause'));
                }
            }
        },

        async closeModal(skipRelease = false) {
            const activeId = this.modals.article.id;
            const shouldRelease = !skipRelease && activeId && !this.lockState.locked_by_another;
            const shouldRefreshDraft = !skipRelease && this.draftCreatedViaAutoSave;

            window.dispatchEvent(new CustomEvent('codex-autosave-reset', {
                detail: { paused: true, saveState: 'idle' },
            }));

            window.Modal.close(this.modals.article);
            this.lockState = createDefaultLockState();
            this.pendingBuffer = null;
            this.autoSaveState = 'idle';
            this.autoSaveTime = null;
            this.draftCreatedViaAutoSave = false;

            if (shouldRelease) {
                await this.releaseArticleLock(activeId);
            }

            if (shouldRefreshDraft) {
                await this.refreshDOM(true);
            }
        },

        handleEditorUpdate(detail) {
            if (typeof detail !== 'string') {
                return;
            }
            this.modals.article.article_text = detail;
            this.handleFieldInput();
        },

        handleFieldInput() {
            if (!this.modals.article.isOpen || this.lockState.locked_by_another) {
                return;
            }
            window.dispatchEvent(new CustomEvent('codex-autosave-dirty'));
        },

        handleAutoSaveStart() {
            this.autoSaveState = 'saving';
        },

        handleAutoSaveSuccess(detail = {}) {
            const mode = detail?.mode || detail?.data?.mode || 'draft_saved';
            const savedId = detail?.saved_id ?? detail?.data?.id ?? null;

            this.autoSaveState = mode === 'buffered' ? 'buffered' : 'saved';
            this.autoSaveTime = new Date().toLocaleTimeString();

            // Promote a brand-new auto-saved draft into edit mode so explicit Save updates in place
            if (savedId && !this.modals.article.id) {
                this.modals.article.id = savedId;
                this.modals.article.mode = 'edit';
                this.modals.article.action = `${this.baseUrl}/${savedId}`;
                this.modals.article.method = 'PUT';
                this.modals.article.is_visible = false;
                this.draftCreatedViaAutoSave = true;
            }

            if (detail?.data?.edit_lock) {
                this.lockState = {
                    ...createDefaultLockState(),
                    ...detail.data.edit_lock,
                    locked_by_another: false,
                };
            }
        },

        handleAutoSaveLocked(detail = {}) {
            const lockData = detail?.data || {};
            this.autoSaveState = 'locked';
            this.lockState = {
                ...createDefaultLockState(),
                ...lockData,
                is_locked: true,
                locked_by_another: true,
            };
            window.dispatchEvent(new CustomEvent('codex-autosave-pause'));
        },

        handleAutoSaveWaiting() {
            this.autoSaveState = 'waiting';
        },

        handleAutoSaveOffline() {
            this.autoSaveState = 'offline';
        },

        handleAutoSaveError() {
            this.autoSaveState = 'error';
        },

        async acquireArticleLock(id) {
            try {
                const { ok, status, data } = await window.Fetch.post(
                    `${this.baseUrl}/${id}/lock`,
                    {},
                    { loading: false, showError: false }
                );

                if (status === 423) {
                    this.lockState = {
                        ...createDefaultLockState(),
                        ...(data?.data || {}),
                        is_locked: true,
                        locked_by_another: true,
                    };
                    this.autoSaveState = 'locked';
                    return false;
                }

                if (ok) {
                    this.lockState = {
                        ...createDefaultLockState(),
                        ...(data?.data || {}),
                        locked_by_another: false,
                    };
                    return true;
                }
            } catch (error) {
                console.error('[EncyclopediaCodexManager] Failed to acquire edit lock:', error);
            }

            return true;
        },

        async releaseArticleLock(id) {
            try {
                await window.Fetch.post(
                    `${this.baseUrl}/${id}/unlock`,
                    {},
                    { loading: false, showError: false }
                );
            } catch (error) {
                // Silent fallback: server-side TTL expires automatically if offline
            }
        },

        async pingLockHolder(id) {
            const targetId = id || this.modals.article.id;
            if (!targetId) {
                return;
            }

            const { ok, data } = await window.Fetch.post(
                `${this.baseUrl}/${targetId}/ping`,
                {},
                { loading: false, showError: true }
            );

            if (ok && window.Swal?.toast) {
                window.Swal.toast('success', data?.message || bodyI18n('i18nSuccess'));
            }
        },

        async forceUnlockArticle(id, articleTitle = '') {
            const targetId = id || this.modals.article.id;
            if (!targetId || !window.Swal) {
                return;
            }

            const confirmTitle = this.i18n.forceUnlockTitle || bodyI18n('i18nConfirm');
            const confirmText = articleTitle
                ? `${this.i18n.forceUnlockBody || ''} (${articleTitle})`.trim()
                : (this.i18n.forceUnlockBody || '');

            const result = await window.Swal.confirm(
                confirmTitle,
                confirmText,
                this.i18n.forceUnlockConfirm || bodyI18n('i18nConfirm')
            );

            if (!result?.isConfirmed) {
                return;
            }

            const { ok, data } = await window.Fetch.post(
                `${this.baseUrl}/${targetId}/force-unlock`,
                {},
                { loading: true, showError: true }
            );

            if (!ok) {
                return;
            }

            window.Swal.toast?.('success', data?.message || bodyI18n('i18nSuccess'));

            // If this article is currently open in the editor modal, immediately claim the lock
            if (this.modals.article.isOpen && Number(this.modals.article.id) === Number(targetId)) {
                const acquired = await this.acquireArticleLock(targetId);
                if (acquired) {
                    this.autoSaveState = 'idle';
                    await this.checkAutoSaveBuffer(targetId);
                    window.dispatchEvent(new CustomEvent('codex-autosave-resume'));
                }
            }

            await this.refreshDOM(true);
        },

        async checkAutoSaveBuffer(id) {
            try {
                const { ok, data } = await window.Fetch.get(
                    `${this.baseUrl}/${id}/autosave-buffer`,
                    { loading: false, showError: false }
                );

                if (ok && data?.data?.has_buffer && data?.data?.buffer) {
                    this.pendingBuffer = data.data.buffer;
                } else {
                    this.pendingBuffer = null;
                }
            } catch (error) {
                this.pendingBuffer = null;
            }
        },

        restoreAutoSaveBuffer() {
            if (!this.pendingBuffer) {
                return;
            }

            this.modals.article.article_title = this.pendingBuffer.article_title ?? this.modals.article.article_title;
            this.modals.article.article_category = this.pendingBuffer.article_category ?? this.modals.article.article_category;
            this.modals.article.article_text = this.pendingBuffer.article_text ?? this.modals.article.article_text;

            this.$nextTick(() => {
                window.dispatchEvent(new CustomEvent('set-editor-content', {
                    detail: { content: this.modals.article.article_text || '' },
                }));
            });

            this.pendingBuffer = null;
            this.autoSaveState = 'buffered';
            window.dispatchEvent(new CustomEvent('codex-autosave-dirty'));
        },

        async discardAutoSaveBuffer() {
            const targetId = this.modals.article.id;
            if (!targetId) {
                this.pendingBuffer = null;
                return;
            }

            const { ok, data } = await window.Fetch.delete(
                `${this.baseUrl}/${targetId}/autosave-buffer`,
                {},
                { loading: false, showError: true }
            );

            if (ok) {
                this.pendingBuffer = null;
                this.autoSaveState = 'idle';
                window.Swal?.toast?.('success', data?.message || bodyI18n('i18nSuccess'));
            }
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM(keepModalOpen = false) {
            if (!keepModalOpen && this.modals.article.isOpen) {
                await this.closeModal(true);
            }

            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['encyclopediaCodexContent'],
                    () => {
                        this.$nextTick(() => this.initSearch());
                    },
                    false
                );
            } else {
                this.$nextTick(() => this.initSearch());
            }
        },
    };
}