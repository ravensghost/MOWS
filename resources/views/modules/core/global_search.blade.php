{{--
@ModuleManifest({
    "module_title": "Global Search Bar",
    "description": "Hero Global Search bar for placement in Content slots.",
    "fields": {
        "placeholder": { "type": "text", "label": "Search Placeholder", "default": "Search books, lore, and stories..." }
    }
})
--}}
@php
    $placeholder = (string) ($moduleSettings['placeholder'] ?? lexicon('placeholder_GlobalSearch_Hero', 'Search books, lore, and stories...'));
@endphp

<x-tab type="panel" icon="bi-search">
    <x-meta type="default" :ajax="false" :action="helper_url('/search')" method="GET">
        <div class="flex flex-row flex-wrap items-center gap-sm w-full">
            <div class="flex-grow">
                <x-metadata type="search"
                    name="q"
                    id="core-global-search-input"
                    :bare="true"
                    :placeholder="$placeholder"
                    :tooltip="lexicon('tooltip_GlobalSearch_Input', 'Search published site content')" />
            </div>
            <x-button type="submit" variant="primary" size="sm" icon="bi-search">
                {{ lexicon('btn_common_Search', 'Search') }}
            </x-button>
        </div>
    </x-meta>
</x-tab>