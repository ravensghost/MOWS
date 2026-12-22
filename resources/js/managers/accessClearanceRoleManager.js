// resources/js/managers/accessClearanceRoleManager.js

/**
 * Create a fresh default state object for the Edit Role modal.
 *
 * @returns {Object}
 */
function createDefaultRoleState() {
    return {
        isOpen: false,
        open: false,
        mode: 'edit',
        id: '',
        action: '/admin/access-clearance-roles',
        method: 'POST',
        editRoleId: '',
        editRoleName: '',
        editRolePermissions: [],
    };
}

/**
 * Access Clearance Roles & Permissions Manager
 * Manages Spatie roles, system permissions, TomSelect option syncing,
 * and fuzzy search across Permissions, Roles, and Table of Contents audit tables.
 */
export default function accessClearanceRoleManager() {
    return {
        // 1. State Properties Upfront (Unified Modals & Search Contract)
        modals: {
            role: createDefaultRoleState(),
        },
        createTomSelect: null,
        editTomSelect: null,
        permissionSearch: '',
        roleSearch: '',
        auditSearch: '',
        searchHelperInstance: null,
        roleSearchInstance: null,
        auditSearchInstance: null,
        filteredIds: {
            permission: null,
            role: null,
            audit: null,
        },
        isLoading: false,

        // 2. Lifecycle Hook
        init() {
            this.initSearch();
            this.$watch('permissionSearch', () => this.performScopedSearch('permission'));
            this.$watch('roleSearch', () => this.performScopedSearch('role'));
            this.$watch('auditSearch', () => this.performScopedSearch('audit'));

            this.$nextTick(() => {
                this.initTomSelects();
            });
        },

        // 3. Search & Filtering (Fuse.js Integration)
        initSearch() {
            if (!window.Search || !this.$el) {
                return;
            }

            const configs = [
                { key: 'searchHelperInstance', selector: '[data-permission-row]', fields: ['name'] },
                { key: 'roleSearchInstance', selector: '[data-role-row]', fields: ['name', 'permissions'] },
                { key: 'auditSearchInstance', selector: '[data-audit-row]', fields: ['key', 'url', 'location', 'visibility', 'perm'] },
            ];

            for (const cfg of configs) {
                if (!this.$el.querySelector(cfg.selector)) {
                    this[cfg.key] = null;
                    continue;
                }

                try {
                    this[cfg.key] = window.Search.create(cfg.selector, cfg.fields, { threshold: 0.35 });
                } catch (error) {
                    console.error(`[AccessClearanceRoleManager] Search init failed for ${cfg.selector}:`, error);
                    this[cfg.key] = null;
                }
            }

            this.performScopedSearch('permission');
            this.performScopedSearch('role');
            this.performScopedSearch('audit');
        },

        performScopedSearch(scope) {
            const queryMap = {
                permission: this.permissionSearch,
                role: this.roleSearch,
                audit: this.auditSearch,
            };
            const instanceMap = {
                permission: this.searchHelperInstance,
                role: this.roleSearchInstance,
                audit: this.auditSearchInstance,
            };

            const query = String(queryMap[scope] || '').trim();
            const instance = instanceMap[scope];

            if (!query || !instance) {
                this.filteredIds[scope] = null;
                return;
            }

            const results = instance.search(query);
            this.filteredIds[scope] = Array.isArray(results) ? results.map(String) : [];
        },

        isItemVisible(id, scope = 'permission') {
            const scopeIds = this.filteredIds[scope];
            if (scopeIds === null || scopeIds === undefined) {
                return true;
            }

            return scopeIds.includes(String(id));
        },

        // 4. Modal & Action Handlers (Using window.Modal & window.Select utilities)
        initTomSelects() {
            if (!window.Select) {
                return;
            }

            const createSelectEl = document.getElementById('create-role-permissions');
            if (createSelectEl && !this.createTomSelect) {
                this.createTomSelect = window.Select.init(createSelectEl, {
                    plugins: ['remove_button'],
                });
            }

            const editSelectEl = document.getElementById('edit-role-permissions');
            if (editSelectEl && !this.editTomSelect) {
                this.editTomSelect = window.Select.init(editSelectEl, {
                    plugins: ['remove_button'],
                });
            }
        },

        syncTomSelectOptions() {
            const payloadEl = document.querySelector('.permissions-json-payload');
            if (!payloadEl || !window.Select) {
                return;
            }

            try {
                const permissions = JSON.parse(payloadEl.textContent || '[]');
                const options = permissions.map((p) => ({ value: String(p.id), text: p.name }));

                ['#create-role-permissions', '#edit-role-permissions'].forEach((selector) => {
                    const el = document.querySelector(selector);
                    if (el) {
                        window.Select.syncOptions(el, options);
                    }
                });
            } catch (error) {
                console.error('[AccessClearanceRoleManager] Failed to parse permissions payload:', error);
            }
        },

        openModal(roleId, roleName, permissionIds = []) {
            const endpoint = '/admin/access-clearance-roles';
            const normalisedPermissions = Array.isArray(permissionIds)
                ? permissionIds.map(String)
                : [];

            window.Modal.edit(
                this.modals.role,
                {
                    ...createDefaultRoleState(),
                    id: roleId,
                    editRoleId: roleId,
                    editRoleName: String(roleName || ''),
                    editRolePermissions: normalisedPermissions,
                },
                () => endpoint
            );
            this.modals.role.method = 'POST';

            this.$nextTick(() => {
                const editSelectEl = document.getElementById('edit-role-permissions');
                if (editSelectEl && window.Select) {
                    window.Select.clear(editSelectEl, true);
                    window.Select.setValue(editSelectEl, normalisedPermissions, true);
                }
            });
        },

        closeModal() {
            window.Modal.close(this.modals.role);
            this.modals.role.editRoleId = '';
            this.modals.role.editRoleName = '';
            this.modals.role.editRolePermissions = [];

            const editSelectEl = document.getElementById('edit-role-permissions');
            if (editSelectEl && window.Select) {
                window.Select.clear(editSelectEl, true);
            }
        },

        // 5. DOM Refresh Handler (sanitize = false)
        async refreshDOM() {
            this.closeModal();

            const createSelectEl = document.getElementById('create-role-permissions');
            if (createSelectEl && window.Select) {
                window.Select.clear(createSelectEl, true);
            }

            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(
                    this.$refs,
                    ['accessClearanceRolesContent'],
                    () => {
                        this.$nextTick(() => {
                            this.syncTomSelectOptions();
                            this.initSearch();
                        });
                    },
                    false
                );
            } else {
                this.syncTomSelectOptions();
            }
        },
    };
}