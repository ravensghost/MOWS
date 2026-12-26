// resources/js/utility/domHelper.js

/**
 * Safely replace an element's inner HTML without breaking parent Alpine.js x-data scopes
 * or triggering duplicate MutationObserver initialisations.
 *
 * @param {HTMLElement} targetEl
 * @param {string} rawHtml
 * @param {boolean} [sanitize=false]
 */
function swapElementHtml(targetEl, rawHtml, sanitize = false) {
    if (!targetEl) {
        return;
    }

    targetEl.querySelectorAll('[x-tooltip]').forEach((el) => {
        if (el._tippy) {
            el._tippy.destroy();
        }
    });

    let safeHtml = rawHtml;
    if (sanitize) {
        if (window.PurifyHelper && typeof window.PurifyHelper.clean === 'function') {
            safeHtml = window.PurifyHelper.clean(rawHtml);
        } else if (window.DOMPurify && typeof window.DOMPurify.sanitize === 'function') {
            safeHtml = window.DOMPurify.sanitize(rawHtml);
        }
    }

    const performSwap = () => {
        if (window.Alpine && typeof window.Alpine.destroyTree === 'function') {
            Array.from(targetEl.children).forEach((child) => window.Alpine.destroyTree(child));
        }
        targetEl.innerHTML = safeHtml;
    };

    if (window.Alpine && typeof window.Alpine.mutateDom === 'function') {
        window.Alpine.mutateDom(performSwap);
    } else {
        performSwap();
    }

    if (window.Alpine) {
        Array.from(targetEl.children).forEach((child) => window.Alpine.initTree(child));
    }
}

/**
 * Fetch the current page fresh with strict no-cache headers so browser caches
 * never serve stale pills, badges, or table rows after an AJAX mutation.
 *
 * @returns {Promise<Document>}
 */
async function fetchFreshDocument() {
    const response = await fetch(window.location.href, {
        cache: 'no-store',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Cache-Control': 'no-cache, no-store, must-revalidate',
            'Pragma': 'no-cache',
        },
    });

    const html = await response.text();
    return new DOMParser().parseFromString(html, 'text/html');
}

/**
 * Internal Helper: Synchronises global layout partials (header, navigation,
 * drawer, footer, auth-modal, and any future data-global-sync badge strips)
 * from the freshly fetched HTML document without breaking Alpine bindings.
 */
function syncGlobalNavigation(doc) {
    const newLang = doc.documentElement.getAttribute('lang');
    if (newLang) {
        document.documentElement.setAttribute('lang', newLang);
    }
    if (doc.title) {
        document.title = doc.title;
    }

    doc.querySelectorAll('[data-global-sync]').forEach((newPartial) => {
        const key = newPartial.getAttribute('data-global-sync');
        const currentPartial = document.querySelector(`[data-global-sync="${key}"]`);

        if (currentPartial) {
            swapElementHtml(currentPartial, newPartial.innerHTML, false);
        }
    });

    if (!document.querySelector('[data-global-sync="navigation"]')) {
        ['primary', 'drawer'].forEach((zone) => {
            const currentNav = document.querySelector(`[data-global-nav="${zone}"]`);
            const newNav = doc.querySelector(`[data-global-nav="${zone}"]`);

            if (currentNav && newNav) {
                swapElementHtml(currentNav, newNav.innerHTML, false);
            }
        });
    }
}

window.syncGlobalNavigation = syncGlobalNavigation;

/**
 * Unified DOM Update Utility (sanitize = false by default to preserve Alpine bindings).
 *
 * @param {Object} componentRefs - Component $refs object
 * @param {Array<string>} refNames - Array of ref names to update
 * @param {Function|null} [onSuccess=null] - Optional callback (doc) => {}
 * @param {boolean} [sanitize=false] - Whether to apply window.PurifyHelper.clean()
 */
window.updateDOM = async function (componentRefs, refNames = [], onSuccess = null, sanitize = false) {
    try {
        const doc = await fetchFreshDocument();

        refNames.forEach((refName) => {
            const currentEl = componentRefs?.[refName] || document.querySelector(`[x-ref="${refName}"]`);
            const newEl = doc.querySelector(`[x-ref="${refName}"]`);

            if (currentEl && newEl) {
                swapElementHtml(currentEl, newEl.innerHTML, sanitize);
            }
        });

        syncGlobalNavigation(doc);

        if (typeof onSuccess === 'function') {
            onSuccess(doc);
        }
    } catch (err) {
        console.error('DOM Update Error:', err);
        window.Swal?.error?.('Error', 'Failed to update component view.');
    }
};

/**
 * Unified DOM Refresh Utility (sanitize = false by default to preserve Alpine bindings).
 *
 * @param {string} [targetSelector='.table-wrapper'] - CSS selector for target element
 * @param {Function|null} [onSuccess=null] - Optional callback (doc) => {}
 * @param {boolean} [sanitize=false] - Whether to apply window.PurifyHelper.clean()
 */
window.refreshDOM = async function (targetSelector = '.table-wrapper', onSuccess = null, sanitize = false) {
    try {
        const doc = await fetchFreshDocument();
        const newContent = doc.querySelector(targetSelector);
        const currentContent = document.querySelector(targetSelector);

        if (newContent && currentContent) {
            swapElementHtml(currentContent, newContent.innerHTML, sanitize);
            syncGlobalNavigation(doc);

            if (typeof onSuccess === 'function') {
                onSuccess(doc);
            }
        }
    } catch (error) {
        console.error('DOM Refresh Failed:', error);
        window.Swal?.error?.('Error', 'Failed to refresh view content.');
    }
};

export default window.updateDOM;