{{-- resources/views/components/meta/auth.blade.php --}}
@php
    $antiBot = \App\Http\Middleware\VerifyAntiBotGuard::getFormContext();
    $isDemoMode = filter_var(config('app.demo_mode', env('APP_DEMO_MODE', false)), FILTER_VALIDATE_BOOLEAN);
    $discordRecoveryEnabled = ! $isDemoMode && in_array(
        strtolower(trim((string) ($globalSettings['discord_password_recovery_enabled'] ?? '0'))),
        ['1', 'true', 'yes', 'enabled', 'on'],
        true
    );
    $registrationLocked = in_array(
        strtolower(trim((string) ($globalSettings['registration_locked'] ?? '0'))),
        ['1', 'true', 'yes', 'enabled', 'on'],
        true
    );

    $passkeysEnabled = app(\App\Services\PasskeyService::class)->isEnabled();
    $totpEnabled = app(\App\Services\TotpMfaService::class)->isEnabled();

    $authSecurityConfig = [
        'passkeysEnabled' => $passkeysEnabled,
        'totpEnabled' => $totpEnabled,
        'isDemoMode' => $isDemoMode,
        'i18n' => [
            'errorTitle' => lexicon('label_common_Error', 'Error'),
            'successTitle' => lexicon('label_common_Success', 'Success!'),
            'passkeyUnsupported' => lexicon('msg_Security_PasskeyUnsupported', 'Your browser does not support WebAuthn passkeys in this context.'),
            'passkeyCancelled' => lexicon('msg_Security_PasskeyLoginCancelled', 'Passkey sign-in was cancelled or timed out.'),
            'passkeySuccess' => lexicon('msg_auth_PasskeyLoginSuccess', 'Signed in with your passkey.'),
            'totpCodeRequired' => lexicon('msg_Security_TotpCodeRequired', 'Please enter the 6-digit code from your authenticator app or a backup code.'),
            'totpPromptDefault' => lexicon('msg_Security_MfaChallengeRequired', 'Enter the 6-digit code from your authenticator app or a single-use backup code to finish signing in.'),
        ],
    ];
@endphp

<div x-data="authModalSecurity(@js($authSecurityConfig))"
     {{ $attributes->merge(['class' => 'flex flex-col gap-md w-full']) }}>
    {{-- 1. LOGIN FORM & OPTIONAL WEBAUTHN PASSKEY SIGN-IN --}}
    <div class="flex flex-col gap-md w-full" x-show="view === 'login'">
        <form method="POST"
              action="/login"
              class="flex flex-col gap-md w-full"
              x-data="ajaxForm"
              @submit.prevent="submit"
              @ajax-success="handleLoginSuccess($event.detail)">
            @csrf
            <x-metadata name="email"
                        type="email"
                        :label="lexicon('label_common_EmailAddress', 'Email Address')"
                        :required="true"
                        autocomplete="username" />

            <x-metadata name="password"
                        type="password"
                        :label="lexicon('label_common_Password', 'Password')"
                        :required="true"
                        autocomplete="current-password" />

            <x-metadata name="remember"
                        type="checkbox"
                        id="auth_remember_me"
                        :label="lexicon('label_auth_RememberMe', 'Remember me')" />

            <div class="border-t-actions pt-4 mt-2 flex flex-row flex-wrap gap-md items-center justify-between">
                <x-button type="button"
                          variant="ghost"
                          size="sm"
                          :tooltip="lexicon('tooltip_auth_ForgotPassword', 'Reset a forgotten password')"
                          @click="view = 'forgot'">
                    {{ lexicon('btn_auth_ForgotPassword', 'Forgot password?') }}
                </x-button>
                <div class="flex flex-row flex-wrap gap-sm items-center">
                    @unless($registrationLocked)
                        <x-button type="button"
                                  variant="secondary"
                                  :tooltip="lexicon('tooltip_auth_SwitchToRegister', 'Switch to account registration')"
                                  @click="view = 'register'">
                            {{ lexicon('btn_common_Register', 'Register') }}
                        </x-button>
                    @endunless
                    <x-button type="submit"
                              variant="primary"
                              :tooltip="lexicon('tooltip_auth_SubmitLogin', 'Sign in to your account')">
                        {{ lexicon('btn_common_LogIn', 'Log In') }}
                    </x-button>
                </div>
            </div>
        </form>

        @if($passkeysEnabled && ! $isDemoMode)
            <div class="flex flex-col gap-sm w-full pt-4 border-t-panel"
                 x-show="passkeysEnabled && !isDemoMode && webAuthnSupported"
                 x-cloak>
                <span class="text-xs text-muted block">
                    {{ lexicon('msg_auth_PasskeyPrompt', 'Already registered a passkey on this device or security key? Sign in without a password.') }}
                </span>
                <x-button type="button"
                          variant="secondary"
                          icon="bi-fingerprint"
                          class="w-full"
                          :tooltip="lexicon('tooltip_auth_SignInPasskey', 'Sign in using Touch ID, Face ID, Windows Hello, or a hardware security key')"
                          x-bind:disabled="isSigningInWithPasskey"
                          @click="signInWithPasskey()">
                    <span x-show="!isSigningInWithPasskey">{{ lexicon('btn_auth_SignInWithPasskey', 'Sign In with Passkey') }}</span>
                    <span x-show="isSigningInWithPasskey" x-cloak>{{ lexicon('msg_Security_WaitingForDevice', 'Waiting for device...') }}</span>
                </x-button>
            </div>
        @endif
    </div>

    {{-- 2. REGISTER FORM (OR LOCKED NOTICE) --}}
    @if($registrationLocked)
        <div class="flex flex-col gap-md w-full"
             x-show="view === 'register'"
             x-cloak>
            <x-alert type="warning"
                     icon="bi-lock-fill"
                     :title="lexicon('label_Auth_RegistrationClosed', 'Registration Closed')">
                {{ lexicon('msg_Auth_RegistrationLocked', 'Public account registration is currently closed.') }}
            </x-alert>

            <div class="border-t-actions pt-4 mt-2 flex flex-row flex-wrap gap-md items-center justify-between">
                <x-button type="button"
                          variant="ghost"
                          size="sm"
                          :tooltip="lexicon('tooltip_auth_BackToLogin', 'Return to login form')"
                          @click="view = 'login'">
                    &larr; {{ lexicon('btn_auth_BackToLogin', 'Back to Login') }}
                </x-button>
            </div>
        </div>
    @else
        <form method="POST"
              action="/register"
              class="flex flex-col gap-md w-full"
              x-show="view === 'register'"
              x-cloak
              x-data="ajaxForm"
              @submit.prevent="submit">
            @csrf

            @if($antiBot['honeypot_enabled'])
                <x-honeypot />
            @endif

            <x-metadata name="name"
                        type="text"
                        :label="lexicon('label_common_FullName', 'Full Name')"
                        :required="true"
                        autocomplete="name" />

            <x-metadata name="email"
                        type="email"
                        :label="lexicon('label_common_EmailAddress', 'Email Address')"
                        :required="true"
                        autocomplete="username" />

            <div class="grid grid-cols-1 md-grid-cols-2 gap-md w-full">
                <x-metadata name="password"
                            type="password"
                            :label="lexicon('label_common_Password', 'Password')"
                            :required="true"
                            autocomplete="new-password" />

                <x-metadata name="password_confirmation"
                            type="password"
                            :label="lexicon('label_common_Confirm', 'Confirm')"
                            :required="true"
                            autocomplete="new-password" />
            </div>

            @if($antiBot['qa_enabled'])
                <x-metadata name="{{ \App\Http\Middleware\VerifyAntiBotGuard::QA_FIELD }}"
                            type="text"
                            id="auth_register_antibot_qa"
                            :label="$antiBot['qa_question']"
                            :placeholder="lexicon('placeholder_Security_AntiBotAnswer', 'Enter your answer...')"
                            :required="true"
                            autocomplete="off" />
            @endif

            @php
                $minimumJoiningAge = max(13, (int) ($globalSettings['minimum_joining_age'] ?? 13));
            @endphp

            <div class="flex flex-col gap-sm pt-2 border-t-panel">
                <x-metadata name="age_confirmed"
                            type="checkbox"
                            id="auth_register_age_confirmed"
                            :label="lexicon('label_Auth_ConfirmAge', 'I confirm that I am at least ' . $minimumJoiningAge . ' years of age.')"
                            :required="true" />

                <x-metadata name="terms_accepted"
                            type="checkbox"
                            id="auth_register_terms_accepted"
                            :label="lexicon('label_Auth_AcceptTerms', 'I accept the Terms of Service and Privacy Policy.')"
                            :required="true" />
            </div>

            <div class="border-t-actions pt-4 mt-2 flex flex-row flex-wrap gap-md items-center justify-between">
                <x-button type="button"
                          variant="ghost"
                          size="sm"
                          :tooltip="lexicon('tooltip_auth_BackToLogin', 'Return to login form')"
                          @click="view = 'login'">
                    &larr; {{ lexicon('btn_auth_BackToLogin', 'Back to Login') }}
                </x-button>
                <x-button type="submit"
                          variant="primary"
                          :tooltip="lexicon('tooltip_auth_SubmitRegister', 'Create your new account')">
                    {{ lexicon('btn_auth_CreateAccount', 'Create Account') }}
                </x-button>
            </div>
        </form>
    @endif

    {{-- 3. FORGOT PASSWORD FORM & OPTIONAL DISCORD-ASSISTED RECOVERY --}}
    <div class="flex flex-col gap-md w-full"
         x-show="view === 'forgot'"
         x-cloak>
        <form method="POST"
              action="{{ route('password.email') }}"
              class="flex flex-col gap-md w-full"
              x-data="ajaxForm"
              @submit.prevent="submit">
            @csrf

            @if($antiBot['honeypot_enabled'])
                <x-honeypot />
            @endif

            <span class="text-sm text-muted block">{{ lexicon('msg_auth_ForgotPasswordPrompt', 'Enter your email and we will send you a reset link.') }}</span>

            <x-metadata name="email"
                        type="email"
                        :label="lexicon('label_common_EmailAddress', 'Email Address')"
                        :required="true"
                        autocomplete="username" />

            @if($antiBot['qa_enabled'])
                <x-metadata name="{{ \App\Http\Middleware\VerifyAntiBotGuard::QA_FIELD }}"
                            type="text"
                            id="auth_forgot_antibot_qa"
                            :label="$antiBot['qa_question']"
                            :placeholder="lexicon('placeholder_Security_AntiBotAnswer', 'Enter your answer...')"
                            :required="true"
                            autocomplete="off" />
            @endif

            <div class="border-t-actions pt-4 mt-2 flex flex-row flex-wrap gap-md items-center justify-between">
                <x-button type="button"
                          variant="ghost"
                          size="sm"
                          :tooltip="lexicon('tooltip_auth_BackToLogin', 'Return to login form')"
                          @click="view = 'login'">
                    &larr; {{ lexicon('btn_auth_BackToLogin', 'Back to Login') }}
                </x-button>
                <x-button type="submit"
                          variant="primary"
                          :tooltip="lexicon('tooltip_auth_SendResetLink', 'Send password reset link')">
                    {{ lexicon('btn_auth_SendResetLink', 'Send Reset Link') }}
                </x-button>
            </div>
        </form>

        @if($discordRecoveryEnabled)
            <form method="POST"
                  action="{{ route('password.discord_request') }}"
                  class="flex flex-col gap-sm w-full pt-4 border-t-panel"
                  x-data="ajaxForm"
                  @submit.prevent="submit">
                @csrf

                @if($antiBot['honeypot_enabled'])
                    <x-honeypot />
                @endif

                <span class="text-xs font-bold text-h uppercase text-wider">
                    <i class="bi bi-discord text-accent" aria-hidden="true"></i>
                    {{ lexicon('label_auth_DiscordRecoveryHeading', 'Cannot Receive Email? Request Discord-Assisted Recovery') }}
                </span>
                <span class="text-xs text-muted block">
                    {{ lexicon('msg_auth_DiscordRecoveryHint', 'Alert site staff via Discord so they can verify your identity and issue a temporary password or one-time reset link.') }}
                </span>

                <x-metadata name="email"
                            type="email"
                            id="discord_recovery_email"
                            :label="lexicon('label_common_EmailAddress', 'Account Email Address')"
                            :required="true"
                            autocomplete="username" />

                <x-metadata name="discord_handle"
                            type="text"
                            id="discord_recovery_handle"
                            :label="lexicon('label_auth_DiscordHandle', 'Your Discord Username (Optional)')"
                            :placeholder="lexicon('placeholder_auth_DiscordHandle', 'e.g. commander_jane')"
                            autocomplete="off" />

                @if($antiBot['qa_enabled'])
                    <x-metadata name="{{ \App\Http\Middleware\VerifyAntiBotGuard::QA_FIELD }}"
                                type="text"
                                id="auth_discord_recovery_antibot_qa"
                                :label="$antiBot['qa_question']"
                                :placeholder="lexicon('placeholder_Security_AntiBotAnswer', 'Enter your answer...')"
                                :required="true"
                                autocomplete="off" />
                @endif

                <div class="flex flex-row justify-end pt-2">
                    <x-button type="submit"
                              variant="secondary"
                              size="sm"
                              icon="bi-discord"
                              :tooltip="lexicon('tooltip_auth_RequestDiscordRecovery', 'Notify staff on Discord for manual password recovery')">
                        {{ lexicon('btn_auth_RequestDiscordRecovery', 'Request Staff Recovery') }}
                    </x-button>
                </div>
            </form>
        @endif
    </div>

    {{-- 4. TOTP / SINGLE-USE BACKUP CODE LOGIN CHALLENGE --}}
    <form method="POST"
          action="{{ route('login.mfa.verify') }}"
          class="flex flex-col gap-md w-full"
          x-show="view === 'mfa'"
          x-cloak
          @submit.prevent="verifyMfaChallenge()">
        @csrf

        <span class="text-sm text-muted block" x-text="mfaPromptMessage || i18n.totpPromptDefault"></span>

        <x-metadata name="code"
                    type="text"
                    id="auth_mfa_code"
                    xModel="mfaCode"
                    :label="lexicon('label_Security_MfaChallengeCode', 'Authenticator or Backup Code')"
                    :placeholder="lexicon('placeholder_Security_MfaChallengeCode', '000000 or XXXX-XXXX')"
                    :required="true"
                    autocomplete="one-time-code" />

        <span class="text-xs text-muted block">
            {{ lexicon('msg_Security_MfaBackupHint', 'Lost access to your authenticator app? Enter one of your 8-character single-use backup codes instead.') }}
        </span>

        <div class="border-t-actions pt-4 mt-2 flex flex-row flex-wrap gap-md items-center justify-between">
            <x-button type="button"
                      variant="ghost"
                      size="sm"
                      :tooltip="lexicon('tooltip_auth_BackToLogin', 'Return to login form')"
                      @click="backToLogin()">
                &larr; {{ lexicon('btn_auth_BackToLogin', 'Back to Login') }}
            </x-button>
            <x-button type="submit"
                      variant="primary"
                      icon="bi-shield-check"
                      :tooltip="lexicon('tooltip_auth_VerifyMfa', 'Verify your code and finish signing in')"
                      x-bind:disabled="isVerifyingMfa">
                <span x-show="!isVerifyingMfa">{{ lexicon('btn_auth_VerifyMfa', 'Verify & Sign In') }}</span>
                <span x-show="isVerifyingMfa" x-cloak>{{ lexicon('msg_Security_VerifyingCode', 'Verifying...') }}</span>
            </x-button>
        </div>
    </form>
</div>