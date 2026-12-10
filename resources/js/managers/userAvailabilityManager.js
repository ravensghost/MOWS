// resources/js/managers/userAvailabilityManager.js

/**
 * Create a fresh default state object for the user availability (LOA / ELOA) modal.
 *
 * @returns {Object}
 */
function createDefaultLoaModalState() {
    return {
        isOpen: false,
        open: false,
        mode: 'edit',
        id: null,
        userId: null,
        userName: '',
        is_on_loa: '1',
        loa_return_date: '',
        reason: '',
        action: '',
        method: 'PUT',
    };
}

/**
 * User Availability & Activity Manager
 * Shared by the Command Centre and User Management hubs to filter accounts,
 * manage Leave of Absence (LOA / ELOA) dates, and dispatch check-in pings.
 */
export default function userAvailabilityManager() {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            loa: createDefaultLoaModalState(),
        },
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,
        isLoading: false,

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
            this.$watch('searchQuery', () => {
                this.performSearch();
            });
        },

        // 3. Search & Filtering (Fuse.js Integration)
        initSearch() {
            const selector = '[data-search-item], [data-loa-user-item]';
            if (window.Search && this.$el?.querySelector(selector)) {
                try {
                    this.searchHelperInstance = window.Search.create(
                        selector,
                        ['username', 'name', 'reason'],
                        { threshold: 0.35 }
                    );
                } catch (error) {
                    console.error('[UserAvailabilityManager] Search initialisation failed:', error);
                    this.searchHelperInstance = null;
                }
            }

            this.performSearch();
        },

        performSearch() {
            const query = this.searchQuery.trim();
            if (!query || !this.searchHelperInstance) {
                this.filteredIds = null;
                return;
            }

            const results = this.searchHelperInstance.search(query);
            this.filteredIds = Array.isArray(results) ? results.map(Number) : [];
        },

        isItemVisible(id) {
            if (!this.searchQuery.trim() || this.filteredIds === null) {
                return true;
            }

            return this.filteredIds.includes(Number(id));
        },

        // 4. Modal & Action Handlers (Using window.Modal & window.Fetch)
        openModal(userId, userName, isOnLoa = true, returnDate = '') {
            const endpoint = `/admin/users/${encodeURIComponent(userId)}/loa`;

            window.Modal.edit(
                this.modals.loa,
                {
                    ...createDefaultLoaModalState(),
                    id: userId,
                    userId,
                    userName: String(userName || ''),
                    is_on_loa: isOnLoa ? '1' : '0',
                    loa_return_date: returnDate || '',
                    reason: '',
                },
                () => endpoint
            );
        },

        closeModal() {
            window.Modal.close(this.modals.loa);
        },

        async quickClearLoa(userId, userName) {
            if (!window.Swal || this.isLoading) {
                return;
            }

            const result = await window.Swal.confirm(
                `Return ${userName} to Active Duty?`,
                'This will clear their Leave of Absence flag and restore their living personae to Active Duty.',
                'Yes, Return to Duty'
            );

            if (!result.isConfirmed) {
                return;
            }

            this.isLoading = true;

            try {
                const { ok, data } = await window.Fetch.put(
                    `/admin/users/${encodeURIComponent(userId)}/loa`,
                    {
                        is_on_loa: 0,
                        loa_return_date: null,
                        reason: 'Returned to Active Duty via Command Centre Hub',
                    },
                    {
                        loading: false,
                        showError: true,
                    }
                );

                if (ok) {
                    window.Swal.toast?.('success', data?.message || `${userName} returned to Active Duty.`);
                    await this.refreshDOM();
                } else {
                    window.Swal.error?.('Error', data?.message || 'Failed to update availability status.');
                }
            } catch (error) {
                console.error('[UserAvailabilityManager] Failed to clear LOA:', error);
            } finally {
                this.isLoading = false;
            }
        },

        async sendPlayerPing(userId, userName, context = 'inactivity') {
            if (!window.Swal?.fire || this.isLoading) {
                return;
            }

            const swalConfig = typeof window.Swal.themeConfig === 'function'
                ? window.Swal.themeConfig()
                : {};

            const { value: note, isConfirmed } = await window.Swal.fire({
                title: `Ping ${userName}`,
                input: 'text',
                inputLabel: 'Optional custom note to include in the check-in alert:',
                inputPlaceholder: 'e.g. Hope everything is well! Let us know when you are back.',
                showCancelButton: true,
                confirmButtonText: 'Send Check-In Ping',
                cancelButtonText: 'Cancel',
                ...swalConfig,
            });

            if (!isConfirmed) {
                return;
            }

            this.isLoading = true;

            try {
                const { ok, data } = await window.Fetch.post(
                    `/admin/users/${encodeURIComponent(userId)}/ping`,
                    {
                        context,
                        note: note || '',
                    },
                    {
                        loading: false,
                        showError: true,
                    }
                );

                if (ok) {
                    window.Swal.toast?.('success', data?.message || `Check-in alert sent to ${userName}.`);
                } else {
                    window.Swal.error?.('Error', data?.message || 'Failed to send check-in ping.');
                }
            } catch (error) {
                console.error('[UserAvailabilityManager] Failed to send player ping:', error);
            } finally {
                this.isLoading = false;
            }
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['availabilityHubContent', 'table-wrapper'],
                    () => {
                        this.closeModal();
                        this.$nextTick(() => this.initSearch());
                    },
                    false
                );
            } else {
                this.closeModal();
            }
        },
    };
}