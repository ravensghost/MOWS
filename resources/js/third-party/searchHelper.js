// resources/js/third-party/searchHelper.js
import Fuse from 'fuse.js';

/**
 * Global Search Helper Wrapper using Fuse.js
 *
 * Provides both standalone index creation (`window.Search.create`) and
 * one-line Alpine manager binding (`window.Search.bind`) with duplicate-watcher
 * protection for `window.updateDOM()` refreshes.
 */
window.Search = {
    /**
     * Build a Fuse.js search helper from a CSS selector or an array of objects.
     *
     * @param {string|Array<Object>} selectorOrItems
     * @param {Array<string>} [keys=['name']]
     * @param {Object} [options={}]
     * @returns {{ fuse: Fuse, search: (query: string) => Array<number|string>, searchObjects: (query: string) => Array<Object> }}
     */
    create(selectorOrItems, keys = ['name'], options = {}) {
        let items = [];

        if (typeof selectorOrItems === 'string') {
            const root = options.root instanceof HTMLElement ? options.root : document;
            const elements = root.querySelectorAll(selectorOrItems);

            items = Array.from(elements).map((el) => {
                const item = { element: el };

                // Extract dataset attributes or data-* attributes based on specified keys
                keys.forEach((key) => {
                    if (key.includes('.')) {
                        const parts = key.split('.');
                        let val = el;
                        parts.forEach((part) => {
                            val = val ? (val.dataset ? val.dataset[part] : val[part]) : '';
                        });
                        item[key] = val || '';
                    } else {
                        item[key] = el.dataset[key] || el.getAttribute(`data-${key}`) || '';
                    }
                });

                // Preserve non-numeric string data-id tokens alongside numeric IDs
                if (el.dataset.id !== undefined && el.dataset.id !== '') {
                    const numericId = Number(el.dataset.id);
                    item.id = Number.isNaN(numericId) ? el.dataset.id : numericId;
                }

                return item;
            });
        } else if (Array.isArray(selectorOrItems)) {
            items = selectorOrItems;
        }

        const { root: _ignoredRoot, ...fuseOverrides } = options;

        const defaultOptions = {
            keys,
            threshold: 0.3,
            includeScore: false,
            ignoreLocation: true,
            ...fuseOverrides,
        };

        const fuseInstance = new Fuse(items, defaultOptions);

        return {
            fuse: fuseInstance,

            search(query) {
                if (!query || !query.trim()) {
                    return items.map((item) => item.id).filter((id) => id !== undefined);
                }

                const results = fuseInstance.search(query.trim());
                return results.map((result) => result.item.id).filter((id) => id !== undefined);
            },

            searchObjects(query) {
                if (!query || !query.trim()) {
                    return items;
                }

                return fuseInstance.search(query.trim()).map((result) => result.item);
            },
        };
    },

    /**
     * Bind Fuse.js live filtering directly onto an Alpine.js page manager.
     * Safe to re-invoke after `window.updateDOM()` — rebuilds the index and
     * re-applies any active `searchQuery` without registering duplicate watchers.
     *
     * @param {Object} component - Alpine manager `this` context
     * @param {string|Array<Object>} selectorOrItems - CSS selector (e.g. '[data-search-item]') or items array
     * @param {Array<string>} [keys=['name']] - Dataset keys to index
     * @param {Object} [options={}] - Optional Fuse.js overrides
     * @returns {Object|null}
     */
    bind(component, selectorOrItems, keys = ['name'], options = {}) {
        if (!component || typeof component !== 'object') {
            return null;
        }

        const effectiveOptions = {
            ...(component.$el instanceof HTMLElement && !options.root ? { root: component.$el } : {}),
            ...options,
        };

        const helperInstance = this.create(selectorOrItems, keys, effectiveOptions);
        component.searchHelperInstance = helperInstance;

        const applyFilter = (queryValue) => {
            const trimmed = String(queryValue ?? '').trim();
            if (!trimmed || !component.searchHelperInstance) {
                component.filteredIds = null;
                return;
            }

            const results = component.searchHelperInstance.search(trimmed);
            component.filteredIds = Array.isArray(results)
                ? results.map((res) => String(res?.id ?? res))
                : [];
        };

        // Attach the Alpine $watch listener once per manager instance
        if (!component._searchWatcherBound && typeof component.$watch === 'function') {
            component._searchWatcherBound = true;
            component.$watch('searchQuery', (val) => {
                applyFilter(val);
            });
        }

        // Re-apply any active query immediately (e.g. after window.updateDOM())
        applyFilter(component.searchQuery);

        return helperInstance;
    },
};

window.Fuse = Fuse;

export default Fuse;