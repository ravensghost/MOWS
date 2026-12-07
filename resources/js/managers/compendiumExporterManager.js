// resources/js/managers/compendiumExporterManager.js

export default function compendiumExporterManager(initialPreset = 'blank', initialSkin = '') {
    const defaultPresetState = {
        isOpen: false,
        open: false,
        mode: 'create',
        id: null,
        preset_slug: '',
        display_name: '',
        genre_family: '',
        faction_era_tag: '',
        target_skin: 'default',
        bundled_fonts_json: '',
        asset_folders_json: '{\n  "insignia": [],\n  "distinctions": [],\n  "lineages": []\n}',
        scope_rules_json: '{}',
        is_active: true,
        sort_order: 0,
        action: '/admin/compendium/presets',
        method: 'POST',
    };

    const formatJsonForTextarea = (value, fallback = '{}') => {
        if (value === null || value === undefined || value === '') {
            return fallback;
        }
        if (typeof value === 'string') {
            return value;
        }
        if (Array.isArray(value) && value.length === 0) {
            return fallback;
        }
        if (typeof value === 'object' && Object.keys(value).length === 0) {
            return fallback;
        }
        try {
            return JSON.stringify(value, null, 2);
        } catch (e) {
            return fallback;
        }
    };

    const formatFontsForTextarea = (value) => {
        if (Array.isArray(value)) {
            return value.join(', ');
        }
        if (typeof value === 'string') {
            return value;
        }
        return '';
    };

    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            preset: { ...defaultPresetState },
        },
        preset: initialPreset || 'blank',
        skin_directory: initialSkin || '',
        isBuilding: false,
        searchQuery: '',
        searchHelperInstance: null,
        filteredIds: null,

        // 2. Lifecycle Hook
        init() {
            this.isBuilding = false;
            this.initSearch();
            this.$watch('searchQuery', (val) => {
                if (!val.trim() || !this.searchHelperInstance) {
                    this.filteredIds = null;
                    return;
                }
                const results = this.searchHelperInstance.search(val.trim());
                this.filteredIds = results ? results.map((id) => Number(id)) : [];
            });
        },

        // 3. Search, Filtering & Derived Helpers
        initSearch() {
            if (window.Search && this.$el && this.$el.querySelector('[data-search-item], [data-preset-item]')) {
                try {
                    this.searchHelperInstance = window.Search.create(
                        '[data-search-item], [data-preset-item]',
                        ['preset_slug', 'display_name', 'genre_family', 'target_skin'],
                        { threshold: 0.35 }
                    );
                } catch (e) {
                    this.searchHelperInstance = null;
                }
            }
        },

        isItemVisible(id) {
            if (!this.searchQuery.trim() || this.filteredIds === null) {
                return true;
            }
            return this.filteredIds.includes(Number(id));
        },

        getManifestUrl(domain) {
            const base = `/admin/compendium/manifest/${encodeURIComponent(domain)}`;
            const slug = String(this.preset || '').trim();
            return slug ? `${base}?preset=${encodeURIComponent(slug)}` : base;
        },

        refreshAutosize() {
            this.$nextTick(() => {
                if (window.Autosize && this.$el) {
                    this.$el.querySelectorAll('textarea').forEach((el) => {
                        window.Autosize.update(el);
                    });
                }
            });
        },

        // 4. Modal & Action Handlers (Using window.Modal utility)
        openModal(mode = 'create', data = {}) {
            const baseUrl = '/admin/compendium/presets';

            if (mode === 'edit') {
                window.Modal.edit(
                    this.modals.preset,
                    {
                        ...defaultPresetState,
                        id: data.id ?? null,
                        preset_slug: data.preset_slug ?? '',
                        display_name: data.display_name ?? '',
                        genre_family: data.genre_family ?? '',
                        faction_era_tag: data.faction_era_tag ?? '',
                        target_skin: data.target_skin || 'default',
                        bundled_fonts_json: formatFontsForTextarea(data.bundled_fonts_json),
                        asset_folders_json: formatJsonForTextarea(
                            data.asset_folders_json,
                            '{\n  "insignia": [],\n  "distinctions": [],\n  "lineages": []\n}'
                        ),
                        scope_rules_json: formatJsonForTextarea(data.scope_rules_json, '{}'),
                        is_active: data.is_active !== undefined ? Boolean(data.is_active) : true,
                        sort_order: Number(data.sort_order ?? 0),
                    },
                    (id) => `${baseUrl}/${id}`
                );
            } else {
                window.Modal.create(
                    this.modals.preset,
                    {
                        ...defaultPresetState,
                    },
                    baseUrl
                );
            }

            this.refreshAutosize();
        },

        closeModal() {
            window.Modal.close(this.modals.preset);
        },

        startBuild() {
            this.isBuilding = true;
            if (window.Swal && typeof window.Swal.toast === 'function') {
                window.Swal.toast('info', 'Compiling starter-pack archive...');
            }
            setTimeout(() => {
                this.isBuilding = false;
            }, 3000);
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            this.isBuilding = false;
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['compendiumExporterWrapper', 'presetsTableWrapper'],
                    () => {
                        this.closeModal();
                        this.$nextTick(() => {
                            this.initSearch();
                        });
                    },
                    false
                );
            } else {
                this.closeModal();
            }
        },
    };
}