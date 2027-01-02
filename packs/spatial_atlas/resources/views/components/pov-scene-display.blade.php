{{-- resources/views/components/display/pov-scene.blade.php --}}
<div {{ $attributes->merge(['class' => 'flex items-center justify-center p-3 drop-shadow-badge w-full']) }}>
    {{ $slot }}
</div>