{{-- resources/views/modules/core/user_profile.blade.php --}}
{{--
@ModuleManifest({
    "module_title": "User Profile & Security",
    "description": "Member profile details, password updates, and GDPR self-service account deletion.",
    "icon": "bi-person-vcard",
    "fields": {
        "title": { "type": "text", "label": "Module Title", "default": "Profile & Account Security" }
    }
})
--}}
@php
    $authUser = auth()->user();
    $rawTitle = trim((string) ($moduleSettings['title'] ?? ''));
    $moduleTitle = $rawTitle !== ''
        ? $rawTitle
        : lexicon('label_UserProfile_ModuleTitle', 'Profile & Account Security');
    $mustChangePassword = $authUser && method_exists($authUser, 'requiresPasswordChange')
        ? $authUser->requiresPasswordChange()
        : false;
@endphp

@guest
    <x-tab type="panel" :title="$moduleTitle" icon="bi-person-vcard">
        <x-alert type="info" :lock-state="true">
            {{ lexicon('msg_UserProfile_SignInRequired', 'Please sign in to manage your profile details and account security.') }}
        </x-alert>
    </x-tab>
@else
    <div class="stack-md w-full">
        {{-- 1. Profile Information Panel --}}
        <x-tab type="accordion"
            :title="lexicon('label_Dashboard_ProfileInformation', 'Profile Information')"
            icon="bi-person-vcard"
            :open="true"
            state-key="core_user_profile_info">
            <x-meta type="default"
                id="profile-update-form"
                :action="route('profile.update')"
                method="PATCH"
                x-ref="profileForm">
                <div class="stack-md" x-ref="profileFormFields">
                    <x-metadata type="text"
                        id="profile_name"
                        name="name"
                        :label="lexicon('label_common_Name', 'Name')"
                        :value="old('name', $authUser->name)"
                        :required="true"
                        autocomplete="name" />

                    <div class="stack-xs">
                        <x-metadata type="email"
                            id="profile_email"
                            name="email"
                            :label="lexicon('label_common_EmailAddress', 'Email Address')"
                            :value="old('email', $authUser->email)"
                            :required="true"
                            autocomplete="username" />
                        <div class="flex flex-row items-center justify-end">
                            <x-button type="button"
                                variant="secondary"
                                size="sm"
                                icon="bi-clipboard"
                                :tooltip="lexicon('tooltip_Users_CopyEmail', 'Copy email address to clipboard')"
                                x-clipboard="'{{ addslashes((string) ($authUser->email ?? '')) }}'">
                                {{ lexicon('btn_LibraryAudit_CopyEmail', 'Copy Email') }}
                            </x-button>
                        </div>
                    </div>

                    {{-- [FUTURE: Track 2 | social_studio] Move social profile handles into UserSettingsSectionProvider when social_profiles_enabled is extracted. --}}
                    <x-tab type="sub"
                        :title="lexicon('label_Profile_SocialMedia', 'Social Media Links')"
                        icon="bi-share">
                        <div class="cols-2">
                            <x-metadata type="text"
                                id="profile_twitter_handle"
                                name="twitter_handle"
                                prefix="@"
                                :label="lexicon('label_Profile_Twitter', 'Twitter (X) Username')"
                                :value="old('twitter_handle', $authUser->twitter_handle)"
                                :placeholder="lexicon('label_Profile_TwitterPlaceholder', 'username')"
                                :tooltip="lexicon('tooltip_Profile_TwitterHandle', 'Enter your X/Twitter handle without the @ symbol')" />

                            <x-metadata type="text"
                                id="profile_facebook_handle"
                                name="facebook_handle"
                                :label="lexicon('label_Profile_Facebook', 'Facebook Username or URL')"
                                :value="old('facebook_handle', $authUser->facebook_handle)"
                                :placeholder="lexicon('label_Profile_FacebookPlaceholder', 'username or full URL')"
                                :tooltip="lexicon('tooltip_Profile_FacebookHandle', 'Enter your Facebook profile username or URL')" />
                        </div>
                    </x-tab>
                </div>

                <x-slot:bottom>
                    <x-button type="submit"
                        variant="primary"
                        icon="bi-save"
                        :tooltip="lexicon('tooltip_Dashboard_SaveProfile', 'Save your profile details')">
                        {{ lexicon('btn_common_SaveChanges', 'Save Changes') }}
                    </x-button>
                </x-slot:bottom>
            </x-meta>
        </x-tab>

        {{-- 2. Update Password Panel (force-opened & state-locked when a temporary password rotation is required) --}}
        <x-tab type="accordion"
            :title="lexicon('label_Dashboard_UpdatePassword', 'Update Password')"
            icon="bi-key"
            :open="$mustChangePassword"
            :lock-state="$mustChangePassword"
            state-key="core_user_profile_password">
            <div class="stack-md">
                <span class="text-sm text-muted block">
                    {{ lexicon('msg_Dashboard_UpdatePassword', 'Ensure your account is using a long, random password to stay secure.') }}
                </span>

                <x-meta type="default"
                    :action="route('password.update')"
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
                            icon="bi-shield-check"
                            :tooltip="lexicon('tooltip_Dashboard_UpdatePassword', 'Save your new account password')">
                            {{ lexicon('btn_common_UpdatePassword', 'Update Password') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            </div>
        </x-tab>

        {{-- [FUTURE: Track 1 | Sub-batch 2] Mount optional pure-PHP WebAuthn Passkeys (user_passkeys) and TOTP MFA enrolment accordions here. --}}
        {{-- [FUTURE: Track 1 | Sub-batch 3] Mount Socialite OAuth Link/Unlink controls and Sanctum API Token Manager accordion here. --}}

        {{-- 3. Delete Account Panel (GDPR Self-Service Erasure) --}}
        <x-tab type="accordion"
            :title="lexicon('label_Dashboard_DeleteAccount', 'Delete Account')"
            icon="bi-exclamation-triangle"
            :open="false"
            state-key="core_user_profile_delete"
            class="border-danger">
            <div class="stack-md">
                <span class="text-sm text-muted block">
                    {{ lexicon('msg_Dashboard_DeleteAccount', 'Once your account is deleted, all resources and data will be permanently deleted.') }}
                </span>

                <x-meta type="default"
                    :action="route('profile.destroy')"
                    method="DELETE"
                    x-ref="deleteAccountForm">
                    <x-metadata type="password"
                        id="delete_password"
                        name="password"
                        :label="lexicon('label_common_Password', 'Password')"
                        autocomplete="current-password"
                        :required="true" />

                    <x-slot:bottom>
                        <x-button type="submit"
                            variant="danger"
                            icon="bi-trash"
                            :tooltip="lexicon('tooltip_Dashboard_DeleteAccount', 'Permanently delete your user account and data')">
                            {{ lexicon('btn_Dashboard_PermanentlyDeleteAccount', 'Permanently Delete Account') }}
                        </x-button>
                    </x-slot:bottom>
                </x-meta>
            </div>
        </x-tab>
    </div>
@endguest