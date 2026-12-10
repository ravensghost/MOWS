{{-- resources/views/modules/insignia_badge.blade.php --}}
{{-- @ModuleManifest({ "name": "Insignia Badge", "description": "Displays a standalone insignia badge.", "icon": "bi-shield-check", "fields": { "insignia_catalogue": { "type": "text", "label": "Insignia Catalogue Folder", "default": "DefaultSet" }, "base_colour": { "type": "text", "label": "Base Colour (Hex)", "default": "#1a1a1aFF" }, "division_colour": { "type": "text", "label": "Division Colour (Hex)", "default": "#ffffffFF" }, "mid_type": { "type": "dropdown", "label": "Mid Type", "options": {"css": "CSS Class", "image": "Image"}, "default": "css" }, "mid_asset": { "type": "text", "label": "Mid Asset", "default": "" }, "top_type": { "type": "dropdown", "label": "Top Type", "options": {"css": "CSS Class", "image": "Image"}, "default": "image" }, "top_asset": { "type": "text", "label": "Top Asset", "default": "default.png" } } }) --}}
@php
    $rawOptions = $moduleSettings
        ?? $module?->pivot?->book_config
        ?? $module?->pivot?->instance_options
        ?? $widget?->pivot?->instance_options
        ?? [];
    $options = is_string($rawOptions) ? (json_decode($rawOptions, true) ?: []) : (is_array($rawOptions) ? $rawOptions : []);

    $insigniaCatalogue = trim((string) ($options['insignia_catalogue'] ?? $options['rank_set'] ?? 'DefaultSet'));
    $baseLayer = trim((string) ($options['base_colour'] ?? $options['base_color'] ?? '#1a1a1aFF'));
    $divisionColour = trim((string) ($options['division_colour'] ?? $options['dept_color'] ?? '#ffffffFF'));

    $midType = trim((string) ($options['mid_type'] ?? 'css'));
    $midAsset = trim((string) ($options['mid_asset'] ?? ''));

    $topType = trim((string) ($options['top_type'] ?? 'image'));
    $topAsset = trim((string) ($options['top_asset'] ?? 'default.png'));

    $skin = $activeSkin?->directory_name ?? ($skinSettings['active_skin'] ?? 'default');
@endphp

<x-tab type="panel">
    <div class="flex items-center justify-center p-2 w-full">
        <x-badge type="insignia"
                 :insigniaCatalogue="$insigniaCatalogue"
                 :baseLayer="$baseLayer"
                 :divisionColour="$divisionColour"
                 :midLayerMode="$midType"
                 :midLayerAsset="$midType === 'image' ? $midAsset : null"
                 :midLayerModifier="$midType === 'css' ? $midAsset : ''"
                 :topLayerMode="$topType"
                 :topLayerAsset="$topType === 'image' ? $topAsset : null"
                 :topLayerModifier="$topType === 'css' ? $topAsset : ''"
                 :skin="$skin"
                 :tooltip="lexicon('tooltip_common_CharacterRank', 'Persona Insignia')" />
    </div>
</x-tab>