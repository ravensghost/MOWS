{{-- resources/views/components/meta/dynamic.blade.php --}}
@props([
    'action' => '',
    'loadingTitle' => null,
    'form' => null,
    'fields' => null,
    'activeMode' => null,
])

@php
    $targetIdentifier = $activeMode ?? ($form->id ?? '');
    $resolvedAction = $action ?: "/form/submit/{$targetIdentifier}";
    $resolvedFields = $fields ?? ($form?->id
        ? \App\Models\Metadata::where('linked_metadata', $form->id)
            ->where('is_visible', true)
            ->orderBy('metadata_sort_order')
            ->get()
        : collect());
    $antiBot = \App\Http\Middleware\VerifyAntiBotGuard::getFormContext();
@endphp

<form method="POST"
      action="{{ $resolvedAction }}"
      x-data="ajaxForm"
      x-ref="dynamicForm"
      @submit.prevent="submit"
      data-loading-title="{{ $loadingTitle ?? lexicon('msg_common_SubmittingForm', 'Submitting form...') }}"
      {{ $attributes->merge(['class' => 'flex flex-col gap-md w-full']) }}>
    @csrf

    @if($antiBot['honeypot_enabled'])
        <div class="hidden" aria-hidden="true">
            <input type="text"
                   name="{{ \App\Http\Middleware\VerifyAntiBotGuard::HONEYPOT_FIELD }}"
                   value=""
                   tabindex="-1"
                   autocomplete="off">
        </div>
        <input type="hidden"
               name="{{ \App\Http\Middleware\VerifyAntiBotGuard::TIMESTAMP_FIELD }}"
               value="{{ $antiBot['token'] }}">
    @endif

    @forelse($resolvedFields as$field)
        <x-metadata type="dynamic" :field="$field" />
    @empty
        <x-empty type="collection"
            :message="lexicon('msg_common_FormEmpty', 'This form has no fields assigned to it yet.')" />
    @endforelse

    @if($antiBot['qa_enabled'] && count($resolvedFields) > 0)
        <div class="pt-2 border-t-panel">
            <x-metadata name="{{ \App\Http\Middleware\VerifyAntiBotGuard::QA_FIELD }}"
                type="text"
                id="dynamic_form_antibot_qa"
                :label="$antiBot['qa_question']"
                :placeholder="lexicon('placeholder_Security_AntiBotAnswer', 'Enter your answer...')"
                :required="true"
                autocomplete="off" />
        </div>
    @endif

    @if($targetIdentifier === 'application' \vert{}\vert{} (int)$targetIdentifier === 25)
        @php
            $minimumJoiningAge = max(13, (int) ($globalSettings['minimum_joining_age'] ?? 13));
        @endphp

        <div class="flex flex-col gap-sm pt-2 border-t-panel">
            <x-metadata name="age_confirmed"
                type="checkbox"
                id="petition_age_confirmed"
                :label="lexicon('label_Auth_ConfirmAge', 'I confirm that I am at least ' . $minimumJoiningAge . ' years of age.')"
                :required="true" />

            <x-metadata name="terms_accepted"
                type="checkbox"
                id="petition_terms_accepted"
                :label="lexicon('label_Auth_AcceptTerms', 'I accept the Terms of Service and Privacy Policy.')"
                :required="true" />
        </div>
    @endif

    @if(count($resolvedFields) > 0)
        <div class="border-t-actions pt-4 mt-2 flex flex-row flex-wrap items-center justify-end gap-sm">
            @if(isset($bottom))
                {{ $bottom }}
            @else
                <x-button type="submit"
                    variant="primary"
                    :tooltip="lexicon('tooltip_common_SubmitForm', 'Submit this form')">
                    {{ lexicon('btn_common_Submit', 'Submit') }}
                </x-button>
            @endif
        </div>
    @endif
</form>