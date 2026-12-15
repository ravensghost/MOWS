{{-- resources/views/components/display/badge.blade.php --}}
<div {{ $attributes->merge(['class' => 'flex items-center justify-center p-3 drop-shadow-badge w-full']) }}>
    {{ $slot }}
</div>