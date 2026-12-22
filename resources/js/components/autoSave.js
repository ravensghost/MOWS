// resources/js/components/autoSave.js

/**
 * Resolve default configuration for the generalised Blank Core Auto-Save component.
 * Supports both legacy numeric interval arguments (Folio default) and structured
 * option objects (Encyclopedia Codex, Folios, and future Writing Studio providers).
 *
 * @param {number|string|Object} configOrInterval
 * @returns {Object}
 */
function normaliseAutoSaveConfig(configOrInterval = 30000) {
    const isOptionsObject = configOrInterval !== null && typeof configOrInterval === 'object';
    const raw = isOptionsObject ? configOrInterval : { intervalMs: configOrInterval };

    const resource = String(raw.resource || 'folio');
    const isCodex = resource === 'encyclopedia_codex';

    return {
        resource,
        intervalMs: Math.max(5000, Number(raw.intervalMs ?? 30000) || 30000),
        debounceMs: Math.max(500, Number(raw.debounceMs ?? 2500) || 2500),
        contentField: String(raw.contentField || (isCodex ? 'article_text' : 'folio_text')),
        idField: String(raw.idField || (isCodex ? 'article_id' : 'folio_id')),
        createUrl: String(raw.createUrl || (isCodex ? '/admin/encyclopedia-codex/autosave' : '/folios/autosave')),
        updateUrlPattern: String(
            raw.updateUrlPattern || (isCodex ? '/admin/encyclopedia-codex/{id}/autosave' : '/folios/{id}/autosave')
        ),
        draftStatusField: raw.draftStatusField !== undefined
            ? raw.draftStatusField
            : (isCodex ? null : 'folio_status'),
        draftStatusValue: raw.draftStatusValue !== undefined
            ? raw.draftStatusValue
            : (isCodex ? null : 'draft'),
        storagePrefix: String(raw.storagePrefix || 'autosave_offline'),
        paused: Boolean(raw.paused ?? false),
    };
}

/**
 * Determine whether an element is currently hidden via inline `display: none`
 * (matching Alpine's `x-show="false"` behaviour in both browsers and jsdom).
 *
 * @param {HTMLElement|null} el
 * @returns {boolean}
 */
function isHiddenInDom(el) {
    let node = el;
    while (node && node.nodeType === 1) {
        if (node.style && node.style.display === 'none') {
            return true;
        }
        node = node.parentElement;
    }
    return false;
}

/**
 * Generalised Blank Core Auto-Save Alpine micro-component.
 * Powers debounced AJAX auto-saving, shared edit-lock heartbeat renewal,
 * published-article buffer awareness, HTTP 423 lock-conflict handling,
 * and brand-agnostic localStorage offline fallback across Folios and Encyclopedia Codex.
 *
 * // [FUTURE: Track 2 | writing_studio] Extend with IndexedDB multi-draft recovery queue when Writing Studio comes online.
 *
 * @param {number|string|Object} [configOrInterval=30000]
 */
export default function autoSave(configOrInterval = 30000) {
    const config = normaliseAutoSaveConfig(configOrInterval);

    return {
        resource: config.resource,
        contentField: config.contentField,
        idField: config.idField,
        createUrl: config.createUrl,
        updateUrlPattern: config.updateUrlPattern,
        draftStatusField: config.draftStatusField,
        draftStatusValue: config.draftStatusValue,
        storagePrefix: config.storagePrefix,

        saving: false,
        paused: config.paused,
        saveState: 'idle', // idle | saving | saved | buffered | waiting | locked | offline | error
        lastSaved: null,
        lastSavedIso: null,
        lockedByName: null,
        lastSyncedSignature: null,
        isDirty: false,
        timer: null,
        debounceTimer: null,
        intervalMs: config.intervalMs,
        debounceMs: config.debounceMs,
        logs: [],

        init() {
            this.log(`Auto-save initialised (${this.resource}) with interval ${this.intervalMs}ms.`, 'info');

            this.timer = setInterval(() => {
                if (this.paused || !this.isDirty) {
                    return;
                }
                this.triggerAutoSave();
            }, this.intervalMs);
        },

        destroy() {
            if (this.timer) {
                clearInterval(this.timer);
                this.timer = null;
            }
            if (this.debounceTimer) {
                clearTimeout(this.debounceTimer);
                this.debounceTimer = null;
            }
        },

        /**
         * Mark the active form as dirty and schedule a debounced auto-save.
         */
        markDirty() {
            this.isDirty = true;

            if (this.paused || this.saveState === 'locked') {
                return;
            }

            if (this.debounceTimer) {
                clearTimeout(this.debounceTimer);
            }

            this.debounceTimer = setTimeout(() => {
                this.debounceTimer = null;
                if (!this.paused && this.isDirty) {
                    this.triggerAutoSave();
                }
            }, this.debounceMs);
        },

        /**
         * Reset auto-save status flags (typically invoked when opening or closing a modal).
         *
         * @param {Object} [options]
         */
        resetAutoSave(options = {}) {
            if (this.debounceTimer) {
                clearTimeout(this.debounceTimer);
                this.debounceTimer = null;
            }

            this.saving = false;
            this.isDirty = false;
            this.saveState = options.saveState || 'idle';
            this.lastSaved = null;
            this.lastSavedIso = null;
            this.lockedByName = null;
            this.lastSyncedSignature = options.initialSignature ?? null;

            if (typeof options.paused === 'boolean') {
                this.paused = options.paused;
            }
        },

        pause() {
            this.paused = true;
            if (this.debounceTimer) {
                clearTimeout(this.debounceTimer);
                this.debounceTimer = null;
            }
        },

        resume() {
            this.paused = false;
        },

        log(message, type = 'info', data = null) {
            const timestamp = new Date().toLocaleTimeString();
            this.logs.unshift({ timestamp, message, type, data });
            if (this.logs.length > 25) {
                this.logs.pop();
            }
        },

        resolveForm() {
            if (!this.$el) {
                return null;
            }

            return this.$el.tagName === 'FORM'
                ? this.$el
                : (this.$el.closest('form') || this.$el.querySelector('form'));
        },

        extractEditorHtml(form) {
            let htmlContent = '';
            const editorEl = form.querySelector('[x-data*="tiptapHelper"]');

            if (editorEl && window.Alpine && typeof window.Alpine.$data === 'function') {
                const editorComponent = window.Alpine.$data(editorEl);
                if (editorComponent && editorComponent.editor) {
                    const rawEditor = typeof window.Alpine.raw === 'function'
                        ? window.Alpine.raw(editorComponent.editor)
                        : editorComponent.editor;
                    if (rawEditor && typeof rawEditor.getHTML === 'function') {
                        htmlContent = rawEditor.getHTML();
                    }
                } else if (editorComponent && typeof editorComponent.content === 'string') {
                    htmlContent = editorComponent.content;
                }
            }

            if (!htmlContent) {
                const contentInput = form.querySelector(
                    `input[name="${this.contentField}"], textarea[name="${this.contentField}"]`
                );
                htmlContent = contentInput ? contentInput.value : '';
            }

            return String(htmlContent || '');
        },

        resolveRecordId(form) {
            const idInput = form.querySelector(`input[name="${this.idField}"]`);
            const rawVal = idInput ? String(idInput.value || '').trim() : '';

            return rawVal !== '' ? rawVal : null;
        },

        resolveTargetUrl(form, recordId) {
            if (recordId) {
                return this.updateUrlPattern.replace('{id}', encodeURIComponent(recordId));
            }

            if (this.createUrl) {
                return this.createUrl;
            }

            return form.getAttribute('action') || form.action;
        },

        offlineStorageKey(recordId = null) {
            return `${this.storagePrefix}_${this.resource}_${recordId || 'new'}`;
        },

        saveOfflineSnapshot(recordId, htmlContent, formData) {
            if (!window.Storage || typeof window.Storage.set !== 'function') {
                return;
            }

            const fields = {};
            if (formData && typeof formData.forEach === 'function') {
                formData.forEach((value, key) => {
                    if (key !== '_token' && key !== '_method' && typeof value === 'string') {
                        fields[key] = value;
                    }
                });
            }

            window.Storage.set(this.offlineStorageKey(recordId), {
                resource: this.resource,
                record_id: recordId,
                content: htmlContent,
                fields,
                saved_at: new Date().toISOString(),
            });
        },

        clearOfflineSnapshot(recordId = null) {
            if (!window.Storage || typeof window.Storage.remove !== 'function') {
                return;
            }

            window.Storage.remove(this.offlineStorageKey(recordId));
            if (recordId) {
                window.Storage.remove(this.offlineStorageKey(null));
            }
        },

        buildPayloadSignature(formData, htmlContent) {
            const parts = [htmlContent];
            if (formData && typeof formData.forEach === 'function') {
                formData.forEach((value, key) => {
                    if (key !== '_token' && key !== '_method' && key !== this.contentField && typeof value === 'string') {
                        parts.push(`${key}=${value}`);
                    }
                });
            }

            return parts.join('|');
        },

        async triggerAutoSave(options = {}) {
            const force = Boolean(options?.force);

            if (this.saving || (this.paused && !force)) {
                return null;
            }

            const form = this.resolveForm();
            if (!form) {
                this.log('Auto-save skipped: Form not found in scope.', 'warning');
                return null;
            }

            if (!force && isHiddenInDom(form)) {
                this.log('Auto-save skipped: Form is currently hidden.', 'info');
                return null;
            }

            const htmlContent = this.extractEditorHtml(form);
            const trimmedHtml = htmlContent.trim();
            if (!trimmedHtml || trimmedHtml === '<p></p>' || trimmedHtml === '<p><br></p>') {
                this.log('Auto-save skipped: Content is empty.', 'info');
                return null;
            }

            const formData = new FormData(form);
            formData.delete('_method');
            formData.set(this.contentField, htmlContent);

            const signature = this.buildPayloadSignature(formData, htmlContent);
            if (!force && this.lastSyncedSignature !== null && signature === this.lastSyncedSignature) {
                this.isDirty = false;
                return null;
            }

            const recordId = this.resolveRecordId(form);
            const url = this.resolveTargetUrl(form, recordId);

            if (!recordId && this.draftStatusField && this.draftStatusValue) {
                formData.set(this.draftStatusField, this.draftStatusValue);
            }

            this.saving = true;
            this.saveState = 'saving';
            this.$dispatch('autosave-start', { resource: this.resource, record_id: recordId });
            this.log(`Auto-save triggered (${url}).`, 'info');

            try {
                const { ok, status, data } = await window.Fetch.request(url, 'POST', formData, {
                    loading: false,
                    showError: false,
                });

                if (status === 423) {
                    this.saveState = 'locked';
                    this.lockedByName = data?.data?.locked_by_name || null;
                    this.isDirty = false;
                    this.log('Auto-save blocked: Record is locked by another user (HTTP 423).', 'warning', data);
                    this.$dispatch('autosave-locked', {
                        resource: this.resource,
                        status,
                        ...data,
                    });
                    return { ok: false, status, data };
                }

                if (ok) {
                    const responseMode = data?.data?.mode || null;
                    const isWaiting = data?.status === 'waiting_for_volume' || responseMode === 'waiting_for_title';

                    if (isWaiting) {
                        this.saveState = 'waiting';
                        this.log('Auto-save deferred: Required metadata field not yet populated.', 'info', data);
                        this.$dispatch('autosave-waiting', { resource: this.resource, ...data });
                        return { ok: true, status, data };
                    }

                    const nowDate = new Date();
                    this.lastSaved = nowDate.toLocaleTimeString();
                    this.lastSavedIso = nowDate.toISOString();
                    this.lastSyncedSignature = signature;
                    this.isDirty = false;
                    this.lockedByName = null;
                    this.saveState = responseMode === 'buffered' ? 'buffered' : 'saved';

                    const savedId = data?.data?.id ?? data?.[this.idField] ?? null;
                    if (savedId && !recordId) {
                        let hiddenIdInput = form.querySelector(`input[name="${this.idField}"]`);
                        if (!hiddenIdInput) {
                            hiddenIdInput = document.createElement('input');
                            hiddenIdInput.type = 'hidden';
                            hiddenIdInput.name = this.idField;
                            form.appendChild(hiddenIdInput);
                        }
                        hiddenIdInput.value = String(savedId);
                    }

                    this.clearOfflineSnapshot(savedId || recordId);
                    this.log(`Auto-save completed (${this.saveState}) at ${this.lastSaved}.`, 'success', data);
                    this.$dispatch('autosave-success', {
                        resource: this.resource,
                        mode: responseMode || 'draft_saved',
                        saved_id: savedId || recordId,
                        ...data,
                    });

                    return { ok: true, status, data };
                }

                this.saveState = 'error';
                this.saveOfflineSnapshot(recordId, htmlContent, formData);
                this.log(`Auto-save failed with HTTP ${status}; offline fallback saved.`, 'error', data);
                this.$dispatch('autosave-error', { resource: this.resource, status, data });
                return { ok: false, status, data };
            } catch (err) {
                this.saveState = 'offline';
                this.saveOfflineSnapshot(recordId, htmlContent, formData);
                this.log(`Auto-save network error: ${err?.message || 'Offline'}.`, 'error');
                this.$dispatch('autosave-offline', { resource: this.resource, record_id: recordId });
                return { ok: false, status: 0, data: null };
            } finally {
                this.saving = false;
            }
        },
    };
}