{{-- resources/views/components/display/portrait-canvas.blade.php --}}
<div {{ $attributes->merge(['class' => 'flex items-center justify-center p-3 drop-shadow-badge w-full']) }}>
    {{ $slot }}
</div>