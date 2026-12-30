{{-- resources/views/modules/core/user_profile.blade.php --}}
{{-- @ModuleManifest({ "name": "User Profile & Account Security", "description": "Displays member profile details, password update, WebAuthn passkeys, TOTP MFA enrolment, and GDPR account deletion controls.", "icon": "bi-person-vcard", "fields": { "title": { "type": "text", "label": "Module Title", "default": "Profile & Account Security" }, "show_delete_account": { "type": "checkbox", "label": "Show Delete Account Panel", "default": "1" } } }) --}}
@php
    $rawOptions = $moduleSettings ?? [];
    $options = is_string($rawOptions)
        ? (json_decode($rawOptions, true) ?: [])
        : (is_array($rawOptions) ? $rawOptions : []);

    $currentUser = $user ?? auth()->user();
    $showDeleteAccount = filter_var($options['show_delete_account'] ?? true, FILTER_VALIDATE_BOOLEAN);

    $passkeyService = app(\App\Services\PasskeyService::class);
    $totpMfaService = app(\App\Services\TotpMfaService::class);

    $isDemoMode = filter_var(config('app.demo_mode', false), FILTER_VALIDATE_BOOLEAN);
    $passkeysEnabled = $passkeyService->isEnabled();
    $totpEnabled = $totpMfaService->isEnabled();

    $passkeySummaries = [];
    if ($currentUser instanceof \App\Models\User && \Illuminate\Support\Facades\Schema::hasTable('user_passkeys')) {
        $passkeyRecords = $hydratedData['passkeys'] ?? $currentUser->passkeys()->orderByDesc('created_at')->get();
        $passkeySummaries = collect($passkeyRecords)
            ->map(static fn ($item): array => $item instanceof \App\Models\UserPasskey
                ? $item->toSummaryArray()
                : (array) $item)
            ->values()
            ->all();
    }

    $totpConfigured = $currentUser instanceof \App\Models\User && $currentUser->hasTotpEnabled();
    $remainingBackupCodes = $currentUser instanceof \App\Models\User
        ? $currentUser->remainingTotpBackupCodesCount()
        : 0;
    $mfaRequired = $currentUser instanceof \App\Models\User
        && $totpMfaService->userRequiresMfaEnrolment($currentUser);

    $securityConfig = [
        'passkeys' => $passkeySummaries,
        'passkeysEnabled' => $passkeysEnabled,
        'totpEnabled' => $totpEnabled,
        'totpConfigured' => $totpConfigured,
        'remainingBackupCodes' => $remainingBackupCodes,
        'mfaRequired' => $mfaRequired,
        'isDemoMode' => $isDemoMode,
        'i18n' => [
            'errorTitle' => lexicon('label_common_Error', 'Error'),
            'passkeyUnsupported' => lexicon('msg_Security_PasskeyUnsupported', 'Your browser does not support WebAuthn passkeys in this context.'),
            'passkeyLabelRequired' => lexicon('msg_Security_PasskeyLabelRequired', 'Please enter a name for this passkey (for example, Work Laptop or YubiKey).'),
            'passkeyCancelled' => lexicon('msg_Security_PasskeyCancelled', 'Passkey registration was cancelled or timed out.'),
            'passkeyRegistered' => lexicon('msg_Security_PasskeyRegistered', 'Passkey registered successfully.'),
            'passkeyDeleteTitle' => lexicon('label_Security_RemovePasskeyTitle', 'Remove Passkey?'),
            'passkeyDeleteWarning' => lexicon('msg_Security_RemovePasskeyWarning', 'You will no longer be able to sign in with this passkey.'),
            'passkeyDeleteConfirm' => lexicon('btn_Security_RemovePasskey', 'Remove'),
            'passkeyDeleted' => lexicon('msg_Security_PasskeyDeleted', 'Passkey removed from your account.'),
            'secretCopied' => lexicon('msg_Security_TotpSecretCopied', 'Authenticator secret copied to clipboard.'),
            'backupCodesCopied' => lexicon('msg_Security_BackupCodesCopied', 'Backup codes copied to clipboard.'),
            'regenerateTitle' => lexicon('label_Security_RegenerateBackupCodes', 'Regenerate Backup Codes'),
            'regenerateDesc' => lexicon('msg_Security_RegenerateBackupCodesDesc', 'Enter your current password to replace all existing single-use backup codes with 8 fresh codes.'),
            'regenerateBtn' => lexicon('btn_Security_RegenerateCodes', 'Regenerate Codes'),
            'disableTotpTitle' => lexicon('label_Security_DisableTotp', 'Disable Authenticator App MFA'),
            'disableTotpDesc' => lexicon('msg_Security_DisableTotpDesc', 'Enter your current password to disable TOTP MFA and delete all stored backup codes.'),
            'disableTotpBtn' => lexicon('btn_Security_DisableMfa', 'Disable MFA'),
            'passwordRequired' => lexicon('msg_Security_CurrentPasswordRequired', 'Please enter your current password to confirm this security change.'),
            'totpCodeRequired' => lexicon('msg_Security_TotpCodeRequired', 'Please enter the 6-digit code from your authenticator app or a backup code.'),
        ],
    ];
@endphp

<div class="stack-md w-full">
    {{-- 1. Profile Information --}}
    <x-tab type="accordion"
           :title="lexicon('label_Dashboard_ProfileInformation', 'Profile Information')"
           icon="bi-person-vcard"
           :is-open="false">
        <x-meta id="profile-update-form"
                :action="route('profile.update')"
                method="PATCH"
                x-ref="profileForm">
            <div class="stack-md" x-ref="profileFormFields">
                <x-metadata type="text"
                            name="name"
                            id="profile_name"
                            :label="lexicon('label_common_Name', 'Name')"
                            :value="old('name', $currentUser?->name)"
                            :required="true"
                            autocomplete="name" />

                <div class="stack-xs">
                    <x-metadata type="email"
                                name="email"
                                id="profile_email"
                                :label="lexicon('label_common_EmailAddress', 'Email Address')"
                                :value="old('email', $currentUser?->email)"
                                :required="true"
                                autocomplete="username" />
                    <div class="flex flex-row items-center justify-end">
                        <x-button type="button"
                                  variant="secondary"
                                  size="sm"
                                  icon="bi-clipboard"
                                  :tooltip="lexicon('tooltip_Users_CopyEmail', 'Copy email address to clipboard')"
                                  x-clipboard="'{{ addslashes($currentUser?->email ?? '') }}'">
                            {{ lexicon('btn_LibraryAudit_CopyEmail', 'Copy Email') }}
                        </x-button>
                    </div>
                </div>
            </div>

            <x-slot:bottom>
                <x-button type="submit"
                          variant="primary"
                          :tooltip="lexicon('tooltip_Dashboard_SaveProfile', 'Save your profile details')">
                    {{ lexicon('btn_common_SaveChanges', 'Save Changes') }}
                </x-button>
            </x-slot:bottom>
        </x-meta>
    </x-tab>

    {{-- 2. Account Security: WebAuthn Passkeys & Authenticator App (TOTP) MFA --}}
    <div x-data="accountSecurityManager(@js($securityConfig))" class="stack-md w-full">
        <x-tab type="accordion"
               :title="lexicon('label_Security_PasskeysAndMfa', 'Account Security, Passkeys & MFA')"
               icon="bi-shield-lock"
               :is-open="$mfaRequired">
            <x-slot:top>
                <div class="cluster-xs">
                    <template x-if="isDemoMode">
                        <x-badge type="pill" variant="warning" icon="bi-exclamation-triangle">
                            {{ lexicon('badge_Config_DemoModeOff', 'Demo Mode Off') }}
                        </x-badge>
                    </template>
                    <template x-if="!isDemoMode && mfaRequired && !hasAnyMfaConfigured">
                        <x-badge type="pill" variant="danger" icon="bi-shield-exclamation">
                            {{ lexicon('badge_Security_MfaRequired', 'Setup Required') }}
                        </x-badge>
                    </template>
                    <template x-if="!isDemoMode && hasAnyMfaConfigured">
                        <x-badge type="pill" variant="success" icon="bi-shield-check">
                            {{ lexicon('badge_Security_MfaProtected', 'MFA Active') }}
                        </x-badge>
                    </template>
                    <template x-if="!isDemoMode && !mfaRequired && !hasAnyMfaConfigured">
                        <x-badge type="pill" variant="muted" icon="bi-shield">
                            {{ lexicon('badge_Security_MfaOptional', 'Not Enrolled') }}
                        </x-badge>
                    </template>
                </div>
            </x-slot:top>

            <div x-ref="accountSecurityContent" class="stack-md">
                @if($isDemoMode)
                    <x-alert type="warning"
                             icon="bi-lock-fill"
                             :title="lexicon('label_Security_DemoModeNoticeTitle', 'Disabled in Demo Mode')">
                        {{ lexicon('msg_Security_DemoModeMfaNotice', 'Passkeys, TOTP MFA, and mandatory role enforcement are unconditionally disabled while Demo Mode is active.') }}
                    </x-alert>
                @elseif($mfaRequired)
                    <x-alert type="danger"
                             icon="bi-shield-exclamation"
                             :title="lexicon('label_Security_MfaRequiredBannerTitle', 'Multi-Factor Authentication Required')">
                        {{ lexicon('msg_Security_MfaEnrolmentRequired', 'Your role requires Multi-Factor Authentication. Please enrol an authenticator app (TOTP) or a WebAuthn passkey on your Dashboard before continuing.') }}
                    </x-alert>
                @endif

                {{-- 2A. WebAuthn Passkeys Section --}}
                <x-tab type="sub"
                       :title="lexicon('label_Security_PasskeysHeading', 'WebAuthn Passkeys')"
                       icon="bi-fingerprint">
                    <div class="stack-sm">
                        <div class="bar-between">
                            <span class="text-xs text-muted">
                                {{ lexicon('msg_Security_PasskeysHint', 'Sign in with Touch ID, Face ID, Windows Hello, or a hardware security key.') }}
                            </span>
                            @if($passkeysEnabled && ! $isDemoMode)
                                <x-button type="button"
                                          variant="primary"
                                          size="sm"
                                          icon="bi-plus-lg"
                                          :tooltip="lexicon('tooltip_Security_AddPasskey', 'Register a new passkey for this device or hardware key')"
                                          x-bind:disabled="!webAuthnSupported || isRegisteringPasskey"
                                          @click="openPasskeyModal()">
                                    {{ lexicon('btn_Security_AddPasskey', 'Add Passkey') }}
                                </x-button>
                            @endif
                        </div>

                        @if(! $passkeysEnabled && ! $isDemoMode)
                            <x-alert type="info"
                                     icon="bi-info-circle"
                                     :title="lexicon('label_Security_PasskeysDisabledTitle', 'Passkeys Disabled')">
                                {{ lexicon('msg_Security_PasskeysDisabled', 'WebAuthn passkeys are currently disabled on this site.') }}
                            </x-alert>
                        @endif

                        <div x-show="passkeysEnabled && !isDemoMode && !webAuthnSupported" x-cloak>
                            <x-alert type="warning"
                                     icon="bi-browser-edge"
                                     :title="lexicon('label_Security_PasskeyUnsupportedTitle', 'Browser Context Unsupported')">
                                {{ lexicon('msg_Security_PasskeyUnsupported', 'Your browser does not support WebAuthn passkeys in this context. Ensure you are using HTTPS or a supported browser.') }}
                            </x-alert>
                        </div>

                        <template x-if="passkeys.length === 0">
                            <x-empty type="collection"
                                     icon="bi-fingerprint"
                                     :message="lexicon('msg_Security_NoPasskeys', 'No passkeys registered yet.')" />
                        </template>

                        <template x-if="passkeys.length > 0">
                            <x-table type="admin"
                                     :headers="[
                                         lexicon('col_Security_PasskeyName', 'Passkey'),
                                         lexicon('col_Security_PasskeyLastUsed', 'Last Used'),
                                         lexicon('col_common_Actions', 'Actions'),
                                     ]">
                                <template x-for="passkey in passkeys" :key="passkey.id">
                                    <x-table type="row">
                                        <td>
                                            <div class="stack-xs">
                                                <span class="font-bold text-h text-sm" x-text="passkey.passkey_label"></span>
                                                <template x-if="Array.isArray(passkey.transports) && passkey.transports.length > 0">
                                                    <div class="cluster-xs">
                                                        <template x-for="transport in passkey.transports" :key="transport">
                                                            <x-badge type="pill" variant="muted">
                                                                <span x-text="transport"></span>
                                                            </x-badge>
                                                        </template>
                                                    </div>
                                                </template>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="text-xs text-muted"
                                                  x-text="passkey.last_used_at ? formatTimestamp(passkey.last_used_at) : '{{ addslashes(lexicon('label_Security_NeverUsed', 'Never used')) }}'"></span>
                                        </td>
                                        <x-slot:actions>
                                            <x-button type="button"
                                                      variant="danger"
                                                      size="sm"
                                                      icon="bi-trash"
                                                      :tooltip="lexicon('tooltip_Security_RemovePasskey', 'Remove this passkey from your account')"
                                                      x-bind:disabled="isSubmitting"
                                                      @click="deletePasskey(passkey.id, passkey.passkey_label)">
                                                {{ lexicon('btn_Security_RemovePasskey', 'Remove') }}
                                            </x-button>
                                        </x-slot:actions>
                                    </x-table>
                                </template>
                            </x-table>
                        </template>
                    </div>
                </x-tab>

                {{-- 2B. Authenticator App (TOTP MFA) Section --}}
                <x-tab type="sub"
                       :title="lexicon('label_Security_TotpHeading', 'Authenticator App (TOTP MFA)')"
                       icon="bi-phone">
                    <div class="stack-sm">
                        <div class="bar-between">
                            <div class="stack-xs">
                                <span class="text-xs text-muted">
                                    {{ lexicon('msg_Security_TotpHint', 'Use Google Authenticator, Microsoft Authenticator, Authy, or 1Password for 6-digit verification codes.') }}
                                </span>
                                <template x-if="totpConfigured">
                                    <div class="cluster-xs">
                                        <x-badge type="pill" variant="success" icon="bi-check-circle">
                                            {{ lexicon('badge_Security_TotpActive', 'Enabled') }}
                                        </x-badge>
                                        <x-badge type="pill" variant="info" icon="bi-key">
                                            <span x-text="remainingBackupCodes + ' {{ addslashes(lexicon('label_Security_BackupCodesRemaining', 'backup codes left')) }}'"></span>
                                        </x-badge>
                                    </div>
                                </template>
                            </div>

                            <div class="cluster-xs">
                                @if($totpEnabled && ! $isDemoMode)
                                    <template x-if="!totpConfigured">
                                        <x-button type="button"
                                                  variant="primary"
                                                  size="sm"
                                                  icon="bi-qr-code"
                                                  :tooltip="lexicon('tooltip_Security_SetupTotp', 'Generate a QR code to link an authenticator app')"
                                                  x-bind:disabled="isSubmitting"
                                                  @click="startTotpSetup()">
                                            {{ lexicon('btn_Security_EnableTotp', 'Set Up Authenticator') }}
                                        </x-button>
                                    </template>
                                    <template x-if="totpConfigured">
                                        <div class="cluster-xs">
                                            <x-button type="button"
                                                      variant="secondary"
                                                      size="sm"
                                                      icon="bi-arrow-repeat"
                                                      :tooltip="lexicon('tooltip_Security_RegenerateBackupCodes', 'Replace all existing backup codes with 8 new codes')"
                                                      x-bind:disabled="isSubmitting"
                                                      @click="openPasswordConfirmModal('regenerate_backup_codes')">
                                                {{ lexicon('btn_Security_RegenerateCodes', 'Regenerate Codes') }}
                                            </x-button>
                                            <x-button type="button"
                                                      variant="danger"
                                                      size="sm"
                                                      icon="bi-shield-x"
                                                      :tooltip="lexicon('tooltip_Security_DisableTotp', 'Disable authenticator app MFA on your account')"
                                                      x-bind:disabled="isSubmitting"
                                                      @click="openPasswordConfirmModal('disable_totp')">
                                                {{ lexicon('btn_Security_DisableMfa', 'Disable MFA') }}
                                            </x-button>
                                        </div>
                                    </template>
                                @endif
                            </div>
                        </div>

                        @if(! $totpEnabled && ! $isDemoMode)
                            <x-alert type="info"
                                     icon="bi-info-circle"
                                     :title="lexicon('label_Security_TotpDisabledTitle', 'Authenticator MFA Disabled')">
                                {{ lexicon('msg_Security_TotpDisabled', 'Authenticator app (TOTP) MFA is currently disabled on this site.') }}
                            </x-alert>
                        @endif
                    </div>
                </x-tab>
            </div>
        </x-tab>

        {{-- MODAL 1: REGISTER WEBAUTHN PASSKEY --}}
        <x-modal show="modals.passkey.isOpen" onClose="closeModal('passkey')" maxWidth="max-w-lg">
            <x-slot:top>
                <div class="cluster-sm">
                    <i class="bi bi-fingerprint text-accent" aria-hidden="true"></i>
                    <span>{{ lexicon('modal_Security_RegisterPasskeyTitle', 'Register New Passkey') }}</span>
                </div>
            </x-slot:top>

            <form id="passkey-register-form" class="stack-md" @submit.prevent="registerPasskey()">
                <span class="text-xs text-muted block">
                    {{ lexicon('msg_Security_RegisterPasskeyHint', 'Give this passkey a recognisable name, then approve the prompt on your device or security key.') }}
                </span>

                <x-metadata type="text"
                            name="passkey_label"
                            id="passkey_label_input"
                            xModel="modals.passkey.passkey_label"
                            :label="lexicon('label_Security_PasskeyLabel', 'Passkey Name')"
                            :placeholder="lexicon('placeholder_Security_PasskeyLabel', 'e.g. Desktop Windows Hello, iPhone, YubiKey')"
                            :required="true"
                            autocomplete="off" />

                <div class="border-t-actions pt-4 bar-between">
                    <x-button type="button"
                              variant="secondary"
                              @click="closeModal('passkey')">
                        {{ lexicon('btn_common_Cancel', 'Cancel') }}
                    </x-button>
                    <x-button type="submit"
                              variant="primary"
                              icon="bi-fingerprint"
                              x-bind:disabled="isRegisteringPasskey">
                        <span x-show="!isRegisteringPasskey">{{ lexicon('btn_Security_CreatePasskey', 'Continue on Device') }}</span>
                        <span x-show="isRegisteringPasskey" x-cloak>{{ lexicon('msg_Security_WaitingForDevice', 'Waiting for device...') }}</span>
                    </x-button>
                </div>
            </form>
        </x-modal>

        {{-- MODAL 2: TOTP AUTHENTICATOR SETUP --}}
        <x-modal show="modals.totpSetup.isOpen" onClose="closeModal('totpSetup')" maxWidth="max-w-lg">
            <x-slot:top>
                <div class="cluster-sm">
                    <i class="bi bi-qr-code text-accent" aria-hidden="true"></i>
                    <span>{{ lexicon('modal_Security_TotpSetupTitle', 'Set Up Authenticator App') }}</span>
                </div>
            </x-slot:top>

            <form id="totp-confirm-form" class="stack-md" @submit.prevent="confirmTotpSetup()">
                <span class="text-xs text-muted block">
                    {{ lexicon('msg_Security_TotpScanHint', 'Scan this QR code with your authenticator app, or copy the setup key manually, then enter the 6-digit code to finish.') }}
                </span>

                <div class="bg-panel-sub border-panel border-rounded p-4 flex items-center justify-center"
                     x-html="modals.totpSetup.qr_svg"
                     aria-label="{{ lexicon('label_Security_TotpQrAlt', 'Authenticator setup QR code') }}"></div>

                <div class="bg-panel-sub border-panel border-rounded p-3 bar-between">
                    <div class="stack-xs">
                        <span class="text-xs text-muted uppercase text-wider font-bold">
                            {{ lexicon('label_Security_ManualSetupKey', 'Manual Setup Key') }}
                        </span>
                        <span class="font-mono text-xs text-accent" x-text="modals.totpSetup.secret"></span>
                    </div>
                    <x-button type="button"
                              variant="secondary"
                              size="sm"
                              icon="bi-clipboard"
                              :tooltip="lexicon('tooltip_Security_CopyTotpSecret', 'Copy manual setup key to clipboard')"
                              @click="copySecret()">
                        {{ lexicon('btn_common_Copy', 'Copy') }}
                    </x-button>
                </div>

                <x-metadata type="text"
                            name="code"
                            id="totp_setup_code"
                            xModel="modals.totpSetup.code"
                            :label="lexicon('label_Security_VerificationCode', '6-Digit Verification Code')"
                            :placeholder="lexicon('placeholder_Security_TotpCode', '000000')"
                            :required="true"
                            inputmode="numeric"
                            autocomplete="one-time-code" />

                <div class="border-t-actions pt-4 bar-between">
                    <x-button type="button"
                              variant="secondary"
                              @click="closeModal('totpSetup')">
                        {{ lexicon('btn_common_Cancel', 'Cancel') }}
                    </x-button>
                    <x-button type="submit"
                              variant="primary"
                              icon="bi-check2-circle"
                              x-bind:disabled="isSubmitting">
                        {{ lexicon('btn_Security_VerifyAndEnable', 'Verify & Enable') }}
                    </x-button>
                </div>
            </form>
        </x-modal>

        {{-- MODAL 3: SINGLE-USE BACKUP CODES (SHOWN ONCE) --}}
        <x-modal show="modals.backupCodes.isOpen"
                 onClose="closeModal('backupCodes')"
                 maxWidth="max-w-lg"
                 :close-on-outside="false">
            <x-slot:top>
                <div class="cluster-sm">
                    <i class="bi bi-key-fill text-accent" aria-hidden="true"></i>
                    <span>{{ lexicon('modal_Security_BackupCodesTitle', 'Save Your Recovery Backup Codes') }}</span>
                </div>
            </x-slot:top>

            <div class="stack-md">
                <x-alert type="warning"
                         icon="bi-exclamation-triangle"
                         :title="lexicon('label_Security_BackupCodesOnceTitle', 'Shown Once Only')">
                    {{ lexicon('msg_Security_BackupCodesOnceBody', 'Each code works once if you lose access to your authenticator app. Store them somewhere safe before closing this window.') }}
                </x-alert>

                <div class="cols-2 bg-panel-sub border-panel border-rounded p-4">
                    <template x-for="code in modals.backupCodes.codes" :key="code">
                        <span class="font-mono text-sm font-bold text-h text-center" x-text="code"></span>
                    </template>
                </div>

                <div class="cluster-xs justify-end">
                    <x-button type="button"
                              variant="secondary"
                              size="sm"
                              icon="bi-clipboard"
                              @click="copyBackupCodes()">
                        {{ lexicon('btn_Security_CopyAllCodes', 'Copy All') }}
                    </x-button>
                    <x-button type="button"
                              variant="secondary"
                              size="sm"
                              icon="bi-download"
                              @click="downloadBackupCodes()">
                        {{ lexicon('btn_Security_DownloadCodes', 'Download .txt') }}
                    </x-button>
                </div>

                <x-metadata type="checkbox"
                            name="backup_codes_acknowledged"
                            id="backup_codes_acknowledged"
                            xModel="modals.backupCodes.acknowledged"
                            :label="lexicon('label_Security_BackupCodesAck', 'I have saved these backup codes in a safe place.')" />
            </div>

            <x-slot:bottom>
                <x-button type="button"
                          variant="primary"
                          icon="bi-check-lg"
                          x-bind:disabled="!modals.backupCodes.acknowledged"
                          @click="closeModal('backupCodes')">
                    {{ lexicon('btn_common_Done', 'Done') }}
                </x-button>
            </x-slot:bottom>
        </x-modal>

        {{-- MODAL 4: PASSWORD CONFIRMATION FOR SENSITIVE MFA ACTIONS --}}
        <x-modal show="modals.passwordConfirm.isOpen" onClose="closeModal('passwordConfirm')" maxWidth="max-w-lg">
            <x-slot:top>
                <div class="cluster-sm">
                    <i class="bi bi-shield-exclamation text-accent" aria-hidden="true"></i>
                    <span x-text="modals.passwordConfirm.title"></span>
                </div>
            </x-slot:top>

            <form id="mfa-password-confirm-form" class="stack-md" @submit.prevent="submitPasswordConfirmedAction()">
                <span class="text-xs text-muted block" x-text="modals.passwordConfirm.description"></span>

                <x-metadata type="password"
                            name="current_password"
                            id="mfa_confirm_current_password"
                            xModel="modals.passwordConfirm.current_password"
                            :label="lexicon('label_common_CurrentPassword', 'Current Password')"
                            autocomplete="current-password"
                            :required="true" />

                <div class="border-t-actions pt-4 bar-between">
                    <x-button type="button"
                              variant="secondary"
                              @click="closeModal('passwordConfirm')">
                        {{ lexicon('btn_common_Cancel', 'Cancel') }}
                    </x-button>
                    <x-button type="submit"
                              variant="danger"
                              icon="bi-shield-lock"
                              x-bind:disabled="isSubmitting">
                        <span x-text="modals.passwordConfirm.confirmLabel"></span>
                    </x-button>
                </div>
            </form>
        </x-modal>
    </div>

    {{-- 3. Update Password --}}
    <x-tab type="accordion"
           :title="lexicon('label_Dashboard_UpdatePassword', 'Update Password')"
           icon="bi-key"
           :is-open="false">
        <div class="stack-md">
            <span class="text-sm text-muted block">{{ lexicon('msg_Dashboard_UpdatePassword', 'Ensure your account is using a long, random password to stay secure.') }}</span>
            <x-meta :action="route('password.update')"
                    method="PUT"
                    x-ref="passwordForm">
                <x-metadata type="password"
                            id="current_password"
                            name="current_password"
                            :label="lexicon('label_common_CurrentPassword', 'Current Password')"
                            autocomplete="current-password"
                            :required="true" />

                <x-metadata type="password"
                            id="password"
                            name="password"
                            :label="lexicon('label_common_NewPassword', 'New Password')"
                            autocomplete="new-password"
                            :required="true" />

                <x-metadata type="password"
                            id="password_confirmation"
                            name="password_confirmation"
                            :label="lexicon('label_common_ConfirmPassword', 'Confirm Password')"
                            autocomplete="new-password"
                            :required="true" />

                <x-slot:bottom>
                    <x-button type="submit"
                              variant="primary"
                              :tooltip="lexicon('tooltip_Dashboard_UpdatePassword', 'Save your new account password')">
                        {{ lexicon('btn_common_UpdatePassword', 'Update Password') }}
                    </x-button>
                </x-slot:bottom>
            </x-meta>
        </div>
    </x-tab>

    {{-- 4. Delete Account (GDPR Self-Service Erasure) --}}
    @if($showDeleteAccount)
        <x-tab type="accordion"
               :title="lexicon('label_Dashboard_DeleteAccount', 'Delete Account')"
               icon="bi-exclamation-triangle"
               :is-open="false"
               class="border-danger">
            <div class="stack-md">
                <span class="text-sm text-muted block">{{ lexicon('msg_Dashboard_DeleteAccount', 'Once your account is deleted, all resources and data will be permanently deleted.') }}</span>
                <x-meta :action="route('profile.destroy')"
                        method="DELETE"
                        x-ref="deleteAccountForm">
                    <x-metadata type="password"
                                id="delete_password"
                                name="password"
                                :label="lexicon('label_common_Password', 'Password')"
                                :required="true" />

                    <x-slot:bottom>
                        <x-button type="submit"
                                  variant="danger"
                                  :tooltip="lexicon('tooltip_Dashboard_DeleteAccount', 'Permanently delete your user account and data')">
                            {{ lexicon('btn_Dashboard_PermanentlyDeleteAccount', 'Permanently Delete Account') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            </div>
        </x-tab>
    @endif
</div>