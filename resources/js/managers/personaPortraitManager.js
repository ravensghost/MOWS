// resources/js/managers/personaPortraitManager.js

/**
 * Create a fresh default state object for the portrait management modal.
 *
 * @param {string} primaryEndpoint
 * @returns {Object}
 */
function createDefaultPortraitModalState(primaryEndpoint = '') {
    return {
        isOpen: false,
        open: false,
        mode: 'edit',
        id: '',
        action: primaryEndpoint,
        method: 'POST',
    };
}

/**
 * Persona Portrait Gallery & Carousel Manager
 * Handles portrait carousel navigation, GLightbox zoom lifecycle, and portrait CRUD syncing.
 *
 * @param {Object} [config={}]
 * @param {string|null} [config.primaryUrl=null]
 * @param {Array<Object>} [config.gallery=[]]
 * @param {string} [config.personaName='']
 * @param {string} [config.galleryGroup='']
 * @param {string} [config.primaryEndpoint='']
 * @param {string} [config.deleteEndpoint='']
 */
export default function personaPortraitManager({
    primaryUrl = null,
    gallery = [],
    personaName = '',
    galleryGroup = '',
    primaryEndpoint = '',
    deleteEndpoint = '',
} = {}) {
    return {
        // 1. State Properties Upfront (Unified Modals & State Contract)
        modals: {
            portrait: createDefaultPortraitModalState(primaryEndpoint),
        },
        isLoading: false,
        primaryUrl,
        gallery: Array.isArray(gallery) ? [...gallery] : [],
        personaName: String(personaName || ''),
        galleryGroup: String(galleryGroup || ''),
        currentIndex: 0,
        lightboxInstance: null,
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
            this.initLightbox();
        },

        // 3. Search, Filtering & Derived Carousel State
        initSearch() {
            // Reserved for future portrait gallery filtering
        },

        isItemVisible() {
            return true;
        },

        get allImages() {
            const images = [];

            if (this.primaryUrl) {
                images.push(this.primaryUrl);
            }

            for (const item of this.gallery) {
                if (item?.url) {
                    images.push(item.url);
                }
            }

            return images;
        },

        get currentImage() {
            const images = this.allImages;
            if (images.length === 0) {
                return null;
            }

            if (this.currentIndex >= images.length) {
                this.currentIndex = 0;
            }

            return images[this.currentIndex];
        },

        nextImage() {
            const total = this.allImages.length;
            if (total <= 1) {
                return;
            }

            this.currentIndex = (this.currentIndex + 1) % total;
            this.$nextTick(() => this.initLightbox());
        },

        prevImage() {
            const total = this.allImages.length;
            if (total <= 1) {
                return;
            }

            this.currentIndex = (this.currentIndex - 1 + total) % total;
            this.$nextTick(() => this.initLightbox());
        },

        initLightbox() {
            if (!window.Lightbox || typeof window.Lightbox.init !== 'function') {
                return;
            }

            if (this.lightboxInstance && typeof this.lightboxInstance.destroy === 'function') {
                this.lightboxInstance.destroy();
            }

            this.lightboxInstance = window.Lightbox.init('.glightbox', {
                touchNavigation: true,
                loop: true,
            });
        },

        syncPortraits(payload) {
            if (!payload || typeof payload !== 'object') {
                return;
            }

            this.primaryUrl = payload.primary_url ?? payload.primary_portrait_url ?? null;
            this.gallery = Array.isArray(payload.gallery) ? [...payload.gallery] : [];
            this.currentIndex = 0;
            this.$nextTick(() => this.initLightbox());
        },

        // 4. Modal & Action Handlers (Using window.Modal & window.Fetch)
        openModal(mode = 'edit', data = {}) {
            if (mode === 'create') {
                window.Modal.create(
                    this.modals.portrait,
                    createDefaultPortraitModalState(primaryEndpoint),
                    primaryEndpoint
                );
                return;
            }

            window.Modal.edit(
                this.modals.portrait,
                { ...createDefaultPortraitModalState(primaryEndpoint), ...data },
                () => primaryEndpoint
            );
            this.modals.portrait.method = 'POST';
        },

        closeModal() {
            window.Modal.close(this.modals.portrait);
        },

        async setPrimary(attributeId) {
            if (!primaryEndpoint || this.isLoading) {
                return;
            }

            this.isLoading = true;

            try {
                const { ok, data } = await window.Fetch.post(
                    primaryEndpoint,
                    { attribute_id: attributeId },
                    {
                        loading: true,
                        loadingTitle: 'Please wait...',
                        loadingHtml: 'Updating primary portrait...',
                        showError: true,
                    }
                );

                if (ok && data) {
                    this.syncPortraits(data.payload || data.data);
                    window.Swal?.toast?.('success', data.message || 'Primary portrait updated.');
                }
            } catch (error) {
                console.error('[PersonaPortraitManager] Failed to set primary portrait:', error);
            } finally {
                this.isLoading = false;
            }
        },

        async deletePortrait(attributeId) {
            if (!deleteEndpoint || !window.Swal || this.isLoading) {
                return;
            }

            const result = await window.Swal.confirm(
                'Delete this portrait?',
                'This action cannot be reverted.',
                'Yes, delete'
            );

            if (!result.isConfirmed) {
                return;
            }

            this.isLoading = true;

            try {
                const { ok, data } = await window.Fetch.delete(
                    deleteEndpoint,
                    { type: 'gallery', attribute_id: attributeId },
                    {
                        loading: true,
                        loadingTitle: 'Deleting...',
                        loadingHtml: 'Removing portrait asset...',
                        showError: true,
                    }
                );

                if (ok && data) {
                    this.syncPortraits(data.payload || data.data);
                    window.Swal?.toast?.('success', data.message || 'Portrait deleted.');
                }
            } catch (error) {
                console.error('[PersonaPortraitManager] Failed to delete portrait:', error);
            } finally {
                this.isLoading = false;
            }
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['portraitGalleryContent'],
                    () => {
                        this.closeModal();
                        this.$nextTick(() => this.initLightbox());
                    },
                    false
                );
            } else {
                this.initLightbox();
            }
        },
    };
}