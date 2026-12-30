// resources/js/managers/assetManager.js

/**
 * Create a fresh default state object for the Upload Asset modal.
 *
 * @returns {Object}
 */
function createDefaultUploadState() {
    return {
        isOpen: false,
        open: false,
        mode: 'create',
        id: '',
        action: '/admin/assets',
        method: 'POST',
    };
}

/**
 * Asset Manager Component
 * Handles loading, searching, copying URLs, uploading, and deleting general media assets.
 */
export default function assetManager() {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            upload: createDefaultUploadState(),
        },
        images: [],
        isLoading: false,
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,
        orphanTool: {
            isScanning: false,
            isPruning: false,
            scanned: false,
            orphanCount: 0,
            skippedRecentCount: 0,
            reclaimableBytes: 0,
        },
        webpTool: {
            isScanning: false,
            isConverting: false,
            scanned: false,
            webpSupported: true,
            keepOriginals: true,
            totalCandidates: 0,
            estimatedSavingsBytes: 0,
            convertedTotal: 0,
            savedBytesTotal: 0,
        },

        // 2. Lifecycle Hook
        init() {
            this.loadImages();
            this.initSearch();
        },

        // 3. Search & Filtering (Fuse.js Integration)
        initSearch() {
            const selector = '[data-search-item], [data-asset-item]';
            if (!window.Search || !this.$el?.querySelector(selector)) {
                return;
            }

            const keys = ['name', 'filename', 'url'];

            if (typeof window.Search.bind === 'function') {
                window.Search.bind(this, selector, keys, { threshold: 0.35 });
                return;
            }

            try {
                this.searchHelperInstance = window.Search.create(selector, keys, { threshold: 0.35 });
            } catch {
                this.searchHelperInstance = null;
            }

            if (!this._searchWatcherBound) {
                this._searchWatcherBound = true;
                this.$watch('searchQuery', (val) => {
                    if (!val.trim() || !this.searchHelperInstance) {
                        this.filteredIds = null;
                        return;
                    }
                    const results = this.searchHelperInstance.search(val.trim());
                    this.filteredIds = results ? results.map((res) => String(res.id ?? res)) : [];
                });
            }
        },

        isItemVisible(idOrName) {
            const q = this.searchQuery.trim().toLowerCase();
            if (!q) {
                return true;
            }

            if (this.filteredIds !== null) {
                return this.filteredIds.includes(String(idOrName));
            }

            return String(idOrName || '').toLowerCase().includes(q);
        },

        async loadImages() {
            this.isLoading = true;
            try {
                const { ok, data } = await window.Fetch.get('/admin/assets', {
                    loading: false,
                    showError: false,
                });
                if (ok && data) {
                    this.images = data.images || data.data || [];
                } else {
                    this.images = [];
                }
            } catch {
                this.images = [];
            } finally {
                this.isLoading = false;
            }
        },

        copyUrl(url) {
            if (typeof window.copyToClipboard === 'function') {
                window.copyToClipboard(url, 'Asset URL copied to clipboard!');
            }
        },

        // 4. Modal & Action Handlers (Using window.Modal & window.Fetch)
        openUploadModal() {
            window.Modal.create(this.modals.upload, createDefaultUploadState(), '/admin/assets');
        },

        closeUploadModal() {
            window.Modal.close(this.modals.upload);
            this.loadImages();
        },

        async deleteImage(filename) {
            const confirmResult = await window.Swal.confirm(
                'Delete Asset?',
                `Are you sure you want to delete ${filename}?`,
                'Delete'
            );

            if (!confirmResult.isConfirmed) {
                return;
            }

            try {
                const { ok, data } = await window.Fetch.delete('/admin/assets', { filename }, {
                    loading: false,
                    showError: true,
                });

                if (ok) {
                    await this.refreshDOM();
                    if (window.Swal && typeof window.Swal.toast === 'function') {
                        window.Swal.toast('success', data?.message || 'Asset deleted successfully.');
                    }
                } else {
                    window.Swal.error('Error', data?.message || 'Failed to delete asset.');
                }
            } catch {
                // Network errors handled by window.Fetch
            }
        },

        async scanOrphans() {
            if (this.orphanTool.isScanning) {
                return;
            }
            this.orphanTool.isScanning = true;

            try {
                const { ok, data } = await window.Fetch.get('/admin/assets/orphans/scan', {
                    loading: false,
                    showError: true,
                });

                if (ok && data?.data) {
                    this.orphanTool.scanned = true;
                    this.orphanTool.orphanCount = Number(data.data.orphan_count || 0);
                    this.orphanTool.skippedRecentCount = Number(data.data.skipped_recent_count || 0);
                    this.orphanTool.reclaimableBytes = Number(data.data.reclaimable_bytes || 0);
                }
            } finally {
                this.orphanTool.isScanning = false;
            }
        },

        async pruneOrphans() {
            if (this.orphanTool.isPruning || this.orphanTool.orphanCount <= 0) {
                return;
            }

            const confirmResult = await window.Swal.confirm(
                'Prune Orphaned Media?',
                `Permanently delete ${this.orphanTool.orphanCount} orphaned file(s)? Files uploaded in the last 24 hours remain protected.`,
                'Prune Files'
            );

            if (!confirmResult.isConfirmed) {
                return;
            }

            this.orphanTool.isPruning = true;

            try {
                const { ok, data } = await window.Fetch.post('/admin/assets/orphans/prune', {}, {
                    loading: false,
                    showError: true,
                });

                if (ok) {
                    window.Swal?.toast?.('success', data?.message || 'Orphaned media pruned successfully.');
                    await this.scanOrphans();
                    await this.loadImages();
                }
            } finally {
                this.orphanTool.isPruning = false;
            }
        },

        async scanLegacyWebp() {
            if (this.webpTool.isScanning) {
                return;
            }
            this.webpTool.isScanning = true;

            try {
                const { ok, data } = await window.Fetch.get('/admin/assets/webp/scan', {
                    loading: false,
                    showError: true,
                });

                if (ok && data?.data) {
                    this.webpTool.scanned = true;
                    this.webpTool.webpSupported = Boolean(data.data.webp_supported);
                    this.webpTool.totalCandidates = Number(data.data.total_candidates || 0);
                    this.webpTool.estimatedSavingsBytes = Number(data.data.estimated_savings_bytes || 0);
                }
            } finally {
                this.webpTool.isScanning = false;
            }
        },

        async runLegacyWebpConversion() {
            if (this.webpTool.isConverting || !this.webpTool.webpSupported) {
                return;
            }

            this.webpTool.isConverting = true;
            this.webpTool.convertedTotal = 0;
            this.webpTool.savedBytesTotal = 0;

            try {
                let remaining = this.webpTool.totalCandidates;
                let safetyLoops = 0;

                while (remaining > 0 && safetyLoops < 100) {
                    safetyLoops += 1;

                    const { ok, data } = await window.Fetch.post(
                        '/admin/assets/webp/convert',
                        {
                            batch_size: 5,
                            keep_originals: this.webpTool.keepOriginals ? 1 : 0,
                        },
                        { loading: false, showError: true }
                    );

                    if (!ok || !data?.data) {
                        break;
                    }

                    const convertedCount = Number(data.data.converted_count || 0);
                    this.webpTool.convertedTotal += convertedCount;
                    this.webpTool.savedBytesTotal += Number(data.data.saved_bytes || 0);
                    remaining = Number(data.data.remaining_count || 0);

                    if (convertedCount === 0) {
                        break;
                    }
                }

                window.Swal?.toast?.(
                    'success',
                    `Converted ${this.webpTool.convertedTotal} image(s) to WebP.`
                );
                await this.scanLegacyWebp();
                await this.loadImages();
            } finally {
                this.webpTool.isConverting = false;
            }
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            this.closeUploadModal();
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['assetsContent'],
                    () => {
                        this.loadImages();
                        this.$nextTick(() => {
                            this.initSearch();
                        });
                    },
                    false
                );
            } else {
                this.loadImages();
            }
        },
    };
}