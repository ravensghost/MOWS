// resources/js/components/authModalSecurity.js
// resources/js/components/authModalSecurity.js

function isWebAuthnSupported() {
    return typeof window !== 'undefined'
        && window.isSecureContext
        && typeof window.PublicKeyCredential !== 'undefined'
        && typeof navigator.credentials?.get === 'function';
}

function base64UrlToUint8Array(base64Url) {
    const padded = String(base64Url || '')
        .replace(/-/g, '+')
        .replace(/_/g, '/')
        .padEnd(Math.ceil(String(base64Url || '').length / 4) * 4, '=');
    const binary = window.atob(padded);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i += 1) {
        bytes[i] = binary.charCodeAt(i);
    }
    return bytes;
}

function arrayBufferToBase64Url(buffer) {
    if (!buffer) {
        return '';
    }
    const bytes = new Uint8Array(buffer);
    let binary = '';
    for (let i = 0; i < bytes.byteLength; i += 1) {
        binary += String.fromCharCode(bytes[i]);
    }
    return window.btoa(binary)
        .replace(/\+/g, '-')
        .replace(/\//g, '_')
        .replace(/=+$/g, '');
}

/**
 * Convert JSON-serialised `lbuchs/webauthn` get arguments into native
 * `PublicKeyCredentialRequestOptions` with Uint8Array binary fields.
 *
 * @param {Object} rawArgs
 * @returns {Object}
 */
function prepareRequestOptions(rawArgs) {
    const source = rawArgs?.publicKey ? rawArgs.publicKey : rawArgs;
    const publicKey = { ...source };

    if (publicKey.challenge) {
        publicKey.challenge = base64UrlToUint8Array(publicKey.challenge);
    }

    if (Array.isArray(publicKey.allowCredentials)) {
        if (publicKey.allowCredentials.length === 0) {
            delete publicKey.allowCredentials;
        } else {
            publicKey.allowCredentials = publicKey.allowCredentials.map((cred) => ({
                ...cred,
                id: base64UrlToUint8Array(cred.id),
            }));
        }
    }

    return publicKey;
}

/**
 * Extract the first readable validation or server message from the 4-key AJAX response.
 *
 * @param {Object|null} data
 * @param {string} fallback
 * @returns {string}
 */
function extractErrorMessage(data, fallback) {
    if (data?.message) {
        return String(data.message);
    }

    const errorBag = data?.data?.errors || data?.errors;
    if (errorBag && typeof errorBag === 'object') {
        const firstGroup = Object.values(errorBag)[0];
        if (Array.isArray(firstGroup) && firstGroup.length > 0) {
            return String(firstGroup[0]);
        }
    }

    return fallback;
}

/**
 * Authentication Modal Security Component
 * Handles passwordless WebAuthn passkey sign-in and the post-password
 * RFC 6238 TOTP / single-use backup code challenge inside `<x-modal type="auth" />`.
 *
 * @param {Object} [config={}]
 */
export default function authModalSecurity(config = {}) {
    return {
        // 1. State Properties Upfront
        passkeysEnabled: Boolean(config.passkeysEnabled ?? false),
        totpEnabled: Boolean(config.totpEnabled ?? false),
        isDemoMode: Boolean(config.isDemoMode ?? false),
        webAuthnSupported: false,
        isSigningInWithPasskey: false,
        isVerifyingMfa: false,
        mfaCode: '',
        mfaPromptMessage: '',
        i18n: {
            errorTitle: config.i18n?.errorTitle || 'Error',
            successTitle: config.i18n?.successTitle || 'Success!',
            passkeyUnsupported: config.i18n?.passkeyUnsupported || 'Your browser does not support WebAuthn passkeys in this context.',
            passkeyCancelled: config.i18n?.passkeyCancelled || 'Passkey sign-in was cancelled or timed out.',
            passkeySuccess: config.i18n?.passkeySuccess || 'Signed in with your passkey.',
            totpCodeRequired: config.i18n?.totpCodeRequired || 'Please enter the 6-digit code from your authenticator app or a backup code.',
            totpPromptDefault: config.i18n?.totpPromptDefault || 'Enter the 6-digit code from your authenticator app or a single-use backup code to finish signing in.',
        },

        // 2. Lifecycle Hook
        init() {
            this.webAuthnSupported = isWebAuthnSupported();
        },

        // 3. View & Event Transitions
        /**
         * Intercept `ajax-success` dispatched by the password login `<form x-data="ajaxForm">`.
         * Switches the auth modal to the MFA challenge step whenever the server returns
         * `data.mfa_required = true`.
         *
         * @param {Object|null} responsePayload
         */
        handleLoginSuccess(responsePayload) {
            if (!responsePayload?.data?.mfa_required) {
                return;
            }

            this.mfaCode = '';
            this.mfaPromptMessage = String(responsePayload.message || this.i18n.totpPromptDefault);
            this.$dispatch('open-auth', { view: 'mfa' });

            this.$nextTick(() => {
                const input = this.$el?.querySelector('#auth_mfa_code');
                if (input && typeof input.focus === 'function') {
                    input.focus();
                }
            });
        },

        backToLogin() {
            this.mfaCode = '';
            this.mfaPromptMessage = '';
            this.$dispatch('open-auth', { view: 'login' });
        },

        // 4. WebAuthn Passkey Sign-In
        async signInWithPasskey() {
            if (this.isSigningInWithPasskey || !this.passkeysEnabled || this.isDemoMode) {
                return;
            }

            if (!isWebAuthnSupported()) {
                window.Swal?.error?.(this.i18n.errorTitle, this.i18n.passkeyUnsupported);
                return;
            }

            const loginForm = this.$el?.querySelector('form[action="/login"]');
            const emailInput = loginForm?.querySelector('input[name="email"]');
            const rememberInput = loginForm?.querySelector('input[name="remember"]');
            const email = emailInput ? String(emailInput.value || '').trim() : '';
            const remember = Boolean(rememberInput?.checked);

            this.isSigningInWithPasskey = true;

            try {
                // Step 1: Request one-time authentication challenge from server
                const optionsRes = await window.Fetch.post(
                    '/login/passkey/options',
                    email ? { email } : {},
                    { loading: false, showError: false }
                );

                if (!optionsRes.ok || !optionsRes.data?.data) {
                    window.Swal?.error?.(
                        this.i18n.errorTitle,
                        extractErrorMessage(optionsRes.data, 'Unable to start passkey sign-in.')
                    );
                    return;
                }

                // Step 2: Run native browser assertion ceremony (no blocking Swal overlay)
                let assertion;
                try {
                    const publicKey = prepareRequestOptions(optionsRes.data.data);
                    assertion = await navigator.credentials.get({ publicKey });
                } catch (err) {
                    const isCancelled = err?.name === 'AbortError' || err?.name === 'NotAllowedError';
                    const message = isCancelled
                        ? this.i18n.passkeyCancelled
                        : (err?.message || 'Unable to verify passkey on this device.');
                    window.Swal?.error?.(this.i18n.errorTitle, message);
                    return;
                }

                if (!assertion || !assertion.response) {
                    window.Swal?.error?.(this.i18n.errorTitle, this.i18n.passkeyCancelled);
                    return;
                }

                const credentialId = arrayBufferToBase64Url(assertion.rawId) || String(assertion.id || '');

                // Step 3: Verify signed assertion server-side and authenticate session
                const verifyRes = await window.Fetch.post(
                    '/login/passkey/verify',
                    {
                        credential_id: credentialId,
                        client_data_json: arrayBufferToBase64Url(assertion.response.clientDataJSON),
                        authenticator_data: arrayBufferToBase64Url(assertion.response.authenticatorData),
                        signature: arrayBufferToBase64Url(assertion.response.signature),
                        remember,
                    },
                    { loading: false, showError: false }
                );

                if (!verifyRes.ok) {
                    window.Swal?.error?.(
                        this.i18n.errorTitle,
                        extractErrorMessage(verifyRes.data, 'Passkey sign-in verification failed.')
                    );
                    return;
                }

                if (window.Swal && typeof window.Swal.fire === 'function') {
                    await window.Swal.fire({
                        icon: 'success',
                        title: this.i18n.successTitle,
                        text: verifyRes.data?.message || this.i18n.passkeySuccess,
                        showConfirmButton: false,
                        timer: 1000,
                        ...window.Swal.themeConfig(),
                    });
                }

                window.location.href = verifyRes.data?.redirect || '/dashboard';
            } catch {
                window.Swal?.error?.(this.i18n.errorTitle, 'An unexpected network error occurred.');
            } finally {
                this.isSigningInWithPasskey = false;
            }
        },

        // 5. Post-Password TOTP / Backup Code Challenge Submission
        async verifyMfaChallenge() {
            if (this.isVerifyingMfa) {
                return;
            }

            const code = String(this.mfaCode || '').trim();
            if (!code) {
                window.Swal?.error?.(this.i18n.errorTitle, this.i18n.totpCodeRequired);
                return;
            }

            this.isVerifyingMfa = true;

            try {
                const { ok, data } = await window.Fetch.post(
                    '/login/mfa/verify',
                    { code },
                    { loading: false, showError: false }
                );

                if (!ok) {
                    window.Swal?.error?.(
                        this.i18n.errorTitle,
                        extractErrorMessage(data, 'Invalid or expired verification code.')
                    );
                    return;
                }

                this.mfaCode = '';

                if (window.Swal && typeof window.Swal.fire === 'function') {
                    await window.Swal.fire({
                        icon: 'success',
                        title: this.i18n.successTitle,
                        text: data?.message || 'Authenticated successfully.',
                        showConfirmButton: false,
                        timer: 1000,
                        ...window.Swal.themeConfig(),
                    });
                }

                window.location.href = data?.redirect || '/dashboard';
            } catch {
                window.Swal?.error?.(this.i18n.errorTitle, 'An unexpected network error occurred.');
            } finally {
                this.isVerifyingMfa = false;
            }
        },
    };
}