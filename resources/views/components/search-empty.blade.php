{{-- resources/views/components/empty/search.blade.php --}}
@props([
    'icon' => null,
    'message' => null,
])

<div {{ $attributes->merge(['class' => 'p-6 text-center text-muted font-italic flex flex-col items-center justify-center gap-xs']) }}>
    <i class="bi {{ $icon ?? 'bi-search' }} text-2xl text-muted" aria-hidden="true"></i>
    <span class="text-sm">
        {{ $slot->isNotEmpty() ? $slot : ($message ?? lexicon('msg_common_NoSearchMatches', 'No entries match your filter.')) }}
    </span>
</div>