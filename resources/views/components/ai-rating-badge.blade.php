{{-- resources/views/components/badge/ai-rating.blade.php --}}
@props([
    'rating' => null,
    'languageRatings' => null,
    'sexRatings' => null,
    'violenceRatings' => null,
    'icon' => null,
    'tooltip' => '',
])

@if($languageRatings !== null || $sexRatings !== null || $violenceRatings !== null)
    @php
        $resolvedLanguageRatings = $languageRatings ?? [];
        $resolvedSexRatings = $sexRatings ?? [];
        $resolvedViolenceRatings = $violenceRatings ?? [];
    @endphp
    <x-tab type="accordion" :title="lexicon('label_Folio_ToggleRatings', 'Toggle Content Ratings (L-S-V)')" :open="false" {{ $attributes }}>
        <div class="grid grid-cols-1 lg-grid-cols-3 gap-lg">
            <x-metadata type="select"
                        id="content_tier_l"
                        name="content_tier_l"
                        :label="lexicon('label_Folio_LanguageRating', 'Language (L) Rating')"
                        :tooltip="lexicon('tooltip_Folio_LanguageRating', 'Select the language maturity rating for this folio')"
                        required>
                <option value="">{{ lexicon('label_Folio_OptSelectRating', '-- Select Rating --') }}</option>
                @foreach($resolvedLanguageRatings as $tier)
                    <option value="{{ $tier->tier_level }}">{{ $tier->tier_title }}</option>
                @endforeach
            </x-metadata>

            <x-metadata type="select"
                        id="content_tier_s"
                        name="content_tier_s"
                        :label="lexicon('label_Folio_SexRating', 'Sex (S) Rating')"
                        :tooltip="lexicon('tooltip_Folio_SexRating', 'Select the sexual content maturity rating for this folio')"
                        required>
                <option value="">{{ lexicon('label_Folio_OptSelectRating', '-- Select Rating --') }}</option>
                @foreach($resolvedSexRatings as $tier)
                    <option value="{{ $tier->tier_level }}">{{ $tier->tier_title }}</option>
                @endforeach
            </x-metadata>

            <x-metadata type="select"
                        id="content_tier_v"
                        name="content_tier_v"
                        :label="lexicon('label_Folio_ViolenceRating', 'Violence (V) Rating')"
                        :tooltip="lexicon('tooltip_Folio_ViolenceRating', 'Select the violence maturity rating for this folio')"
                        required>
                <option value="">{{ lexicon('label_Folio_OptSelectRating', '-- Select Rating --') }}</option>
                @foreach($resolvedViolenceRatings as $tier)
                    <option value="{{ $tier->tier_level }}">{{ $tier->tier_title }}</option>
                @endforeach
            </x-metadata>
        </div>
    </x-tab>
@else
    @php
        $activeRating = $rating ?? (function_exists('rsv_rating') ? 'R-S-V ' . rsv_rating() : 'R0-S0-V0');
    @endphp
    <span @if($tooltip)
              x-tooltip="'{{ addslashes($tooltip) }}'"
              title="{{ $tooltip }}"
              aria-label="{{ $tooltip }}"
          @endif
          {{ $attributes->merge(['class' => 'inline-block p-badge border-rounded-pill text-xs font-bold uppercase text-wider whitespace-nowrap leading-none bg-badge-info text-accent border-info']) }}>
        @if($icon)
            <i class="bi {{ $icon }}" aria-hidden="true"></i>
        @endif
        <span>{{ $slot->isNotEmpty() ? $slot : $activeRating }}</span>
    </span>
@endif