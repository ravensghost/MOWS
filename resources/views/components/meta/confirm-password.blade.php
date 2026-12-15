{{-- resources/views/components/meta/confirm-password.blade.php --}}
<div {{ $attributes->merge(['class' => 'flex flex-col gap-md w-full']) }}>
    <span class="text-sm text-muted block">
        {{ lexicon('msg_auth_ConfirmPasswordPrompt', 'Please confirm your password before continuing.') }}
    </span>

    <form method="POST"
          action="{{ route('password.confirm') }}"
          x-data="ajaxForm"
          @submit.prevent="submit"
          class="flex flex-col gap-md w-full">
        @csrf
        <x-metadata name="password"
                    type="password"
                    :label="lexicon('label_common_Password', 'Password')"
                    :required="true"
                    autocomplete="current-password" />

        <div class="border-t-actions pt-4 mt-2 flex flex-row flex-wrap items-center justify-end gap-sm">
            <x-button type="submit"
                      variant="primary"
                      :tooltip="lexicon('tooltip_auth_ConfirmPassword', 'Confirm your password to proceed')">
                {{ lexicon('btn_common_Confirm', 'Confirm') }}
            </x-button>
        </div>
    </form>
</div>