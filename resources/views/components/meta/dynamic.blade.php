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
@endphp

<form method="POST"
      action="{{ $resolvedAction }}"
      x-data="ajaxForm"
      x-ref="dynamicForm"
      @submit.prevent="submit"
      data-loading-title="{{ $loadingTitle ?? lexicon('msg_common_SubmittingForm', 'Submitting form...') }}"
      {{ $attributes->merge(['class' => 'flex flex-col gap-md w-full']) }}>
    @csrf

    {{-- [FUTURE: 5.3A.2 | VerifyAntiBotGuard] Render dynamic form anti-bot fields here --}}

    @forelse($resolvedFields as $field)
        <x-metadata type="dynamic" :field="$field" />
    @empty
        <x-empty type="collection"
                 :message="lexicon('msg_common_FormEmpty', 'This form has no fields assigned to it yet.')" />
    @endforelse

    @if($targetIdentifier === 'application' || (int) $targetIdentifier === 25)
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