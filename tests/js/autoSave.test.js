// tests/js/autoSave.test.js
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import autoSave from '@js/components/autoSave';
import encyclopediaCodexManager from '@js/managers/encyclopediaCodexManager';

/**
 * Helper to mount an autoSave Alpine component onto a synthetic DOM form.
 */
function createAutoSaveHarness(configOrInterval, formHtml, action = '/folios') {
    document.body.innerHTML = `<form action="${action}" method="POST">${formHtml}</form>`;
    const form = document.querySelector('form');
    const dispatched = [];

    const component = autoSave(configOrInterval);
    component.$el = form;
    component.$dispatch = (name, detail = null) => {
        dispatched.push({ name, detail });
    };

    return { form, component, dispatched };
}

describe('Blank Core Generalised autoSave Component', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        window.Storage = {
            set: vi.fn(),
            get: vi.fn(),
            remove: vi.fn(),
        };
        window.Fetch = {
            request: vi.fn(),
            get: vi.fn(),
            post: vi.fn(),
            delete: vi.fn(),
        };
        window.Modal = {
            create: vi.fn((state, defaults, baseUrl) => {
                Object.assign(state, defaults, { isOpen: true, mode: 'create', action: baseUrl, method: 'POST' });
            }),
            edit: vi.fn((state, data, editUrlFn) => {
                Object.assign(state, data, {
                    isOpen: true,
                    mode: 'edit',
                    action: typeof editUrlFn === 'function' ? editUrlFn(data.id) : editUrlFn,
                    method: 'PUT',
                });
            }),
            close: vi.fn((state) => {
                state.isOpen = false;
            }),
        };
    });

    afterEach(() => {
        vi.useRealTimers();
        document.body.innerHTML = '';
        vi.restoreAllMocks();
    });

    it('preserves legacy numeric Folio mode, creates a draft, and injects folio_id', async () => {
        const { form, component, dispatched } = createAutoSaveHarness(
            30000,
            `
                <input type="hidden" name="volume_id" value="4">
                <input type="hidden" name="folio_text" value="<p>Opening bridge scene.</p>">
            `,
            '/folios'
        );

        window.Fetch.request.mockResolvedValueOnce({
            ok: true,
            status: 200,
            data: { status: 'success', message: 'Saved', data: { id: 42 }, redirect: null },
        });

        await component.triggerAutoSave();

        expect(window.Fetch.request).toHaveBeenCalledTimes(1);
        const [url, method, formData] = window.Fetch.request.mock.calls[0];
        expect(url).toBe('/folios/autosave');
        expect(method).toBe('POST');
        expect(formData.get('folio_text')).toBe('<p>Opening bridge scene.</p>');
        expect(formData.get('folio_status')).toBe('draft');

        expect(component.saveState).toBe('saved');
        expect(form.querySelector('input[name="folio_id"]')?.value).toBe('42');
        expect(window.Storage.remove).toHaveBeenCalledWith('autosave_offline_folio_42');
        expect(dispatched.some((e) => e.name === 'autosave-success' && e.detail.saved_id === 42)).toBe(true);

        // Subsequent edit routes to the record-specific autosave endpoint
        form.querySelector('input[name="folio_text"]').value = '<p>Second paragraph added.</p>';
        window.Fetch.request.mockResolvedValueOnce({
            ok: true,
            status: 200,
            data: { status: 'success', message: 'Saved', data: { id: 42 }, redirect: null },
        });

        await component.triggerAutoSave();
        expect(window.Fetch.request.mock.calls[1][0]).toBe('/folios/42/autosave');
    });

    it('supports debounced Encyclopedia Codex auto-save and published-article buffered mode', async () => {
        const { component, dispatched } = createAutoSaveHarness(
            {
                resource: 'encyclopedia_codex',
                debounceMs: 1000,
                contentField: 'article_text',
                idField: 'article_id',
                createUrl: '/admin/encyclopedia-codex/autosave',
                updateUrlPattern: '/admin/encyclopedia-codex/{id}/autosave',
            },
            `
                <input type="hidden" name="article_id" value="9">
                <input type="text" name="article_title" value="Quantum Slipstream">
                <input type="hidden" name="article_text" value="<p>Revised propulsion theory.</p>">
            `,
            '/admin/encyclopedia-codex/9'
        );

        window.Fetch.request.mockResolvedValueOnce({
            ok: true,
            status: 200,
            data: {
                status: 'success',
                message: 'Buffered',
                data: { id: 9, mode: 'buffered' },
                redirect: null,
            },
        });

        component.markDirty();
        expect(window.Fetch.request).not.toHaveBeenCalled();

        await vi.advanceTimersByTimeAsync(1000);

        expect(window.Fetch.request).toHaveBeenCalledTimes(1);
        expect(window.Fetch.request.mock.calls[0][0]).toBe('/admin/encyclopedia-codex/9/autosave');
        expect(component.saveState).toBe('buffered');
        expect(dispatched.some((e) => e.name === 'autosave-success' && e.detail.mode === 'buffered')).toBe(true);

        // Identical payload is skipped without redundant server requests
        await component.triggerAutoSave();
        expect(window.Fetch.request).toHaveBeenCalledTimes(1);
    });

    it('handles HTTP 423 edit-lock conflicts and dispatches autosave-locked', async () => {
        const { component, dispatched } = createAutoSaveHarness(
            { resource: 'encyclopedia_codex' },
            `
                <input type="hidden" name="article_id" value="12">
                <input type="hidden" name="article_text" value="<p>Conflicting draft.</p>">
            `,
            '/admin/encyclopedia-codex/12'
        );

        window.Fetch.request.mockResolvedValueOnce({
            ok: false,
            status: 423,
            data: {
                status: 'error',
                message: 'Locked',
                data: { is_locked: true, locked_by_name: 'Commander Vale' },
                redirect: null,
            },
        });

        await component.triggerAutoSave();

        expect(component.saveState).toBe('locked');
        expect(component.lockedByName).toBe('Commander Vale');
        expect(dispatched.some((e) => e.name === 'autosave-locked')).toBe(true);
    });

    it('stores a brand-agnostic offline fallback snapshot on network failure', async () => {
        const { component, dispatched } = createAutoSaveHarness(
            { resource: 'encyclopedia_codex' },
            `
                <input type="hidden" name="article_id" value="7">
                <input type="text" name="article_title" value="Offline Entry">
                <input type="hidden" name="article_text" value="<p>Saved while offline.</p>">
            `,
            '/admin/encyclopedia-codex/7'
        );

        window.Fetch.request.mockRejectedValueOnce(new Error('Network down'));

        await component.triggerAutoSave();

        expect(component.saveState).toBe('offline');
        expect(window.Storage.set).toHaveBeenCalledWith(
            'autosave_offline_encyclopedia_codex_7',
            expect.objectContaining({
                resource: 'encyclopedia_codex',
                record_id: '7',
                content: '<p>Saved while offline.</p>',
            })
        );
        expect(dispatched.some((e) => e.name === 'autosave-offline')).toBe(true);
    });

    it('promotes a newly auto-saved Codex draft into edit mode inside encyclopediaCodexManager', () => {
        const manager = encyclopediaCodexManager({ baseUrl: '/admin/encyclopedia-codex' });
        manager.$nextTick = (cb) => cb();

        manager.modals.article.isOpen = true;
        manager.modals.article.mode = 'create';
        manager.modals.article.id = null;

        manager.handleAutoSaveSuccess({
            mode: 'draft_saved',
            saved_id: 55,
            data: {
                id: 55,
                mode: 'draft_saved',
                edit_lock: { is_locked: true, locked_by_user_id: 1, locked_by_name: 'Editor' },
            },
        });

        expect(manager.modals.article.id).toBe(55);
        expect(manager.modals.article.mode).toBe('edit');
        expect(manager.modals.article.method).toBe('PUT');
        expect(manager.modals.article.action).toBe('/admin/encyclopedia-codex/55');
        expect(manager.modals.article.is_visible).toBe(false);
        expect(manager.draftCreatedViaAutoSave).toBe(true);

        // Restoring a buffered snapshot updates modal fields and dispatches set-editor-content
        const editorEvents = [];
        window.addEventListener('set-editor-content', (e) => editorEvents.push(e.detail));

        manager.pendingBuffer = {
            article_title: 'Buffered Title',
            article_category: 'Lore',
            article_text: '<p>Buffered Canon</p>',
        };
        manager.restoreAutoSaveBuffer();

        expect(manager.modals.article.article_title).toBe('Buffered Title');
        expect(manager.modals.article.article_category).toBe('Lore');
        expect(manager.pendingBuffer).toBeNull();
        expect(editorEvents).toEqual([{ content: '<p>Buffered Canon</p>' }]);
    });
});