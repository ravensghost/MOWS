// resources/js/managers/setupWizardManager.js

/**
 * First-Run Setup Wizard Manager
 * Handles Step 1 readiness gating, Step 2 .env pre-fill & mail diagnostics,
 * live skin CSS preview, and Step 3 fresh installation or Host Transfer / Re-Link verification.
 *
 * @param {Array<string>} availableSkins
 * @param {string} initialSkin
 * @param {boolean} requirementsPassed
 * @param {Object} envDefaults
 */
export default function setupWizardManager(
    availableSkins = [],
    initialSkin = 'default',
    requirementsPassed = true,
    envDefaults = {}
) {
    const defaults = envDefaults && typeof envDefaults === 'object' ? envDefaults : {};

    return {
        // 1. State Properties Upfront
        step: 1,
        isSubmitting: false,
        isTestingEmail: false,
        isRelinkMode: false,
        allRequirementsPassed: Boolean(requirementsPassed),
        hasExistingDbPassword: Boolean(defaults.has_db_password),
        hasExistingMailPassword: Boolean(defaults.has_mail_password),
        availableSkins: Array.isArray(availableSkins) && availableSkins.length > 0 ? availableSkins : ['default'],
        form: {
            app_name: defaults.app_name || 'MOWS Engine',
            app_url: defaults.app_url || window.location.origin || 'http://localhost',
            app_timezone: defaults.app_timezone || 'UTC',
            db_host: defaults.db_host || '127.0.0.1',
            db_port: String(defaults.db_port || '3306'),
            db_database: defaults.db_database || '',
            db_username: defaults.db_username || '',
            db_password: '',
            mail_mailer: defaults.mail_mailer || 'phpmail',
            mail_host: defaults.mail_host || '',
            mail_port: String(defaults.mail_port || '587'),
            mail_encryption: defaults.mail_encryption || 'tls',
            mail_username: defaults.mail_username || '',
            mail_password: '',
            mail_from_address: defaults.mail_from_address || '',
            mail_from_name: defaults.mail_from_name || defaults.app_name || 'MOWS Engine',
            test_email: '',
            skin_directory: initialSkin || 'default',
            default_locale: 'gb',
            minimum_joining_age: '13',
            rating_language_max: '2',
            rating_sex_max: '1',
            rating_violence_max: '2',
            ai_policy_rating: '0-0-0',
            admin_name: '',
            admin_email: '',
            password: '',
            password_confirmation: '',
        },

        // 2. Lifecycle & Data Initialisation
        initData() {
            this.allRequirementsPassed = Boolean(requirementsPassed);

            // Auto-detect browser IANA timezone if .env has no explicit non-UTC timezone
            if (!this.form.app_timezone || this.form.app_timezone === 'UTC') {
                try {
                    const detectedTz = Intl.DateTimeFormat().resolvedOptions().timeZone;
                    if (detectedTz) {
                        this.form.app_timezone = detectedTz;
                    }
                } catch {
                    // Retain UTC fallback if Intl is unavailable
                }
            }
        },

        // 3. Computed / Derived Helpers
        nextStep(targetStep) {
            this.step = targetStep;
        },

        get hasMatureLsv() {
            return Number(this.form.rating_language_max) >= 3
                || Number(this.form.rating_sex_max) >= 3
                || Number(this.form.rating_violence_max) >= 3;
        },

        syncMinimumAgeWithLsv() {
            if (this.hasMatureLsv && Number(this.form.minimum_joining_age) < 18) {
                this.form.minimum_joining_age = '18';
            }
        },
        
        previewSkin(skinDirectory) {
            const safeSkin = String(skinDirectory || 'default').replace(/[^A-Za-z0-9_-]/g, '');
            if (!safeSkin) {
                return;
            }

            const linkEl = document.getElementById('setup-skin-stylesheet')
                || document.querySelector('link[href*="/css/theme.css"]');

            if (linkEl) {
                linkEl.setAttribute('href', `/skins/${encodeURIComponent(safeSkin)}/css/theme.css?preview=${Date.now()}`);
            }
        },

        async postJson(url, payload, loadingTitle, loadingHtml) {
            if (window.Fetch && typeof window.Fetch.post === 'function') {
                return window.Fetch.post(url, payload, {
                    loading: true,
                    loadingTitle,
                    loadingHtml,
                    showError: false,
                });
            }

            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                },
                body: JSON.stringify(payload),
            });

            const data = await res.json().catch(() => ({}));
            return { ok: res.ok, data };
        },

        // 4. Async Actions & Server Mutations
        async sendTestEmail() {
            if (this.isTestingEmail) {
                return;
            }

            if (!this.form.test_email || !this.form.test_email.trim()) {
                window.Swal?.error?.('Missing Recipient', 'Please enter a diagnostic test email address first.');
                return;
            }

            this.isTestingEmail = true;

            try {
                const { ok, data } = await this.postJson(
                    '/setup/test-email',
                    {
                        test_email: this.form.test_email.trim(),
                        mail_mailer: this.form.mail_mailer,
                        mail_host: this.form.mail_host,
                        mail_port: this.form.mail_port,
                        mail_encryption: this.form.mail_encryption,
                        mail_username: this.form.mail_username,
                        mail_password: this.form.mail_password,
                        mail_from_address: this.form.mail_from_address,
                        mail_from_name: this.form.mail_from_name,
                    },
                    'Sending Test Email...',
                    'Verifying outbound mail transport configuration...'
                );

                if (ok && data?.status === 'success') {
                    window.Swal?.toast?.('success', data.message || 'Diagnostic test email dispatched.');
                } else {
                    window.Swal?.error?.('Test Email Failed', data?.message || 'Unable to send diagnostic test email.');
                }
            } catch (error) {
                window.Swal?.error?.('Test Email Failed', error?.message || 'Unable to send diagnostic test email.');
            } finally {
                this.isTestingEmail = false;
            }
        },

        async submitDatabase() {
            if (this.isSubmitting) {
                return;
            }

            this.isSubmitting = true;

            try {
                const payload = {
                    app_name: this.form.app_name,
                    app_url: this.form.app_url,
                    app_timezone: this.form.app_timezone,
                    db_host: this.form.db_host,
                    db_port: this.form.db_port,
                    db_database: this.form.db_database,
                    db_username: this.form.db_username,
                    db_password: this.form.db_password,
                    mail_mailer: this.form.mail_mailer,
                    mail_host: this.form.mail_host,
                    mail_port: this.form.mail_port,
                    mail_encryption: this.form.mail_encryption,
                    mail_username: this.form.mail_username,
                    mail_password: this.form.mail_password,
                    mail_from_address: this.form.mail_from_address,
                    mail_from_name: this.form.mail_from_name,
                };

                const { ok, data } = await this.postJson(
                    '/setup/database',
                    payload,
                    'Configuring Database...',
                    'Testing connection, writing .env, and applying schema migrations...'
                );

                if (ok && data?.status === 'success') {
                    this.isRelinkMode = Boolean(data?.data?.relink_mode);
                    window.Swal?.toast?.('success', data.message || 'Database ready.');
                    this.step = 3;
                } else {
                    window.Swal?.error?.('Database Setup Failed', data?.message || 'Unable to configure database.');
                }
            } catch (error) {
                window.Swal?.error?.('Database Setup Failed', error?.message || 'Unable to configure database.');
            } finally {
                this.isSubmitting = false;
            }
        },

        async completeSetup() {
            if (this.isSubmitting) {
                return;
            }

            this.isSubmitting = true;

            try {
                const payload = this.isRelinkMode
                    ? {
                        admin_email: this.form.admin_email,
                        password: this.form.password,
                    }
                    : {
                        skin_directory: this.form.skin_directory,
                        default_locale: this.form.default_locale,
                        minimum_joining_age: Number(this.form.minimum_joining_age || 13),
                        rating_language_max: Number(this.form.rating_language_max ?? 2),
                        rating_sex_max: Number(this.form.rating_sex_max ?? 1),
                        rating_violence_max: Number(this.form.rating_violence_max ?? 2),
                        ai_policy_rating: this.form.ai_policy_rating || '0-0-0',
                        admin_name: this.form.admin_name,
                        admin_email: this.form.admin_email,
                        password: this.form.password,
                        password_confirmation: this.form.password_confirmation,
                    };

                const { ok, data } = await this.postJson(
                    '/setup/complete',
                    payload,
                    this.isRelinkMode ? 'Verifying Webmaster...' : 'Finalising Installation...',
                    this.isRelinkMode
                        ? 'Validating existing Webmaster credentials and locking installation...'
                        : 'Creating Webmaster account, seeding defaults, and activating skin...'
                );

                if (ok && data?.status === 'success') {
                    window.Swal?.toast?.('success', data.message || 'Installation complete.');
                    window.location.href = data.redirect || '/dashboard';
                } else {
                    window.Swal?.error?.('Installation Failed', data?.message || 'Failed to complete installation.');
                }
            } catch (error) {
                window.Swal?.error?.('Installation Failed', error?.message || 'Failed to complete installation.');
            } finally {
                this.isSubmitting = false;
            }
        },

        // 5. Event Listeners & Cleanup Hooks
        refreshDOM() {
            this.initData();
        },
    };
}