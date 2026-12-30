{{-- resources/views/components/modal/ai-system.blade.php --}}
@props([
    'show' => 'open',
    'closeExpression' => 'open = false',
    'resolvedWidth' => 'max-w-4xl',
    'closeOnOutside' => true,
    'backdropClass' => '',
])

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