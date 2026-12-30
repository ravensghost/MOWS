// resources/js/managers/featurePackManager.js

/**
 * Feature Packs & Package Installer Manager
 * Handles ZIP installation modal, search filtering, enable/disable toggles,
 * non-destructive uninstall, and password-confirmed Purge Data.
 */
export default function featurePackManager() {
    return {
        // 1. State Properties Upfront
        modals: {
            install: { isOpen: false },
            purge: {
                isOpen: false,
                pack_slug: '',
                pack_title: '',
                password: '',
                action: '',
                method: 'POST',
            },
        },
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
        },

        // 3. Search & Filtering
        initSearch() {
            const selector = '[data-search-item]';
            if (window.Search && this.$el?.querySelector(selector)) {
                window.Search.bind(this, selector, ['title', 'slug'], { threshold: 0.35 });
            }
        },

        isItemVisible(slug) {
            if (!this.searchQuery.trim() || this.filteredIds === null) {
                return true;
            }

            return this.filteredIds.includes(String(slug));
        },

        // 4. Modal & Action Handlers
        openInstallModal() {
            this.modals.install.isOpen = true;
        },

        openPurgeModal(packSlug, packTitle) {
            this.modals.purge.pack_slug = packSlug;
            this.modals.purge.pack_title = packTitle;
            this.modals.purge.password = '';
            this.modals.purge.action = `/admin/feature-packs/${encodeURIComponent(packSlug)}/purge`;
            this.modals.purge.isOpen = true;
        },

        closeModal(target = null) {
            if (target && this.modals[target]) {
                this.modals[target].isOpen = false;
                return;
            }

            this.modals.install.isOpen = false;
            this.modals.purge.isOpen = false;
        },

        async togglePack(packSlug, enable) {
            const { ok, data } = await window.Fetch.post(
                `/admin/feature-packs/${encodeURIComponent(packSlug)}/toggle`,
                { is_enabled: enable ? 1 : 0 },
                { loading: false, showError: true }
            );

            if (ok) {
                window.Swal?.toast?.('success', data?.message || 'Feature Pack updated.');
                await this.refreshDOM();
            }
        },

        async uninstallPack(packSlug, packTitle) {
            const confirmResult = await window.Swal.confirm(
                `Uninstall ${packTitle}?`,
                'Removes pack files non-destructively whilst preserving database tables and permissions.',
                'Uninstall'
            );

            if (!confirmResult.isConfirmed) {
                return;
            }

            const { ok, data } = await window.Fetch.delete(
                `/admin/feature-packs/${encodeURIComponent(packSlug)}`,
                {},
                { loading: false, showError: true }
            );

            if (ok) {
                window.Swal?.toast?.('success', data?.message || 'Feature Pack uninstalled.');
                await this.refreshDOM();
            }
        },

        // 5. DOM Refresh Handler
        async refreshDOM() {
            this.closeModal();
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['featurePacksContent'],
                    () => {
                        this.$nextTick(() => this.initSearch());
                    },
                    false
                );
            }
        },
    };
}