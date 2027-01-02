{{-- resources/views/modules/satellite_directory.blade.php --}}
{{-- @ModuleManifest({ "name": "Satellite Network Directory", "description": "Polls allied MOWS sites via /api/engine/telemetry to display a live satellite directory.", "icon": "bi-globe2", "fields": { "title": { "type": "text", "label": "Module Title", "default": "Allied Satellite Directory" }, "satellite_urls": { "type": "textarea", "label": "Satellite Site URLs (Comma-separated)", "default": "" } } }) --}}
@php
    $rawOptions = $moduleSettings
        ?? $module?->pivot?->book_config
        ?? $module?->pivot?->instance_options
        ?? $widget?->pivot?->instance_options
        ?? [];
    $options = is_string($rawOptions) ? (json_decode($rawOptions, true) ?: []) : (is_array($rawOptions) ? $rawOptions : []);

    $rawTitle = trim((string) ($options['title'] ?? ''));
    $title = $rawTitle !== '' ? $rawTitle : lexicon('label_SatelliteDirectory_DefaultTitle', 'Allied Satellite Directory');
    $satellites = $satelliteDirectory ?? $fleetDirectory ?? [];
@endphp

<x-tab type="accordion"
       :title="$title"
       icon="bi-globe2"
       :open="true">
    @if(empty($satellites))
        <div class="bg-panel-sub border-dashed-panel border-rounded p-panel-body text-center">
            <span class="text-sm text-muted font-italic">{{ lexicon('msg_SatelliteDirectory_Empty', 'No allied satellite portals are currently connected.') }}</span>
        </div>
    @else
        <div class="grid grid-cols-1 md-grid-cols-2 gap-md w-full">
            @foreach($satellites as $satellite)
                <x-tab type="sub"
                       :title="$satellite['unit_designation'] ?? lexicon('label_common_UnknownUnit', 'Allied Portal')"
                       icon="bi-broadcast-pin">
                    <x-slot:top>
                        <x-badge type="ai-rating"
                                 :rating="$satellite['ai_rating'] ?? 'R0-S0-V0'"
                                 :tooltip="lexicon('tooltip_SatelliteDirectory_AiRating', 'Satellite AI & Content Rating')" />
                    </x-slot:top>

                    <div class="flex flex-col gap-xs text-xs text-muted">
                        @if(! empty($satellite['unit_class']))
                            <span><strong class="text-h">{{ lexicon('label_SatelliteDirectory_Class', 'Classification:') }}</strong> {{ $satellite['unit_class'] }}</span>
                        @endif
                        @if(! empty($satellite['era_setting']))
                            <span><strong class="text-h">{{ lexicon('label_SatelliteDirectory_Era', 'Era / Setting:') }}</strong> {{ $satellite['era_setting'] }}</span>
                        @endif
                    </div>

                    @if(! empty($satellite['url']))
                        <div class="border-t-actions pt-2 flex flex-row justify-end">
                            <x-button :href="$satellite['url']"
                                      target="_blank"
                                      rel="noopener noreferrer"
                                      variant="ghost"
                                      size="sm"
                                      icon="bi-box-arrow-up-right"
                                      :tooltip="lexicon('tooltip_SatelliteDirectory_VisitSim', 'Open allied portal in a new tab')">
                                {{ lexicon('btn_SatelliteDirectory_HailUnit', 'Visit Portal') }}
                            </x-button>
                        </div>
                    @endif
                </x-tab>
            @endforeach
        </div>
    @endif
</x-tab>