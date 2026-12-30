{{-- resources/views/components/tab/tabs.blade.php --}}
@props([
    'activeTab' => null,
    'tabs' => [],
    'headerClass' => '',
    'sortable' => false,
    'sortableUrl' => null,
    'sortField' => 'sort_order',
    'persistKey' => null,
])

@php
    $persistKeyValue = is_string($persistKey) && trim($persistKey) !== ''
        ? trim($persistKey)
        : null;
    $resolvedActiveTab = $activeTab !== null && trim((string) $activeTab) !== ''
        ? (string) $activeTab
        : null;
    $validTabKeys = ! empty($tabs) && is_array($tabs)
        ? array_values(array_map('strval', array_keys($tabs)))
        : [];
    $validTabKeysJs = '['.implode(', ', array_map(static fn (string $k): string => "'".addslashes($k)."'", $validTabKeys)).']';
@endphp

<div {{ $attributes->merge(['class' => 'bg-panel-body border-panel border-rounded shadow-panel overflow-hidden flex flex-col w-full']) }}
    @if($resolvedActiveTab !== null)
        @if($persistKeyValue !== null)
            x-data="{ activeTab: $persist('{{ addslashes($resolvedActiveTab) }}').as('{{ addslashes($persistKeyValue) }}') }"
            @if(! empty($validTabKeys))
                x-init="if (!{{ $validTabKeysJs }}.includes(String(activeTab))) { activeTab = '{{ addslashes($resolvedActiveTab) }}'; }"
            @endif
        @else
            x-data="{ activeTab: '{{ addslashes($resolvedActiveTab) }}' }"
        @endif
    @endif>
    <div class="bg-panel-header border-b-panel p-2 flex flex-row flex-wrap items-center justify-between gap-sm {{ $headerClass }}">
        <div class="flex flex-row flex-wrap items-center gap-xs" role="tablist">
            @if($sortable)
                <i class="bi bi-grip-vertical text-muted cursor-pointer"
                    data-sortable-handle
                    aria-hidden="true"></i>
            @endif
            @if(! empty($tabs))
                @foreach($tabs as $tabKey => $tabLabel)
                    <button type="button"
                        role="tab"
                        :aria-selected="activeTab === '{{ addslashes((string) $tabKey) }}'"
                        @click="activeTab = '{{ addslashes((string) $tabKey) }}'"
                        :class="activeTab === '{{ addslashes((string) $tabKey) }}' ? 'bg-primary text-h border-accent' : 'bg-transparent text-muted hover-bg-panel-hover hover-text-h'"
                        class="p-btn-sm text-xs font-bold border-rounded-sm cursor-pointer transition-colors">
                        {{ $tabLabel }}
                    </button>
                @endforeach
            @elseif(isset($top))
                {{ $top }}
            @endif
        </div>
        @if(! empty($tabs) && isset($top))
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