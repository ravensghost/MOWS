{{-- resources/views/components/modal/default.blade.php --}}
@props([
    'show' => 'open',
    'closeExpression' => 'open = false',
    'resolvedWidth' => 'max-w-lg',
    'closeOnOutside' => true,
    'backdropClass' => '',
])

<div class="fixed inset-0 z-100 backdrop-bg backdrop-blur flex items-center justify-center p-4 {{ $backdropClass }}" x-cloak x-show="{{ $show }}">
    <div {{ $attributes->merge(['class' => 'bg-panel-body border-panel border-rounded shadow-lg w-full max-h-90vh flex flex-col overflow-hidden ' . $resolvedWidth]) }}
         @if($closeOnOutside) @click.outside="{{ $closeExpression }}" @endif>

        @if(isset($top))
            <div class="bg-panel-header text-h border-b-panel p-panel-header flex flex-row justify-between items-center gap-md">
                <div class="text-lg font-bold text-h flex flex-row items-center gap-sm">
                    {{ $top }}
                </div>
                <button type="button"
                        @click="{{ $closeExpression }}"
                        class="text-muted bg-transparent hover-text-h cursor-pointer border-none text-xl font-bold leading-none p-1"
                        title="{{ lexicon('tooltip_common_CloseModal', 'Close Modal') }}"
                        aria-label="{{ lexicon('tooltip_common_CloseModal', 'Close Modal') }}">&times;</button>
            </div>
        @endif

        <div class="p-panel-body overflow-y-auto flex flex-col gap-md flex-grow">
            {{ $slot }}
        </div>

        @if(isset($bottom))
            <div class="bg-panel-sub border-t-actions p-4 flex flex-row flex-wrap justify-end items-center gap-sm">
                {{ $bottom }}
            </div>
        @endif
    </div>
</div>