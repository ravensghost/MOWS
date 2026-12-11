// resources/js/managers/setupWizardManager.js

export default function setupWizardManager(
    availableSkins = [],
    initialSkin = 'default',
    requirementsPassed = true
) {
    return {
        // 1. State Properties Upfront
        step: 1,
        isSubmitting: false,
        allRequirementsPassed: Boolean(requirementsPassed),
        availableSkins: Array.isArray(availableSkins) && availableSkins.length > 0 ? availableSkins : ['default'],
        form: {
            app_name: 'MOWS Engine',
            app_url: window.location.origin || 'http://localhost',
            db_host: '127.0.0.1',
            db_port: '3306',
            db_database: '',
            db_username: '',
            db_password: '',
            skin_directory: initialSkin || 'default',
            admin_name: '',
            admin_email: '',
            password: '',
            password_confirmation: '',
        },

        // 2. Lifecycle & Data Initialisation
        initData() {
            this.allRequirementsPassed = Boolean(requirementsPassed);
        },

        // 3. Computed / Derived Helpers
        nextStep(targetStep) {
            this.step = targetStep;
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
        async submitDatabase() {
            if (this.isSubmitting) {
                return;
            }

            this.isSubmitting = true;

            try {
                const payload = {
                    app_name: this.form.app_name,
                    app_url: this.form.app_url,
                    db_host: this.form.db_host,
                    db_port: this.form.db_port,
                    db_database: this.form.db_database,
                    db_username: this.form.db_username,
                    db_password: this.form.db_password,
                };

                const { ok, data } = await this.postJson(
                    '/setup/database',
                    payload,
                    'Configuring Database...',
                    'Testing connection, running migrations, and seeding baseline data...'
                );

                if (ok && data?.status === 'success') {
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
                const payload = {
                    skin_directory: this.form.skin_directory,
                    admin_name: this.form.admin_name,
                    admin_email: this.form.admin_email,
                    password: this.form.password,
                    password_confirmation: this.form.password_confirmation,
                };

                const { ok, data } = await this.postJson(
                    '/setup/complete',
                    payload,
                    'Finalising Installation...',
                    'Creating Webmaster account and activating default skin...'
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