{{-- resources/views/components/page-action/bar.blade.php --}}
@props([
    'search' => false,
    'searchId' => 'page-search-input',
    'searchPlaceholder' => null,
    'exportUrl' => null,
    'templateUrl' => null,
    'importClick' => null,
    'helpSlug' => null,
])

@php
    $hasSearch = $search !== false && $search !== null && $search !== '';
    $searchModel = is_string($search) ? $search : 'searchQuery';
    $resolvedPlaceholder = $searchPlaceholder ?? lexicon('label_common_SearchPlaceholder', 'Search...');
    $hasDataMenu = (bool) ($exportUrl || $templateUrl || $importClick);
@endphp

<div {{ $attributes->merge(['class' => 'bg-panel-body border-panel border-rounded shadow-panel p-3 flex flex-row flex-wrap items-center justify-between gap-md']) }}>
    <div class="flex flex-row flex-wrap items-center gap-sm flex-grow md-w-64">
        @if($hasSearch)
            <div class="flex-grow md-w-64">
                <label for="{{ $searchId }}" class="sr-only">
                    {{ $resolvedPlaceholder }}
                </label>
                <x-metadata type="search"
                            :id="$searchId"
                            :name="$searchId"
                            :bare="true"
                            :xModel="$searchModel"
                            :placeholder="$resolvedPlaceholder"
                            :tooltip="lexicon('tooltip_common_FilterItems', 'Instantaneously filter records using fuzzy search')" />
            </div>
        @endif

        @if(isset($filters))
            {{ $filters }}
        @endif
    </div>

    <div class="flex flex-row flex-wrap items-center justify-end gap-sm">
        @if($hasDataMenu)
            <div class="relative"
                 x-data="{ dataOpen: false }"
                 @click.outside="dataOpen = false"
                 @keydown.escape.window="dataOpen = false">
                <x-button type="button"
                          variant="secondary"
                          size="sm"
                          icon="bi-database"
                          :tooltip="lexicon('tooltip_common_DataMenu', 'Import, export, or download a blank JSON template')"
                          @click="dataOpen = !dataOpen"
                          ::aria-expanded="dataOpen.toString()">
                    <span>{{ lexicon('btn_common_Data', 'Data') }}</span>
                    <i class="bi bi-chevron-down text-xs" aria-hidden="true"></i>
                </x-button>

                <div x-show="dataOpen"
                     x-collapse
                     x-cloak
                     class="bg-panel-body border-panel border-rounded shadow-panel flex flex-col absolute z-100 w-48 overflow-hidden mt-1">
                    @if($importClick)
                        <button type="button"
                                class="w-full text-left p-3 bg-transparent text-p border-none hover-bg-panel-hover hover-text-h cursor-pointer flex flex-row items-center gap-sm text-xs font-bold transition-colors"
                                @click="dataOpen = false; {{ $importClick }}">
                            <i class="bi bi-upload text-accent" aria-hidden="true"></i>
                            <span>{{ lexicon('btn_common_Import', 'Import JSON') }}</span>
                        </button>
                    @endif

                    @if($exportUrl)
                        <a href="{{ $exportUrl }}"
                           class="w-full text-left p-3 text-p hover-bg-panel-hover hover-text-h no-underline flex flex-row items-center gap-sm text-xs font-bold transition-colors"
                           @click="dataOpen = false">
                            <i class="bi bi-download text-accent" aria-hidden="true"></i>
                            <span>{{ lexicon('btn_common_Export', 'Export JSON') }}</span>
                        </a>
                    @endif

                    @if($templateUrl)
                        <a href="{{ $templateUrl }}"
                           class="w-full text-left p-3 text-p hover-bg-panel-hover hover-text-h no-underline flex flex-row items-center gap-sm text-xs font-bold transition-colors"
                           @click="dataOpen = false">
                            <i class="bi bi-filetype-json text-accent" aria-hidden="true"></i>
                            <span>{{ lexicon('btn_common_BlankTemplate', 'Blank Template') }}</span>
                        </a>
                    @endif
                </div>
            </div>
        @endif

        {{ $slot }}

        @if($helpSlug)
            @php
                $masterBase = rtrim((string) setting('master_url', 'https://mows.download'), '/');
                $helpUrl = $masterBase.'/manual/'.ltrim((string) $helpSlug, '/');
            @endphp
            <x-button :href="$helpUrl"
                target="_blank"
                rel="noopener noreferrer"
                variant="ghost"
                size="sm"
                icon="bi-question-circle"
                :tooltip="lexicon('tooltip_common_OpenHelpManual', 'Open Help Manual for this page in a new tab')" />
        @endif
    </div>
</div>