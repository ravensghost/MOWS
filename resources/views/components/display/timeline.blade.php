{{-- resources/views/components/display/timeline.blade.php --}}
@props([
    'items' => [],
    'emptyText' => null,
])

<div {{ $attributes->merge(['class' => 'stack-md w-full']) }}>
    @if($slot->isNotEmpty())
        {{ $slot }}
    @elseif(empty($items))
        <x-empty type="collection" :message="$emptyText ?? lexicon('msg_common_NoTimelineEntries', 'No timeline entries recorded yet.')" />
    @else
        @foreach($items as $entry)
            <div class="bg-panel-sub border-panel border-rounded p-3 stack-xs">
                <div class="bar-between">
                    <span class="font-bold text-sm text-h">{{ (string) ($entry['title'] ?? '') }}</span>
                    @if(! empty($entry['date']))
                        <span class="text-xs font-mono text-muted">{{ (string) $entry['date'] }}</span>
                    @endif
                </div>
                @if(! empty($entry['body']))
                    <p class="text-xs text-p m-0">{{ (string) $entry['body'] }}</p>
                @endif
            </div>
        @endforeach
    @endif
</div>