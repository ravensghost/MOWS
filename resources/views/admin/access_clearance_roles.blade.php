{{-- resources/views/admin/access_clearance_roles.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('admin_label_AccessClearanceRoles', 'Access Clearance & Roles Hub'))

@section('content')
<div x-data="accessClearanceRoleManager()"
     @ajax-success.window="refreshDOM()"
     x-ref="tableWrapper"
     class="stack-lg">

    <x-grid-wrapper :book="$systemBook">
        <x-slot:top>
            <x-page-header :title="lexicon('admin_label_AccessClearanceRoles', 'Access Clearance & Roles Hub')"
                           :subtitle="lexicon('desc_admin_roles', 'Manage Spatie access clearance roles, granular system permissions, and navigation clearance audits.')"
                           icon="bi-shield-lock" />

            @can('manage_access_clearance_roles')
                <div class="stack-lg">
                    {{-- Create Role Panel --}}
                    <x-tab type="accordion"
                           :title="lexicon('admin_label_CreateEditRole', 'Create Access Clearance Role')"
                           icon="bi-shield-plus"
                           :open="false">
                        <x-meta type="default"
                                :action="route('admin.access_clearance_roles.store')"
                                method="POST"
                                :loadingTitle="lexicon('msg_AccessClearanceRoles_SavingRole', 'Saving Role...')">

                            <x-metadata type="text"
                                        name="name"
                                        id="create-role-name"
                                        :label="lexicon('label_AccessClearanceRoles_RoleName', 'Role Name')"
                                        :placeholder="lexicon('label_AccessClearanceRoles_RoleNamePlaceholder', 'e.g. senior gamemaster')"
                                        :tooltip="lexicon('tooltip_AccessClearanceRoles_RoleNameInput', 'Enter unique role name')"
                                        :required="true" />

                            <x-metadata type="select"
                                        id="create-role-permissions"
                                        name="permissions[]"
                                        multiple
                                        :label="lexicon('label_AccessClearanceRoles_AssignPermissions', 'Assign System Permissions')"
                                        :tooltip="lexicon('tooltip_AccessClearanceRoles_AssignPermissionsSelect', 'Search and select one or more system permissions for this role')">
                                @foreach($allPermissions ?? [] as $permission)
                                    <option value="{{ $permission->id }}">{{ $permission->name }}</option>
                                @endforeach
                            </x-metadata>

                            <div class="border-t-actions pt-2 flex flex-row justify-end">
                                <x-button type="submit"
                                          variant="primary"
                                          icon="bi-shield-plus"
                                          :tooltip="lexicon('tooltip_common_SaveRole', 'Save this user permission role')">
                                    {{ lexicon('btn_AccessClearanceRoles_SaveRole', 'Save Role') }}
                                </x-button>
                            </div>
                        </x-meta>
                    </x-tab>

                    {{-- Manage System Permissions Panel --}}
                    <x-tab type="accordion"
                           :title="lexicon('admin_label_ManagePermissions', 'Manage System Permissions')"
                           icon="bi-key"
                           :open="false">
                        <div class="stack-md">
                            <x-meta type="default"
                                    :action="route('admin.access_clearance_roles.permissions.store')"
                                    method="POST"
                                    :loadingTitle="lexicon('msg_AccessClearanceRoles_CreatingPermission', 'Creating Permission...')">
                                <div class="flex flex-row flex-wrap items-end gap-sm">
                                    <div class="flex-grow">
                                        <x-metadata type="text"
                                                    name="name"
                                                    id="create-permission-name"
                                                    :label="lexicon('label_AccessClearanceRoles_PermissionName', 'Permission Token')"
                                                    :placeholder="lexicon('label_AccessClearanceRoles_PermissionNamePlaceholder', 'e.g. view_drafts')"
                                                    :tooltip="lexicon('tooltip_AccessClearanceRoles_PermNameInput', 'Enter permission code slug')"
                                                    :required="true" />
                                    </div>
                                    <x-button type="submit"
                                              variant="secondary"
                                              icon="bi-key"
                                              :tooltip="lexicon('tooltip_common_SavePermission', 'Create a new system permission')">
                                        + {{ lexicon('btn_AccessClearanceRoles_CreatePermission', 'Create Permission') }}
                                    </x-button>
                                </div>
                            </x-meta>

                            <div class="w-full">
                                <x-metadata type="search"
                                            name="permission_search"
                                            id="permission-search-input"
                                            :bare="true"
                                            xModel="permissionSearch"
                                            :placeholder="lexicon('label_AccessClearanceRoles_FilterPermissionsPlaceholder', 'Search permissions by token...')"
                                            :tooltip="lexicon('tooltip_AccessClearanceRoles_FilterPermissions', 'Instantaneously filter system permissions')" />
                            </div>

                            <x-table type="admin"
                                     :headers="[
                                         lexicon('label_common_Permission', 'Permission Token'),
                                         lexicon('label_common_Actions', 'Actions')
                                     ]"
                                     :emptyText="lexicon('msg_AccessClearanceRoles_NoPermissionsFound', 'No permissions registered.')">
                                @foreach($allPermissions ?? [] as $perm)
                                    <x-table type="row"
                                        data-permission-row
                                        data-id="{{ $perm->id }}"
                                        data-name="{{ $perm->name }}"
                                        x-show="isItemVisible({{ $perm->id }}, 'permission')">
                                        <td class="font-mono text-xs text-accent">
                                            <div class="cluster-xs">
                                                <span>{{ $perm->name }}</span>
                                                <x-button type="button"
                                                          variant="ghost"
                                                          size="sm"
                                                          icon="bi-clipboard"
                                                          :tooltip="lexicon('tooltip_common_CopyToken', 'Copy token name to clipboard')"
                                                          x-clipboard="'{{ addslashes($perm->name) }}'" />
                                            </div>
                                        </td>
                                        <x-slot:actions>
                                            <x-button type="button"
                                                                                                  variant="danger"
                                                                                                  size="sm"
                                                                                                  icon="bi-trash"
                                                                                                  :tooltip="lexicon('tooltip_common_DeletePermission', 'Delete this permission')"
                                                                                                  x-data="deleteAction('{{ route('admin.access_clearance_roles.permissions.destroy', $perm->id) }}', 'DELETE', '{{ addslashes($perm->name) }}')"
                                                                                                  @click="confirmDelete()">
                                                                                            {{ lexicon('btn_common_Delete', 'Delete') }}
                                                                                        </x-button>
                                        </x-slot:actions>
                                    </x-table>
                                @endforeach
                            </x-table>

                            <script type="application/json" class="permissions-json-payload hidden">
                                {!! collect($allPermissions ?? [])->map(fn ($p) => ['id' => (string) $p->id, 'name' => $p->name])->values()->toJson() !!}
                            </script>
                        </div>
                    </x-tab>
                </div>
            @endcan
        </x-slot:top>

        <x-slot:bottom>
            <div class="stack-lg">
                {{-- Existing Roles Panel --}}
                <x-tab type="accordion"
                       :title="lexicon('admin_label_ExistingRoles', 'Configured Access Clearance Roles')"
                       icon="bi-person-lock"
                       :open="true">
                    <x-slot:top>
                        <div @click.stop class="w-full">
                            <x-metadata type="search"
                                        name="role_search"
                                        id="role-search-input"
                                        :bare="true"
                                        xModel="roleSearch"
                                        :placeholder="lexicon('label_AccessClearanceRoles_FilterRolesPlaceholder', 'Search roles or permissions...')"
                                        :tooltip="lexicon('tooltip_AccessClearanceRoles_FilterRoles', 'Instantaneously filter roles')" />
                        </div>
                    </x-slot:top>

                    <x-table type="admin"
                             :headers="[
                                 lexicon('label_common_Name', 'Role Title'),
                                 lexicon('label_AccessClearanceRoles_Permissions', 'Assigned Permissions'),
                                 lexicon('label_common_Actions', 'Actions')
                             ]"
                             :emptyText="lexicon('msg_AccessClearanceRoles_NoRolesFound', 'No roles discovered.')">
                        @foreach($roles ?? [] as $role)
                            @php
                                $rolePermIds = $role->permissions->pluck('id')->values()->all();
                                $rolePermNames = $role->permissions->pluck('name')->implode(' ');
                            @endphp
                            <x-table type="row"
                                data-role-row
                                data-id="{{ $role->id }}"
                                data-name="{{ $role->name }}"
                                data-permissions="{{ $rolePermNames }}"
                                x-show="isItemVisible({{ $role->id }}, 'role')">
                                <td class="font-bold text-h">{{ ucfirst($role->name) }}</td>
                                <td>
                                    <div class="cluster-xs">
                                        @if($role->name === 'webmaster')
                                            <x-badge type="pill"
                                                     variant="danger"
                                                     icon="bi-shield-fill-check"
                                                     :tooltip="lexicon('tooltip_AccessClearanceRoles_PermissionOverride', 'Bypasses all permission checks globally')">
                                                {{ lexicon('msg_common_GOD', 'Global Override (Webmaster)') }}
                                            </x-badge>
                                        @else
                                            @forelse($role->permissions as $perm)
                                                <x-badge type="pill"
                                                         variant="primary"
                                                         :tooltip="lexicon('tooltip_AccessClearanceRoles_AssignedPermissionBadge', 'Assigned role permission')">
                                                    {{ $perm->name }}
                                                </x-badge>
                                            @empty
                                                <span class="text-xs text-muted font-italic">{{ lexicon('msg_common_None', 'No Permissions Assigned') }}</span>
                                            @endforelse
                                        @endif
                                    </div>
                                </td>
                                <x-slot:actions>
                                    @can('manage_access_clearance_roles')
                                                                                <x-button type="button"
                                                                                          variant="secondary"
                                                                                          size="sm"
                                                                                          icon="bi-pencil-square"
                                                                                          :tooltip="lexicon('tooltip_common_EditRole', 'Edit assigned role permissions')"
                                                                                          @click="openModal({{ $role->id }}, '{{ addslashes($role->name) }}', {{ Js::from($rolePermIds) }})">
                                                                                    {{ lexicon('btn_common_Edit', 'Edit') }}
                                                                                </x-button>

                                                                                @if($role->name !== 'webmaster')
                                                                                    <x-button type="button"
                                                                                              variant="danger"
                                                                                              size="sm"
                                                                                              icon="bi-trash"
                                                                                              :tooltip="lexicon('tooltip_common_DeleteRole', 'Delete this role')"
                                                                                              x-data="deleteAction('{{ route('admin.access_clearance_roles.destroy', $role->id) }}', 'DELETE', '{{ addslashes($role->name) }}')"
                                                                                              @click="confirmDelete()">
                                                                                        {{ lexicon('btn_common_Delete', 'Delete') }}
                                                                                    </x-button>
                                                                                @endif

                                    @endcan
                                </x-slot:actions>
                            </x-table>
                        @endforeach
                    </x-table>
                </x-tab>

                {{-- Navigation Permission Audit Panel --}}
                <x-tab type="accordion"
                       :title="lexicon('admin_label_NavPermissionAudit', 'Table of Contents Clearance Audit')"
                       icon="bi-signpost-split"
                       :open="false">
                    <x-slot:top>
                        <div @click.stop class="w-full">
                            <x-metadata type="search"
                                        name="audit_search"
                                        id="audit-search-input"
                                        :bare="true"
                                        xModel="auditSearch"
                                        :placeholder="lexicon('label_AccessClearanceRoles_FilterNavPlaceholder', 'Search by token, URL, or permission...')"
                                        :tooltip="lexicon('tooltip_AccessClearanceRoles_FilterNavAudit', 'Instantaneously filter navigation audit items')" />
                        </div>
                    </x-slot:top>

                    <p class="text-xs text-muted m-0">
                        {{ lexicon('msg_AccessClearanceRoles_NavAuditDesc', 'Displays all Table of Contents menu entries across the portal and their required access clearance or permission token.') }}
                    </p>

                    <x-table type="admin"
                             :headers="[
                                 lexicon('label_common_LexiconKey', 'Translation Token'),
                                 lexicon('label_common_url', 'Destination URL'),
                                 lexicon('label_AccessClearanceRoles_Location', 'Display Location'),
                                 lexicon('label_AccessClearanceRoles_Visibility', 'Access Clearance'),
                                 lexicon('label_common_Permission', 'Required Permission')
                             ]"
                             :emptyText="lexicon('msg_AccessClearanceRoles_NoNavLinksFound', 'No navigation links discovered.')">
                        @foreach($navigationLinks ?? [] as $navLink)
                            @php
                                $navKey = $navLink->translation_code_key ?? '';
                                $navUrl = $navLink->destination_url ?? '';
                                $navLoc = $navLink->display_location ?? 'primary';
                                $navVis = $navLink->access_clearance ?? 'public';
                                $navPerm = $navLink->required_permission ?? '';
                            @endphp
                            <x-table type="row"
                                data-audit-row
                                data-id="{{ $navLink->id }}"
                                data-key="{{ $navKey }}"
                                data-url="{{ $navUrl }}"
                                data-location="{{ $navLoc }}"
                                data-visibility="{{ $navVis }}"
                                data-perm="{{ $navPerm }}"
                                x-show="isItemVisible({{ $navLink->id }}, 'audit')">
                                <td class="font-mono text-xs text-h">
                                    <div class="cluster-xs">
                                        <span>{{ $navKey }}</span>
                                        <x-button type="button"
                                                  variant="ghost"
                                                  size="sm"
                                                  icon="bi-clipboard"
                                                  :tooltip="lexicon('tooltip_common_CopyToken', 'Copy token name to clipboard')"
                                                  x-clipboard="'{{ addslashes($navKey) }}'" />
                                    </div>
                                </td>
                                <td class="font-mono text-xs text-muted">{{ $navUrl }}</td>
                                <td>
                                    <x-badge type="pill" :variant="$navLoc === 'primary' ? 'success' : 'warning'">
                                        {{ ucfirst($navLoc) }}
                                    </x-badge>
                                </td>
                                <td class="text-sm text-p">{{ ucfirst($navVis) }}</td>
                                <td>
                                    @if($navPerm)
                                        <x-badge type="pill" variant="primary">{{ $navPerm }}</x-badge>
                                    @else
                                        <span class="text-xs text-muted font-italic">{{ lexicon('label_AccessClearanceRoles_NoneVisibilityBased', 'None (Clearance Based)') }}</span>
                                    @endif
                                </td>
                            </x-table>
                        @endforeach
                    </x-table>
                </x-tab>
            </div>
        </x-slot:bottom>
    </x-grid-wrapper>

    {{-- MODAL: EDIT ROLE & PERMISSIONS --}}
    @can('manage_access_clearance_roles')
        <x-modal show="modals.role.open" onClose="closeModal()" maxWidth="max-w-lg">
            <x-slot:top>
                <span>{{ lexicon('label_AccessClearanceRoles_EditRoleTitle', 'Edit Role & Permissions') }}</span>
            </x-slot:top>

            <x-meta type="modal"
                    :action="route('admin.access_clearance_roles.store')"
                    method="POST"
                    :loadingTitle="lexicon('msg_AccessClearanceRoles_UpdatingRole', 'Updating Role...')">
                <x-metadata type="hidden" name="role_id" ::value="modals.role.editRoleId" />

                <x-metadata type="text"
                            name="name"
                            id="edit-role-name"
                            xModel="modals.role.editRoleName"
                            :label="lexicon('label_AccessClearanceRoles_RoleName', 'Role Name')"
                            :placeholder="lexicon('label_AccessClearanceRoles_RoleNamePlaceholder', 'e.g. senior gamemaster')"
                            :tooltip="lexicon('tooltip_AccessClearanceRoles_RoleNameInput', 'Enter unique role name')"
                            ::readonly="modals.role.editRoleName === 'webmaster'"
                            :required="true" />

                <x-metadata type="select"
                            id="edit-role-permissions"
                            name="permissions[]"
                            multiple
                            :label="lexicon('label_AccessClearanceRoles_AssignPermissions', 'Assign System Permissions')"
                            :tooltip="lexicon('tooltip_AccessClearanceRoles_AssignPermissionsSelect', 'Search and select one or more system permissions for this role')">
                    @foreach($allPermissions ?? [] as $permission)
                        <option value="{{ $permission->id }}">{{ $permission->name }}</option>
                    @endforeach
                </x-metadata>

                <x-slot:bottom>
                    <x-button type="button"
                              variant="secondary"
                              :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                              @click="closeModal()">
                        {{ lexicon('btn_common_Cancel', 'Cancel') }}
                    </x-button>

                    <x-button type="submit"
                              variant="primary"
                              icon="bi-check2-circle"
                              :tooltip="lexicon('tooltip_common_SaveRole', 'Save this user permission role')">
                        {{ lexicon('btn_common_SaveChanges', 'Save Changes') }}
                    </x-button>
                </x-slot:bottom>
            </x-meta>
        </x-modal>
    @endcan
</div>
@endsection