{{-- resources/views/components/page-action/pagination.blade.php --}}
@props([
    'paginator' => null,
])

@if($paginator && method_exists($paginator, 'hasPages') && $paginator->hasPages())
    <div {{ $attributes->merge(['class' => 'pt-2 bar-between w-full']) }}>
        <span class="text-xs text-muted">
            {{ lexicon('label_common_ShowingPage', 'Page') }} {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}
            ({{ $paginator->total() }} {{ lexicon('label_common_TotalRecords', 'records') }})
        </span>

        <div class="cluster-xs">
            @if($paginator->previousPageUrl())
                <x-button href="{{ $paginator->previousPageUrl() }}"
                    variant="secondary"
                    size="sm"
                    icon="bi-chevron-left"
                    :tooltip="lexicon('tooltip_common_PreviousPage', 'Go to previous page')">
                    {{ lexicon('btn_common_Previous', 'Previous') }}
                </x-button>
            @endif

            @if($paginator->nextPageUrl())
                <x-button href="{{ $paginator->nextPageUrl() }}"
                    variant="secondary"
                    size="sm"
                    icon="bi-chevron-right"
                    :tooltip="lexicon('tooltip_common_NextPage', 'Go to next page')">
                    {{ lexicon('btn_common_Next', 'Next') }}
                </x-button>
            @endif
        </div>
    </div>
@endif