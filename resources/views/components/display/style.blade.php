{{-- resources/views/components/display/style.blade.php --}}
@props([
    'title' => '',
    'swatches' => [],
    'fontFamily' => null,
])

<div {{ $attributes->merge(['class' => 'bg-panel-sub border-panel border-rounded p-4 stack-sm w-full']) }}>
    @if($title !== '')
        <span class="text-sm font-bold text-h">{{ $title }}</span>
    @endif

    @if(! empty($swatches))
        <div class="cluster-xs">
            @foreach($swatches as $swatchLabel => $hex)
                <x-badge type="pill" variant="muted">
                    {{ is_string($swatchLabel) ? $swatchLabel.': ' : '' }}{{ (string) $hex }}
                </x-badge>
            @endforeach
        </div>
    @endif

    @if($fontFamily)
        <span class="text-xs text-muted font-mono">{{ $fontFamily }}</span>
    @endif

    @if($slot->isNotEmpty())
        {{ $slot }}
    @endif
</div>