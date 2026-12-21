// tests/js/searchAndContract.test.js
import { describe, it, expect, beforeEach, vi } from 'vitest';
import '@js/third-party/alpineHelper.js';
import '@js/third-party/searchHelper.js';
import tiptapHelper from '@js/third-party/tiptapHelper.js';

describe('Alpine plugins, window.Search.bind() & 3-Way JS Contract', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        vi.restoreAllMocks();
    });

    it('registers Alpine globally with collapse, focus, and persist plugins', () => {
        expect(window.Alpine).toBeDefined();
        expect(typeof window.Alpine.plugin).toBe('function');
        expect(typeof window.Alpine.raw).toBe('function');
    });

    it('binds Fuse.js search to an Alpine manager and avoids duplicate watchers on re-bind', () => {
        document.body.innerHTML = `
            <div id="hub">
                <div data-search-item data-id="101" data-title="Command Centre"></div>
                <div data-search-item data-id="--theme-bg-body" data-title="Body Background Colour"></div>
            </div>
        `;

        const watchCallbacks = [];
        const component = {
            $el: document.getElementById('hub'),
            searchQuery: '',
            searchHelperInstance: null,
            filteredIds: null,
            $watch: vi.fn((prop, cb) => {
                watchCallbacks.push({ prop, cb });
            }),
        };

        window.Search.bind(component, '[data-search-item]', ['title'], { threshold: 0.35 });

        expect(component.$watch).toHaveBeenCalledTimes(1);
        expect(component.filteredIds).toBeNull();

        // Trigger live search for string data-id token
        component.searchQuery = 'Background';
        watchCallbacks[0].cb(component.searchQuery);
        expect(component.filteredIds).toEqual(['--theme-bg-body']);

        // Clearing searchQuery resets filteredIds to null
        component.searchQuery = '   ';
        watchCallbacks[0].cb(component.searchQuery);
        expect(component.filteredIds).toBeNull();

        // Re-binding after a simulated window.updateDOM() must not stack a second $watch
        component.searchQuery = 'Command';
        window.Search.bind(component, '[data-search-item]', ['title'], { threshold: 0.35 });
        expect(component.$watch).toHaveBeenCalledTimes(1);
        expect(component.filteredIds).toEqual(['101']);
    });

    it('listens strictly to set-editor-content, ignores set-chapter-editor-content, and cleans up on destroy', () => {
        const setContent = vi.fn();
        const destroyEditor = vi.fn();

        const instance = tiptapHelper('<p>Initial</p>');
        instance.$nextTick = () => { };
        instance.$el = document.createElement('div');
        instance.$refs = {};
        instance.editor = {
            commands: { setContent },
            destroy: destroyEditor,
        };

        instance.init();

        // Legacy event must be ignored
        window.dispatchEvent(new CustomEvent('set-chapter-editor-content', {
            detail: { content: '<p>Legacy</p>' },
        }));
        expect(instance.content).toBe('<p>Initial</p>');
        expect(setContent).not.toHaveBeenCalled();

        // Canonical event must update state and editor
        window.dispatchEvent(new CustomEvent('set-editor-content', {
            detail: { content: '<p>Updated</p>' },
        }));
        expect(instance.content).toBe('<p>Updated</p>');
        expect(setContent).toHaveBeenCalledWith('<p>Updated</p>', false);

        // Destroy must remove the window listener and destroy the editor
        instance.destroy();
        expect(destroyEditor).toHaveBeenCalledTimes(1);
        expect(instance.editor).toBeNull();

        window.dispatchEvent(new CustomEvent('set-editor-content', {
            detail: { content: '<p>After Destroy</p>' },
        }));
        expect(instance.content).toBe('<p>Updated</p>');
    });
});