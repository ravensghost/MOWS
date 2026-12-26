// resources/js/third-party/clipboardHelper.js

/**
 * Resolve a localised fallback error message from <body> data-i18n-error.
 */
function resolveClipboardErrorMessage() {
    const bodyError = document.body?.dataset?.i18nError;
    if (typeof bodyError === 'string' && bodyError.trim() !== '') {
        return bodyError.trim();
    }

    return 'Failed to copy to clipboard.';
}

/**
 * Fallback copy helper for browsers or contexts without async Clipboard API support.
 */
function fallbackCopyText(text) {
    const textArea = document.createElement('textarea');
    textArea.value = text;
    textArea.setAttribute('readonly', '');
    textArea.style.position = 'fixed';
    textArea.style.opacity = '0';
    document.body.appendChild(textArea);
    textArea.focus();
    textArea.select();
    document.execCommand('copy');
    document.body.removeChild(textArea);
}

/**
 * Safari-safe Clipboard Helper Wrapper.
 * Accepts either a plain string or a Promise resolving to a string so callers
 * can invoke it synchronously inside a user-click gesture.
 */
window.copyToClipboard = async function (textOrPromise, successMessage = 'Copied to clipboard!') {
    try {
        const isPromise = textOrPromise !== null
            && (typeof textOrPromise === 'object' || typeof textOrPromise === 'function')
            && typeof textOrPromise.then === 'function';

        if (isPromise && navigator.clipboard && typeof navigator.clipboard.write === 'function' && typeof ClipboardItem === 'function') {
            const blobPromise = Promise.resolve(textOrPromise).then(
                (resolved) => new Blob([String(resolved ?? '')], { type: 'text/plain' })
            );
            await navigator.clipboard.write([
                new ClipboardItem({ 'text/plain': blobPromise }),
            ]);
        } else {
            const text = isPromise ? String((await textOrPromise) ?? '') : String(textOrPromise ?? '');

            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                await navigator.clipboard.writeText(text);
            } else {
                fallbackCopyText(text);
            }
        }

        if (window.Swal && typeof window.Swal.toast === 'function') {
            window.Swal.toast('success', successMessage);
        }
    } catch (err) {
        console.error('[Clipboard] Failed to copy text: ', err);
        if (window.Swal && typeof window.Swal.error === 'function') {
            window.Swal.error('Error', resolveClipboardErrorMessage());
        }
    }
};

export default window.copyToClipboard;