{{-- resources/views/components/display/richtext.blade.php --}}
<div {{ $attributes->merge(['class' => 'text-sm text-p leading-relaxed tiptap-content w-full']) }}>
    {{ $slot }}
</div>