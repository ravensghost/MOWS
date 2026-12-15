{{-- resources/views/components/modal.blade.php --}}
@props([
    'type' => null,
    'show' => 'open',
    'onClose' => null,
    'maxWidth' => 'max-w-lg',
    'closeOnOutside' => true,
    'backdropClass' => '',
    'activeBooks' => null,
    'allCharacters' => [],
    'languageRatings' => [],
    'sexRatings' => [],
    'violenceRatings' => [],
    'systemPage' => null,
    'myCharacters' => [],
    'users' => null,
    'characters' => [],
    'threads' => null,
])

@php
    if ($type === null) {
        if ($threads !== null || $users !== null) {
            $type = 'correspondence';
        } elseif ($activeBooks !== null) {
            $type = 'folio';
        } else {
            $type = 'default';
        }
    }

    $resolvedWidth = match($maxWidth) {
        '4xl', 'max-w-4xl' => 'max-w-4xl',
        'lg', 'max-w-lg' => 'max-w-lg',
        default => $maxWidth,
    };

    $closeExpression = $onClose ?? ($show . ' = false');
@endphp

@switch($type)
    @case('auth')
        <x-modal.auth :backdrop-class="$backdropClass" {{ $attributes }} />
        @break

    @case('correspondence')
    @case('messenger')
    @case('message')
        <x-modal.correspondence
            :threads="$threads"
            :users="$users"
            :characters="$characters"
            :my-characters="$myCharacters"
            :backdrop-class="$backdropClass"
            {{ $attributes }} />
        @break

    @case('folio')
        <x-modal.folio
            :active-books="$activeBooks"
            :all-characters="$allCharacters"
            :language-ratings="$languageRatings"
            :sex-ratings="$sexRatings"
            :violence-ratings="$violenceRatings"
            :backdrop-class="$backdropClass"
            {{ $attributes }} />
        @break

    @case('persona')
    @case('npc-summary')
        <x-modal.persona
            :show="$show"
            :close-expression="$closeExpression"
            :resolved-width="$resolvedWidth"
            :close-on-outside="$closeOnOutside"
            :backdrop-class="$backdropClass"
            {{ $attributes }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
            @if(isset($bottom))
                <x-slot:bottom>{{ $bottom }}</x-slot:bottom>
            @endif
        </x-modal.persona>
        @break

    @case('ai-system')
    @case('portrait-forge')
        <x-modal.ai-system
            :show="$show"
            :close-expression="$closeExpression"
            :resolved-width="$resolvedWidth"
            :close-on-outside="$closeOnOutside"
            :backdrop-class="$backdropClass"
            {{ $attributes }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
            @if(isset($bottom))
                <x-slot:bottom>{{ $bottom }}</x-slot:bottom>
            @endif
        </x-modal.ai-system>
        @break

    @case('default')
    @default
        <x-modal.default
            :show="$show"
            :close-expression="$closeExpression"
            :resolved-width="$resolvedWidth"
            :close-on-outside="$closeOnOutside"
            :backdrop-class="$backdropClass"
            {{ $attributes }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
            @if(isset($bottom))
                <x-slot:bottom>{{ $bottom }}</x-slot:bottom>
            @endif
        </x-modal.default>
@endswitch