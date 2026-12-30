{{-- resources/views/components/empty/loading.blade.php --}}
@props([
    'icon' => null,
    'message' => null,
])

<div {{ $attributes->merge(['class' => 'p-6 text-center text-muted font-italic flex flex-col items-center justify-center gap-xs']) }}
     role="status"
     aria-live="polite">
    <i class="bi {{ $icon ?? 'bi-arrow-repeat' }} text-2xl text-accent animate-spin-base" aria-hidden="true"></i>
    <span class="text-sm">
        {{ $slot->isNotEmpty() ? $slot : ($message ?? lexicon('msg_common_Loading', 'Loading...')) }}
    </span>
</div>