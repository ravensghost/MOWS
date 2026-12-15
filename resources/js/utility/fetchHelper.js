// resources/js/utility/fetchHelper.js

/**
 * Global Fetch / AJAX Utility
 * Standardises CSRF tokens, JSON/FormData payloads, method spoofing,
 * centralised HTTP error handling (401/419/422/429/500), and optional
 * rate-limited client error reporting.
 */
window.Fetch = {
    _clientErrorCount: 0,
    _maxClientErrorsPerPage: 3,

    csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    },

    /**
     * Format a user-friendly error message from the canonical 4-key JSON envelope.
     */
    formatErrorMessage(status, data) {
        if (data?.message) {
            const errorId = data?.data?.error_id;
            return errorId ? `${data.message} (Ref: ${errorId})` : String(data.message);
        }

        const fallbacks = {
            401: 'Your session has expired. Please sign in again.',
            419: 'Your page session token expired. Please refresh the page and try again.',
            422: 'Please check the highlighted form fields and try again.',
            429: 'Too many requests. Please wait a moment before trying again.',
            500: 'An unexpected server error occurred. Please try again shortly.',
            503: 'The service is temporarily unavailable. Please try again shortly.',
        };

        return fallbacks[status] || 'An unexpected error occurred.';
    },

    /**
     * Handle centralised HTTP status alerts when `showError` is enabled.
     */
    handleHttpStatus(status, data, showError = true) {
        if (!showError || !window.Swal) {
            return;
        }

        if (status === 401) {
            window.Swal.error('Unauthorised', this.formatErrorMessage(401, data));
            if (data?.redirect) {
                setTimeout(() => { window.location.href = data.redirect; }, 1200);
            }
            return;
        }

        if (status === 419) {
            window.Swal.error('Session Expired', this.formatErrorMessage(419, data));
            return;
        }

        if (status === 422 || status === 429 || status >= 500) {
            window.Swal.error('Error', this.formatErrorMessage(status, data));
        }
    },

    async request(url, method = 'GET', payload = null, options = {}) {
        const {
            loading = false,
            loadingTitle = 'Please wait...',
            loadingHtml = 'Processing request...',
            showError = true,
            handleHttpErrors = false,
        } = options;

        if (loading && window.Swal) {
            window.Swal.loading(loadingTitle, loadingHtml);
        }

        const isFormData = payload instanceof FormData;
        const headers = {
            'X-CSRF-TOKEN': this.csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
            ...(options.headers || {}),
        };

        let body = null;
        let actualMethod = method.toUpperCase();

        if (payload && actualMethod !== 'GET') {
            if (isFormData) {
                if (actualMethod !== 'POST') {
                    payload.append('_method', actualMethod);
                    actualMethod = 'POST';
                }
                body = payload;
            } else {
                headers['Content-Type'] = 'application/json';
                const dataObj = { ...payload };
                if (actualMethod !== 'POST') {
                    dataObj._method = actualMethod;
                    actualMethod = 'POST';
                }
                body = JSON.stringify(dataObj);
            }
        }

        try {
            const response = await fetch(url, {
                method: actualMethod,
                headers,
                body,
            });

            const data = await response.json().catch(() => ({}));

            if (window.Swal && loading) {
                window.Swal.close();
            }

            if (!response.ok && handleHttpErrors) {
                this.handleHttpStatus(response.status, data, showError);
            }

            return { ok: response.ok, status: response.status, data };
        } catch (error) {
            if (window.Swal && loading) {
                window.Swal.close();
            }
            if (showError && window.Swal) {
                window.Swal.error('Error', 'An unexpected network error occurred.');
            }
            throw error;
        }
    },

    /**
     * Report an uncaught browser runtime error or promise rejection (rate-limited, opt-in).
     */
    reportClientError(details = {}) {
        const isEnabled = document.body?.dataset?.clientErrorReporting === '1';
        if (!isEnabled || this._clientErrorCount >= this._maxClientErrorsPerPage) {
            return;
        }

        this._clientErrorCount += 1;

        fetch('/diagnostics/client-error', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': this.csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                message: String(details.message || 'Unknown client error').slice(0, 500),
                source: String(details.source || window.location.pathname).slice(0, 255),
                line: Number(details.line || 0),
                column: Number(details.column || 0),
            }),
        }).catch(() => {
            // Silently ignore secondary reporting errors
        });
    },

    get(url, options = {}) {
        return this.request(url, 'GET', null, options);
    },

    post(url, payload = {}, options = {}) {
        return this.request(url, 'POST', payload, options);
    },

    put(url, payload = {}, options = {}) {
        return this.request(url, 'PUT', payload, options);
    },

    patch(url, payload = {}, options = {}) {
        return this.request(url, 'PATCH', payload, options);
    },

    delete(url, payload = {}, options = {}) {
        return this.request(url, 'DELETE', payload, options);
    },
};

if (typeof window !== 'undefined' && !window.__mowsClientErrorListenersBound) {
    window.__mowsClientErrorListenersBound = true;

    window.addEventListener('error', (event) => {
        window.Fetch.reportClientError({
            message: event?.message || 'Script error',
            source: event?.filename || window.location.pathname,
            line: event?.lineno || 0,
            column: event?.colno || 0,
        });
    });

    window.addEventListener('unhandledrejection', (event) => {
        const reason = event?.reason;
        window.Fetch.reportClientError({
            message: reason?.message || String(reason || 'Unhandled promise rejection'),
            source: window.location.pathname,
        });
    });
}

export default window.Fetch;