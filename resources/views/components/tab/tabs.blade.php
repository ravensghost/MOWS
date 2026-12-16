{{-- resources/views/components/tab/tabs.blade.php --}}
@props([
    'activeTab' => null,
    'tabs' => [],
    'headerClass' => '',
    'sortable' => false,
    'sortableUrl' => null,
    'sortField' => 'sort_order',
])

<div {{ $attributes->merge(['class' => 'bg-panel-body border-panel border-rounded shadow-panel overflow-hidden flex flex-col w-full']) }}
     @if($activeTab) x-data="{ activeTab: @js($activeTab) }" @endif>
    <div class="bg-panel-header border-b-panel p-2 flex flex-row flex-wrap items-center justify-between gap-sm {{ $headerClass }}">
        <div class="flex flex-row flex-wrap items-center gap-xs">
            @if($sortable)
                <i class="bi bi-grip-vertical text-muted cursor-pointer"
                   data-sortable-handle
                   aria-hidden="true"></i>
            @endif
            @if(!empty($tabs))
                @foreach($tabs as $tabKey => $tabLabel)
                    <button type="button"
                            @click="activeTab = '{{ $tabKey }}'"
                            :class="activeTab === '{{ $tabKey }}' ? 'bg-primary text-h border-accent' : 'bg-transparent text-muted hover-bg-panel-hover hover-text-h'"
                            class="p-btn-sm text-xs font-bold border-rounded-sm cursor-pointer transition-colors">
                        {{ $tabLabel }}
                    </button>
                @endforeach
            @elseif(isset($top))
                {{ $top }}
            @endif
        </div>
        @if(!empty($tabs) && isset($top))
            <div class="flex flex-row flex-wrap items-center gap-sm">
                {{ $top }}
            </div>
        @endif
    </div>
    <div @if($sortableUrl) x-data="sortableHelper(@js($sortableUrl), @js($sortField))" @endif
         class="p-panel-body flex flex-col gap-md flex-grow">
        {{ $slot }}
    </div>
</div>