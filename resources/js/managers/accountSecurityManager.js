// resources/js/managers/accountSecurityManager.js

/**
 * Check whether the current browser context supports the native WebAuthn API.
 * (WebAuthn requires HTTPS or localhost / .test secure contexts.)
 *
 * @returns {boolean}
 */
export function isWebAuthnSupported() {
    return (
        typeof window !== 'undefined'
        && window.isSecureContext !== false
        && typeof window.PublicKeyCredential === 'function'
        && Boolean(navigator?.credentials?.create)
        && Boolean(navigator?.credentials?.get)
    );
}

/**
 * Decode a base64url (or standard base64) string into a Uint8Array for WebAuthn APIs.
 *
 * @param {string} base64Url
 * @returns {Uint8Array}
 */
export function base64UrlToUint8Array(base64Url) {
    const clean = String(base64Url || '').trim();
    if (!clean) {
        return new Uint8Array(0);
    }

    const base64 = clean.replace(/-/g, '+').replace(/_/g, '/');
    const padLength = (4 - (base64.length % 4)) % 4;
    const padded = base64 + '='.repeat(padLength);
    const binary = window.atob(padded);
    const bytes = new Uint8Array(binary.length);

    for (let i = 0; i < binary.length; i += 1) {
        bytes[i] = binary.charCodeAt(i);
    }

    return bytes;
}

/**
 * Encode an ArrayBuffer or TypedArray view into an unpadded base64url string.
 *
 * @param {ArrayBuffer|ArrayBufferView|null} buffer
 * @returns {string}
 */
export function arrayBufferToBase64Url(buffer) {
    if (!buffer) {
        return '';
    }

    const bytes = buffer instanceof ArrayBuffer
        ? new Uint8Array(buffer)
        : new Uint8Array(buffer.buffer, buffer.byteOffset, buffer.byteLength);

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
 * Convert JSON-serialised `lbuchs/webauthn` create arguments into native
 * `PublicKeyCredentialCreationOptions` with Uint8Array binary fields.
 *
 * @param {Object} rawArgs
 * @returns {Object}
 */
function prepareCreationOptions(rawArgs) {
    const source = rawArgs?.publicKey ? rawArgs.publicKey : rawArgs;
    const publicKey = { ...source };

    if (publicKey.challenge) {
        publicKey.challenge = base64UrlToUint8Array(publicKey.challenge);
    }

    if (publicKey.user && publicKey.user.id) {
        publicKey.user = {
            ...publicKey.user,
            id: base64UrlToUint8Array(publicKey.user.id),
        };
    }

    if (Array.isArray(publicKey.excludeCredentials)) {
        publicKey.excludeCredentials = publicKey.excludeCredentials.map((cred) => ({
            ...cred,
            id: base64UrlToUint8Array(cred.id),
        }));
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
 * Create default state objects for all security modals.
 */
function createDefaultModals() {
    return {
        passkey: {
            isOpen: false,
            open: false,
            mode: 'create',
            id: '',
            action: '/profile/passkeys/register/verify',
            method: 'POST',
            passkey_label: '',
        },
        totpSetup: {
            isOpen: false,
            open: false,
            mode: 'create',
            id: '',
            action: '/profile/mfa/totp/confirm',
            method: 'POST',
            secret: '',
            otpauth_uri: '',
            qr_svg: '',
            code: '',
        },
        backupCodes: {
            isOpen: false,
            open: false,
            mode: 'edit',
            id: '',
            codes: [],
            acknowledged: false,
        },
        passwordConfirm: {
            isOpen: false,
            open: false,
            mode: 'edit',
            id: '',
            intent: '', // 'regenerate_backup_codes' | 'disable_totp'
            title: '',
            description: '',
            confirmLabel: '',
            current_password: '',
        },
    };
}

/**
 * Account Security Manager (WebAuthn Passkeys & RFC 6238 TOTP MFA)
 * Powers the Dashboard `user_profile` security panel with zero external npm dependencies.
 *
 * @param {Object} [config={}]
 */
export default function accountSecurityManager(config = {}) {
    return {
        // 1. State Properties Upfront (Unified Modals Contract)
        modals: createDefaultModals(),
        passkeys: Array.isArray(config.passkeys) ? [...config.passkeys] : [],
        passkeysEnabled: Boolean(config.passkeysEnabled ?? false),
        totpEnabled: Boolean(config.totpEnabled ?? false),
        totpConfigured: Boolean(config.totpConfigured ?? false),
        remainingBackupCodes: Number(config.remainingBackupCodes ?? 0),
        mfaRequired: Boolean(config.mfaRequired ?? false),
        isDemoMode: Boolean(config.isDemoMode ?? false),
        webAuthnSupported: false,
        isLoading: false,
        isRegisteringPasskey: false,
        isSubmitting: false,
        i18n: {
            errorTitle: config.i18n?.errorTitle || 'Error',
            passkeyUnsupported: config.i18n?.passkeyUnsupported || 'Your browser does not support WebAuthn passkeys in this context.',
            passkeyLabelRequired: config.i18n?.passkeyLabelRequired || 'Please enter a name for this passkey.',
            passkeyCancelled: config.i18n?.passkeyCancelled || 'Passkey registration was cancelled or timed out.',
            passkeyRegistered: config.i18n?.passkeyRegistered || 'Passkey registered successfully.',
            passkeyDeleteTitle: config.i18n?.passkeyDeleteTitle || 'Remove Passkey?',
            passkeyDeleteWarning: config.i18n?.passkeyDeleteWarning || 'You will no longer be able to sign in with this passkey.',
            passkeyDeleteConfirm: config.i18n?.passkeyDeleteConfirm || 'Remove',
            passkeyDeleted: config.i18n?.passkeyDeleted || 'Passkey removed from your account.',
            secretCopied: config.i18n?.secretCopied || 'Authenticator secret copied to clipboard.',
            backupCodesCopied: config.i18n?.backupCodesCopied || 'Backup codes copied to clipboard.',
            regenerateTitle: config.i18n?.regenerateTitle || 'Regenerate Backup Codes',
            regenerateDesc: config.i18n?.regenerateDesc || 'Enter your current password to replace all existing single-use backup codes with 8 fresh codes.',
            regenerateBtn: config.i18n?.regenerateBtn || 'Regenerate Codes',
            disableTotpTitle: config.i18n?.disableTotpTitle || 'Disable Authenticator App MFA',
            disableTotpDesc: config.i18n?.disableTotpDesc || 'Enter your current password to disable TOTP MFA and delete all stored backup codes.',
            disableTotpBtn: config.i18n?.disableTotpBtn || 'Disable MFA',
            passwordRequired: config.i18n?.passwordRequired || 'Please enter your current password.',
            totpCodeRequired: config.i18n?.totpCodeRequired || 'Please enter the 6-digit code from your authenticator app.',
        },

        // 2. Lifecycle Hook
        init() {
            this.webAuthnSupported = isWebAuthnSupported();
        },

        // 3. Derived Helpers & Formatting
        get hasAnyMfaConfigured() {
            return this.totpConfigured || this.passkeys.length > 0;
        },

        formatTimestamp(isoString) {
            if (!isoString) {
                return '';
            }

            const date = new Date(isoString);
            if (Number.isNaN(date.getTime())) {
                return String(isoString);
            }

            return date.toLocaleString('en-GB', {
                day: '2-digit',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
            });
        },

        copySecret() {
            const secret = this.modals.totpSetup.secret;
            if (secret && typeof window.copyToClipboard === 'function') {
                window.copyToClipboard(secret, this.i18n.secretCopied);
            }
        },

        copyBackupCodes() {
            const codes = this.modals.backupCodes.codes || [];
            if (codes.length > 0 && typeof window.copyToClipboard === 'function') {
                window.copyToClipboard(codes.join('\n'), this.i18n.backupCodesCopied);
            }
        },

        downloadBackupCodes() {
            const codes = this.modals.backupCodes.codes || [];
            if (codes.length === 0) {
                return;
            }

            const siteTitle = String(document.title || 'MOWS Engine').split(' - ').pop().trim();
            const content = [
                `${siteTitle} — Single-Use MFA Backup Codes`,
                `Generated: ${new Date().toISOString()}`,
                '',
                'Keep these codes in a safe place. Each code can only be used once.',
                '',
                ...codes,
                '',
            ].join('\n');

            const blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const anchor = document.createElement('a');
            anchor.href = url;
            anchor.download = 'mfa-backup-codes.txt';
            document.body.appendChild(anchor);
            anchor.click();
            document.body.removeChild(anchor);
            URL.revokeObjectURL(url);
        },

        // 4. Modal & Action Handlers (Using window.Modal, window.Fetch & window.Swal)
        openPasskeyModal() {
            if (!this.passkeysEnabled || this.isDemoMode) {
                return;
            }

            if (!this.webAuthnSupported) {
                window.Swal?.error?.(this.i18n.errorTitle, this.i18n.passkeyUnsupported);
                return;
            }

            window.Modal.create(
                this.modals.passkey,
                { passkey_label: '' },
                '/profile/passkeys/register/verify'
            );
        },

        closeModal(target = null) {
            if (target === 'passwordConfirm') {
                this.modals.passwordConfirm.current_password = '';
                this.modals.passwordConfirm.intent = '';
            }

            if (target === 'totpSetup') {
                this.modals.totpSetup.secret = '';
                this.modals.totpSetup.otpauth_uri = '';
                this.modals.totpSetup.qr_svg = '';
                this.modals.totpSetup.code = '';
            }

            if (target === 'backupCodes') {
                this.modals.backupCodes.codes = [];
                this.modals.backupCodes.acknowledged = false;
            }

            window.Modal.close(this.modals, target);
        },

        async registerPasskey() {
            if (this.isRegisteringPasskey) {
                return;
            }

            const label = String(this.modals.passkey.passkey_label || '').trim();
            if (!label) {
                window.Swal?.error?.(this.i18n.errorTitle, this.i18n.passkeyLabelRequired);
                return;
            }

            if (!isWebAuthnSupported()) {
                window.Swal?.error?.(this.i18n.errorTitle, this.i18n.passkeyUnsupported);
                return;
            }

            this.isRegisteringPasskey = true;

            try {
                // Step 1: Request one-time registration challenge from server
                const optionsRes = await window.Fetch.post(
                    '/profile/passkeys/register/options',
                    {},
                    { loading: false, showError: false }
                );

                if (!optionsRes.ok || !optionsRes.data?.data) {
                    window.Swal?.error?.(
                        this.i18n.errorTitle,
                        extractErrorMessage(optionsRes.data, 'Unable to start passkey registration.')
                    );
                    return;
                }

                // Step 2: Invoke native browser WebAuthn ceremony (no blocking Swal overlay)
                let credential;
                try {
                    const publicKey = prepareCreationOptions(optionsRes.data.data);
                    credential = await navigator.credentials.create({ publicKey });
                } catch (err) {
                    const isCancelled = err?.name === 'AbortError' || err?.name === 'NotAllowedError';
                    const message = isCancelled
                        ? this.i18n.passkeyCancelled
                        : (err?.message || 'Unable to create passkey on this device.');
                    window.Swal?.error?.(this.i18n.errorTitle, message);
                    return;
                }

                if (!credential || !credential.response) {
                    window.Swal?.error?.(this.i18n.errorTitle, this.i18n.passkeyCancelled);
                    return;
                }

                const transports = typeof credential.response.getTransports === 'function'
                    ? credential.response.getTransports()
                    : [];

                // Step 3: Verify attestation server-side and persist the credential
                const verifyRes = await window.Fetch.post(
                    '/profile/passkeys/register/verify',
                    {
                        passkey_label: label,
                        client_data_json: arrayBufferToBase64Url(credential.response.clientDataJSON),
                        attestation_object: arrayBufferToBase64Url(credential.response.attestationObject),
                        transports,
                    },
                    { loading: false, showError: false }
                );

                if (!verifyRes.ok) {
                    window.Swal?.error?.(
                        this.i18n.errorTitle,
                        extractErrorMessage(verifyRes.data, 'Passkey verification failed.')
                    );
                    return;
                }

                const savedPasskey = verifyRes.data?.data?.passkey;
                if (savedPasskey) {
                    this.passkeys.unshift(savedPasskey);
                }

                this.closeModal('passkey');
                window.Swal?.toast?.('success', verifyRes.data?.message || this.i18n.passkeyRegistered);
                await this.refreshDOM();
            } catch {
                window.Swal?.error?.(this.i18n.errorTitle, 'An unexpected network error occurred.');
            } finally {
                this.isRegisteringPasskey = false;
            }
        },

        async deletePasskey(passkeyId, passkeyLabel) {
            if (!window.Swal || this.isSubmitting) {
                return;
            }

            const confirmResult = await window.Swal.confirm(
                this.i18n.passkeyDeleteTitle,
                `${this.i18n.passkeyDeleteWarning} (${passkeyLabel || 'Passkey'})`,
                this.i18n.passkeyDeleteConfirm
            );

            if (!confirmResult.isConfirmed) {
                return;
            }

            this.isSubmitting = true;

            try {
                const { ok, data } = await window.Fetch.delete(
                    `/profile/passkeys/${encodeURIComponent(passkeyId)}`,
                    {},
                    { loading: false, showError: false }
                );

                if (!ok) {
                    window.Swal.error(
                        this.i18n.errorTitle,
                        extractErrorMessage(data, 'Unable to remove passkey.')
                    );
                    return;
                }

                this.passkeys = this.passkeys.filter((item) => Number(item.id) !== Number(passkeyId));
                window.Swal.toast?.('success', data?.message || this.i18n.passkeyDeleted);
                await this.refreshDOM();
            } catch {
                window.Swal.error(this.i18n.errorTitle, 'An unexpected network error occurred.');
            } finally {
                this.isSubmitting = false;
            }
        },

        async startTotpSetup() {
            if (!this.totpEnabled || this.isDemoMode || this.isSubmitting) {
                return;
            }

            this.isSubmitting = true;

            try {
                const { ok, data } = await window.Fetch.post(
                    '/profile/mfa/totp/setup',
                    {},
                    { loading: false, showError: false }
                );

                if (!ok || !data?.data) {
                    window.Swal?.error?.(
                        this.i18n.errorTitle,
                        extractErrorMessage(data, 'Unable to start authenticator app setup.')
                    );
                    return;
                }

                window.Modal.create(
                    this.modals.totpSetup,
                    {
                        secret: String(data.data.secret || ''),
                        otpauth_uri: String(data.data.otpauth_uri || ''),
                        qr_svg: String(data.data.qr_svg || ''),
                        code: '',
                    },
                    '/profile/mfa/totp/confirm'
                );
            } catch {
                window.Swal?.error?.(this.i18n.errorTitle, 'An unexpected network error occurred.');
            } finally {
                this.isSubmitting = false;
            }
        },

        async confirmTotpSetup() {
            if (this.isSubmitting) {
                return;
            }

            const code = String(this.modals.totpSetup.code || '').trim();
            if (!code) {
                window.Swal?.error?.(this.i18n.errorTitle, this.i18n.totpCodeRequired);
                return;
            }

            this.isSubmitting = true;

            try {
                const { ok, data } = await window.Fetch.post(
                    '/profile/mfa/totp/confirm',
                    { code },
                    { loading: false, showError: false }
                );

                if (!ok) {
                    window.Swal?.error?.(
                        this.i18n.errorTitle,
                        extractErrorMessage(data, 'Invalid verification code.')
                    );
                    return;
                }

                const backupCodes = Array.isArray(data?.data?.backup_codes)
                    ? data.data.backup_codes
                    : [];

                this.totpConfigured = true;
                this.remainingBackupCodes = Number(data?.data?.remaining_backup_codes ?? backupCodes.length);

                this.closeModal('totpSetup');
                window.Swal?.toast?.('success', data?.message || 'Authenticator app MFA enabled.');

                if (backupCodes.length > 0) {
                    window.Modal.open(this.modals.backupCodes, 'edit', {
                        codes: backupCodes,
                        acknowledged: false,
                    });
                }

                await this.refreshDOM();
            } catch {
                window.Swal?.error?.(this.i18n.errorTitle, 'An unexpected network error occurred.');
            } finally {
                this.isSubmitting = false;
            }
        },

        openPasswordConfirmModal(intent) {
            const isDisable = intent === 'disable_totp';

            window.Modal.open(this.modals.passwordConfirm, 'edit', {
                intent,
                title: isDisable ? this.i18n.disableTotpTitle : this.i18n.regenerateTitle,
                description: isDisable ? this.i18n.disableTotpDesc : this.i18n.regenerateDesc,
                confirmLabel: isDisable ? this.i18n.disableTotpBtn : this.i18n.regenerateBtn,
                current_password: '',
            });
        },

        async submitPasswordConfirmedAction() {
            if (this.isSubmitting) {
                return;
            }

            const intent = this.modals.passwordConfirm.intent;
            const currentPassword = String(this.modals.passwordConfirm.current_password || '');

            if (!currentPassword) {
                window.Swal?.error?.(this.i18n.errorTitle, this.i18n.passwordRequired);
                return;
            }

            this.isSubmitting = true;

            try {
                const isDisable = intent === 'disable_totp';
                const { ok, data } = isDisable
                    ? await window.Fetch.delete(
                        '/profile/mfa/totp',
                        { current_password: currentPassword },
                        { loading: false, showError: false }
                    )
                    : await window.Fetch.post(
                        '/profile/mfa/totp/backup-codes',
                        { current_password: currentPassword },
                        { loading: false, showError: false }
                    );

                this.modals.passwordConfirm.current_password = '';

                if (!ok) {
                    window.Swal?.error?.(
                        this.i18n.errorTitle,
                        extractErrorMessage(data, 'Password confirmation failed.')
                    );
                    return;
                }

                this.closeModal('passwordConfirm');

                if (isDisable) {
                    this.totpConfigured = false;
                    this.remainingBackupCodes = 0;
                    window.Swal?.toast?.('success', data?.message || 'Authenticator app MFA disabled.');
                } else {
                    const backupCodes = Array.isArray(data?.data?.backup_codes)
                        ? data.data.backup_codes
                        : [];
                    this.remainingBackupCodes = Number(data?.data?.remaining_backup_codes ?? backupCodes.length);
                    window.Swal?.toast?.('success', data?.message || 'New backup codes generated.');

                    if (backupCodes.length > 0) {
                        window.Modal.open(this.modals.backupCodes, 'edit', {
                            codes: backupCodes,
                            acknowledged: false,
                        });
                    }
                }

                await this.refreshDOM();
            } catch {
                this.modals.passwordConfirm.current_password = '';
                window.Swal?.error?.(this.i18n.errorTitle, 'An unexpected network error occurred.');
            } finally {
                this.isSubmitting = false;
            }
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (typeof window.updateDOM === 'function' && this.$refs?.accountSecurityContent) {
                await window.updateDOM(
                    this.$refs,
                    ['accountSecurityContent'],
                    () => { },
                    false
                );
            }
        },
    };
}