{{-- resources/views/components/modal/auth.blade.php --}}
@props([
    'backdropClass' => '',
])

@php
    $registrationLocked = in_array(
        strtolower(trim((string) ($globalSettings['registration_locked'] ?? '0'))),
        ['1', 'true', 'yes', 'enabled', 'on'],
        true
    );
@endphp

<div x-data="{ open: false, view: 'login', registrationLocked: {{ $registrationLocked ? 'true' : 'false' }} }"
     @open-auth.window="
         open = true;
         const requestedView = $event.detail?.view || 'login';
         view = (requestedView === 'register' && registrationLocked) ? 'login' : requestedView;
     "
     @close-auth.window="open = false"
     data-global-sync="auth-modal"
     class="relative">

    <div class="fixed inset-0 z-100 backdrop-bg backdrop-blur flex items-center justify-center p-4 {{ $backdropClass }}" x-cloak x-show="open">
        <div {{ $attributes->merge(['class' => 'bg-panel-body border-panel border-rounded shadow-lg w-full max-w-lg max-h-90vh flex flex-col overflow-hidden']) }}
             @click.outside="if (view !== 'mfa') { open = false; }">

            <div class="bg-panel-header text-h border-b-panel p-panel-header flex flex-row justify-between items-center gap-md">
                <div class="text-lg font-bold text-h flex flex-row items-center gap-sm">
                    <i class="bi bi-shield-lock text-accent" aria-hidden="true"></i>
                    <span x-show="view === 'login'">{{ lexicon('public_label_Login', 'Account Login') }}</span>
                    <span x-show="view === 'register'" x-cloak>{{ lexicon('public_label_Register', 'Create Account') }}</span>
                    <span x-show="view === 'forgot'" x-cloak>{{ lexicon('public_label_ForgotPassword', 'Reset Password') }}</span>
                    <span x-show="view === 'mfa'" x-cloak>{{ lexicon('public_label_MfaVerification', 'Two-Factor Verification') }}</span>
                </div>
                <button type="button"
                        @click="open = false"
                        class="text-muted bg-transparent hover-text-h cursor-pointer border-none"
                        title="{{ lexicon('tooltip_common_CloseModal', 'Close Modal') }}"
                        aria-label="{{ lexicon('tooltip_common_CloseModal', 'Close Modal') }}">
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>

            <div class="p-panel-body overflow-y-auto flex flex-col gap-md flex-grow">
                <x-meta type="auth" />
            </div>
        </div>
    </div>
</div>