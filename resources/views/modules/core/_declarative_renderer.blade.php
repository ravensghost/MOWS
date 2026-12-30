{{-- resources/views/modules/core/_declarative_renderer.blade.php --}}
@php
    $blueprint = is_array($blueprint ?? null) ? $blueprint : [];
    $blocks = is_array($blueprint['blocks'] ?? null) ? $blueprint['blocks'] : [];
    $records = is_array($records ?? null) ? $records : [];
    $moduleTitle = (string) ($moduleSettings['title'] ?? $blueprint['title'] ?? '');
@endphp

<x-tab type="panel" :title="$moduleTitle !== '' ? $moduleTitle : null" :icon="$blueprint['icon'] ?? null">
    <div class="stack-md">
        @foreach($blocks as $block)
            @php
                $blockType = strtolower((string) ($block['type'] ?? 'text'));
            @endphp

            @switch($blockType)
                @case('heading')
                    <h3 class="text-lg font-bold text-h m-0">{{ (string) ($block['content'] ?? '') }}</h3>
                    @break

                @case('text')
                    <p class="text-sm text-p m-0">{{ (string) ($block['content'] ?? '') }}</p>
                    @break

                @case('badge')
                    <div class="cluster-xs">
                        <x-badge type="pill" :variant="(string) ($block['variant'] ?? 'info')" :icon="$block['icon'] ?? null">
                            {{ (string) ($block['content'] ?? '') }}
                        </x-badge>
                    </div>
                    @break

                @case('alert')
                    <x-alert :type="(string) ($block['variant'] ?? 'info')" :title="$block['title'] ?? null">
                        {{ (string) ($block['content'] ?? '') }}
                    </x-alert>
                    @break

                @case('list')
                    @if(empty($records))
                        <x-empty type="collection" :message="(string) ($block['empty_text'] ?? lexicon('msg_common_NoRecords', 'No records available.'))" />
                    @else
                        <div class="stack-xs">
                            @foreach($records as $record)
                                @php
                                    $itemTitle = (string) ($record[$block['title_key'] ?? 'title'] ?? '');
                                    $itemMeta = (string) ($record[$block['meta_key'] ?? 'meta'] ?? '');
                                    $itemUrl = isset($record[$block['url_key'] ?? 'url']) ? (string) $record[$block['url_key'] ?? 'url'] : null;
                                @endphp
                                <x-tab type="sub" layout="row">
                                    @if($itemUrl)
                                        <x-link :href="$itemUrl" class="font-bold text-sm text-h">{{ $itemTitle }}</x-link>
                                    @else
                                        <span class="font-bold text-sm text-h">{{ $itemTitle }}</span>
                                    @endif
                                    @if($itemMeta !== '')
                                        <span class="text-xs text-muted">{{ $itemMeta }}</span>
                                    @endif
                                </x-tab>
                            @endforeach
                        </div>
                    @endif
                    @break
            @endswitch
        @endforeach
    </div>
</x-tab>