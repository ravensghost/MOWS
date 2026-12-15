{{-- resources/views/admin/users.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('admin_label_users', 'User & Clearance Management'))

@section('content')
<div x-data="userAvailabilityManager()"
     @ajax-success.window="refreshDOM()"
     x-ref="availabilityHubContent"
     class="flex flex-col gap-lg">

    <x-grid-wrapper :book="$systemBook">
        <x-slot:content>
            <x-page-header :title="lexicon('admin_label_users', 'User & Clearance Management')"
                           :subtitle="lexicon('desc_admin_users', 'Manage registered player accounts, Leave of Absence (LOA / ELOA) dates, and Spatie clearance roles.')"
                           icon="bi-people">
                <x-slot:actions>
                    <x-metadata type="search"
                                name="user_search"
                                id="user-search-input"
                                :bare="true"
                                xModel="searchQuery"
                                :placeholder="lexicon('label_Users_SearchPlaceholder', 'Search by username or email...')"
                                :tooltip="lexicon('tooltip_Users_SearchInput', 'Instantaneously filter registered users using fuzzy search')" />

                    <x-badge type="pill"
                             variant="warning"
                             icon="bi-shield-lock"
                             :tooltip="lexicon('tooltip_Users_WebmasterOnly', 'Restricted to authorised administrators')">
                        {{ lexicon('label_Users_Subtitle', 'Admin Clearance Required') }}
                    </x-badge>
                </x-slot:actions>
            </x-page-header>

            <div x-ref="table-wrapper">
                <x-tab type="accordion"
                       :title="lexicon('label_Users_AllUsers', 'All Registered Player Accounts')"
                       icon="bi-person-lines-fill"
                       :open="true">
                    <x-table type="admin"
                             id="users-table-content"
                             x-ref="usersTableContent"
                             :headers="[
                                    lexicon('label_Users_UsernameEmail', 'Username / Email'),
                                    lexicon('label_Users_CurrentRole', 'Current Role'),
                                    lexicon('label_Dashboard_LeaveOfAbsence', 'Leave of Absence (LOA / ELOA)'),
                                    lexicon('label_Users_AssignRole', 'Assign Clearance Role'),
                                    lexicon('label_Users_AccountRecovery', 'Account Recovery')
                                ]"
                             :emptyText="lexicon('msg_Users_NoUsers', 'No registered users found.')">
                        @foreach($users ?? [] as $user)
                            @php
                                $returnDateObj = $user->loa_return_date ? \Carbon\Carbon::parse($user->loa_return_date) : null;
                                $daysAway = ($user->is_on_loa && $returnDateObj)
                                    ? now()->startOfDay()->diffInDays($returnDateObj, false)
                                    : 0;
                                $loaBadge = $daysAway > 30
                                    ? lexicon('label_Users_StatusEloa', 'ELOA')
                                    : lexicon('label_Users_StatusLoa', 'LOA');
                                $activeRoleName = $user->roles->first()?->name ?? $user->role ?? 'user';
                                $roleVariant = in_array($activeRoleName, ['admin', 'webmaster'], true) ? 'danger' : 'success';
                                $targetIsWebmaster = $activeRoleName === 'webmaster' || $user->hasRole('webmaster');
                                $canRecoverTarget = ! ($isDemoMode ?? false)
                                    && (int) $user->id !== (int) auth()->id()
                                    && (! $targetIsWebmaster || ($actorIsWebmaster ?? false));
                                $requiresPasswordChange = $user->requiresPasswordChange();
                            @endphp
                            <tr class="border-b-table-row hover-bg-panel-hover transition-colors"
                                data-search-item
                                data-loa-user-item
                                data-id="{{ $user->id }}"
                                data-username="{{ $user->name }}"
                                data-name="{{ $user->name }} {{ $user->email }} {{ $activeRoleName }}"
                                x-data="{
                                    role: '{{ addslashes($activeRoleName) }}',
                                    isOnLoa: '{{ $user->is_on_loa ? '1' : '0' }}'
                                }"
                                x-show="isItemVisible({{ $user->id }})">
                                <td class="p-4">
                                    <span class="font-bold text-h block">{{ $user->name }}</span>
                                    @if(! empty($user->email))
                                        <div class="flex flex-row items-center gap-xs mt-1">
                                            <span class="text-xs text-muted">{{ $user->email }}</span>
                                            <x-button type="button"
                                                      variant="ghost"
                                                      size="sm"
                                                      icon="bi-clipboard"
                                                      :tooltip="lexicon('tooltip_Users_CopyEmail', 'Copy email address to clipboard')"
                                                      x-clipboard="'{{ addslashes($user->email) }}'" />
                                        </div>
                                    @endif
                                </td>

                                <td class="p-4">
                                    <x-badge type="pill"
                                             :variant="$roleVariant"
                                             :tooltip="lexicon('tooltip_Users_CurrentRoleBadge', 'Assigned system role')"
                                             x-text="role">
                                        {{ $activeRoleName }}
                                    </x-badge>
                                </td>

                                <td class="p-4">
                                    @can('manage_users')
                                        <x-meta type="default"
                                                action="/admin/users/{{ $user->id }}/loa"
                                                method="PUT"
                                                :loadingTitle="lexicon('msg_Users_UpdatingLoa', 'Updating Leave Status...')">
                                            <div class="flex flex-row flex-wrap items-center gap-xs">
                                                <div class="w-48">
                                                    <x-metadata type="select"
                                                                name="is_on_loa"
                                                                xModel="isOnLoa"
                                                                :tooltip="lexicon('tooltip_Users_SelectLoaStatus', 'Set duty or leave status')">
                                                        <option value="0">{{ lexicon('label_ChronologicalRegisters_StatusActive', 'Active') }}</option>
                                                        <option value="1">{{ $user->is_on_loa ? $loaBadge : lexicon('label_Users_OptLoaEloa', 'LOA / ELOA') }}</option>
                                                    </x-metadata>
                                                </div>

                                                <div x-show="isOnLoa === '1'" x-cloak class="w-48">
                                                    <x-metadata type="chronological"
                                                                name="loa_return_date"
                                                                :value="$returnDateObj ? $returnDateObj->format('Y-m-d') : ''"
                                                                :placeholder="lexicon('label_Users_ReturnDatePlaceholder', 'YYYY-MM-DD')"
                                                                :tooltip="lexicon('tooltip_Users_LoaReturnDate', 'Expected return date from leave')"
                                                                ::required="isOnLoa === '1'" />
                                                </div>

                                                <x-button type="submit"
                                                          variant="secondary"
                                                          size="sm"
                                                          icon="bi-check2-circle"
                                                          :tooltip="lexicon('tooltip_Users_SaveLoaStatus', 'Save leave of absence status')">
                                                    {{ lexicon('btn_common_Save', 'Save') }}
                                                </x-button>
                                            </div>
                                        </x-meta>
                                    @endcan
                                </td>

                                <td class="p-4 text-right">
                                    @can('manage_users')
                                        <x-meta type="default"
                                                action="/admin/users/{{ $user->id }}/role"
                                                method="PUT"
                                                :loadingTitle="lexicon('msg_Users_UpdatingRole', 'Updating Role...')">
                                            <div class="flex flex-row flex-wrap items-center justify-end gap-xs">
                                                <div class="w-48 text-left">
                                                    <x-metadata type="select"
                                                                name="role"
                                                                :bare="true"
                                                                xModel="role"
                                                                :tooltip="lexicon('tooltip_Users_SelectRole', 'Select system permission role')"
                                                                x-init="window.Select && window.Select.init($el, {
                                                                    create: false,
                                                                    controlInput: null,
                                                                    onChange: (val) => { role = val; }
                                                                })">
                                                        @if(isset($roles) && $roles->count() > 0)
                                                            @foreach($roles as $roleOption)
                                                                <option value="{{ $roleOption->name }}" @selected($activeRoleName === $roleOption->name)>{{ ucwords($roleOption->name) }}</option>
                                                            @endforeach
                                                        @else
                                                            <option value="user" @selected($activeRoleName === 'user')>{{ lexicon('label_Users_RoleUser', 'User') }}</option>
                                                            <option value="senior user" @selected($activeRoleName === 'senior user')>{{ lexicon('label_Users_RoleSeniorUser', 'Senior User') }}</option>
                                                            <option value="admin" @selected($activeRoleName === 'admin')>{{ lexicon('label_Users_RoleAdmin', 'Admin') }}</option>
                                                            <option value="webmaster" @selected($activeRoleName === 'webmaster')>{{ lexicon('label_Users_RoleWebmaster', 'Webmaster') }}</option>
                                                        @endif
                                                    </x-metadata>
                                                </div>

                                                <x-button type="submit"
                                                          variant="primary"
                                                          size="sm"
                                                          icon="bi-person-gear"
                                                          :disabled="$user->id === auth()->id()"
                                                          :tooltip="lexicon('tooltip_Users_UpdateRole', 'Update user role')">
                                                    {{ lexicon('btn_common_Update', 'Update') }}
                                                </x-button>
                                            </div>
                                        </x-meta>
                                    @endcan
                                </td>
                                <td class="p-4 text-right">
                                    @can('manage_users')
                                        <div class="flex flex-col items-end gap-xs">
                                            @if($requiresPasswordChange)
                                                <x-badge type="pill"
                                                         variant="warning"
                                                         icon="bi-key-fill"
                                                         :tooltip="lexicon('tooltip_Users_ForcePasswordChangeActive', 'Member must update their temporary password on next login')">
                                                    {{ lexicon('label_Users_PasswordResetRequired', 'Password Change Required') }}
                                                </x-badge>
                                            @endif
    
                                            @if($canRecoverTarget)
                                                <div class="flex flex-row flex-wrap items-center justify-end gap-xs">
                                                    <x-button type="button"
                                                              variant="warning"
                                                              size="sm"
                                                              icon="bi-key"
                                                              :tooltip="lexicon('tooltip_Users_IssueTempPassword', 'Generate a one-time temporary password and force password change on next login')"
                                                              @click="issueTemporaryPassword({{ $user->id }}, '{{ addslashes($user->name) }}')">
                                                        {{ lexicon('btn_Users_TempPassword', 'Temp Password') }}
                                                    </x-button>
    
                                                    <x-button type="button"
                                                              variant="secondary"
                                                              size="sm"
                                                              icon="bi-link-45deg"
                                                              :tooltip="lexicon('tooltip_Users_GenerateResetLink', 'Generate a single-use password reset link to send privately to this member')"
                                                              @click="generateResetLink({{ $user->id }}, '{{ addslashes($user->name) }}')">
                                                        {{ lexicon('btn_Users_ResetLink', 'Reset Link') }}
                                                    </x-button>
                                                </div>
                                            @else
                                                <span class="text-xs text-muted font-italic">
                                                    @if($isDemoMode ?? false)
                                                        {{ lexicon('label_Users_RecoveryDisabledDemo', 'Disabled in Demo Mode') }}
                                                    @elseif((int) $user->id === (int) auth()->id())
                                                        {{ lexicon('label_Users_RecoveryUseDashboard', 'Use Dashboard') }}
                                                    @else
                                                        {{ lexicon('label_Users_RecoveryWebmasterProtected', 'Webmaster Protected') }}
                                                    @endif
                                                </span>
                                            @endif
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </x-table>
                </x-tab>
            </div>
            {{-- MODAL: ONE-TIME STAFF PASSWORD RECOVERY SECRET --}}
            @can('manage_users')
                <x-modal show="modals.recovery.isOpen" onClose="closeRecoveryModal()" maxWidth="max-w-lg">
                    <x-slot:top>
                        <span x-text="modals.recovery.mode === 'temporary_password'
                            ? '{{ addslashes(lexicon('label_Users_TempPasswordModalTitle', 'Temporary Password Issued')) }}'
                            : '{{ addslashes(lexicon('label_Users_ResetLinkModalTitle', 'One-Time Password Reset Link')) }}'"></span>
                    </x-slot:top>

                    <div class="flex flex-col gap-md">
                        <x-alert type="warning"
                                 icon="bi-exclamation-triangle-fill"
                                 :title="lexicon('label_Users_OneTimeDisplayTitle', 'Shown Once Only — Share Privately')">
                            <span x-text="modals.recovery.mode === 'temporary_password'
                                ? '{{ addslashes(lexicon('msg_Users_TempPasswordOnceNotice', 'Copy this temporary password now and send it privately to the verified member. It cannot be retrieved again, and they will be forced to change it immediately upon login.')) }}'
                                : '{{ addslashes(lexicon('msg_Users_ResetLinkOnceNotice', 'Copy this single-use reset link now and send it privately to the verified member. It expires automatically after use or timeout.')) }}'"></span>
                        </x-alert>

                        <x-metadata type="readonly"
                                    :label="lexicon('label_Users_TargetMember', 'Member Account')">
                            <span class="font-bold text-h" x-text="modals.recovery.user_name"></span>
                        </x-metadata>

                        <x-metadata type="readonly"
                                    :label="lexicon('label_Users_GeneratedSecret', 'One-Time Recovery Credential')">
                            <div class="bg-panel-sub border-panel border-rounded p-3 font-mono text-xs text-accent overflow-x-auto"
                                 x-text="modals.recovery.secret"></div>
                        </x-metadata>

                        <template x-if="modals.recovery.mode === 'reset_link' && modals.recovery.expires_minutes">
                            <span class="text-xs text-muted"
                                  x-text="'{{ addslashes(lexicon('label_Users_LinkExpiresIn', 'Expires in')) }} ' + modals.recovery.expires_minutes + ' {{ addslashes(lexicon('label_common_Minutes', 'minutes')) }}.'"></span>
                        </template>
                    </div>

                    <x-slot:bottom>
                        <x-button type="button"
                                  variant="primary"
                                  icon="bi-clipboard"
                                  :tooltip="lexicon('tooltip_Users_CopyRecoverySecret', 'Copy generated credential to clipboard')"
                                  @click="copyRecoverySecret()">
                            {{ lexicon('btn_Users_CopyCredential', 'Copy to Clipboard') }}
                        </x-button>

                        <x-button type="button"
                                  variant="secondary"
                                  :tooltip="lexicon('tooltip_common_Close', 'Close modal')"
                                  @click="closeRecoveryModal()">
                            {{ lexicon('btn_common_Close', 'Close') }}
                        </x-button>
                    </x-slot:bottom>
                </x-modal>
            @endcan
        </x-slot:content>
    </x-grid-wrapper>
</div>
@endsection