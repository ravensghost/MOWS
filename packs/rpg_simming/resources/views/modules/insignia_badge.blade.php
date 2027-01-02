{{-- resources/views/modules/insignia_badge.blade.php --}}
{{-- @ModuleManifest({ "name": "Insignia Badge", "description": "Displays a standalone insignia badge.", "icon": "bi-shield-check", "fields": { "insignia_catalogue": { "type": "text", "label": "Insignia Catalogue Folder", "default": "DefaultSet" }, "base_colour": { "type": "text", "label": "Base Colour (Hex)", "default": "#1a1a1aFF" }, "division_colour": { "type": "text", "label": "Division Colour (Hex)", "default": "#ffffffFF" }, "mid_layer_mode": { "type": "dropdown", "label": "Mid Layer Mode", "options": {"css": "CSS Class", "image": "Image"}, "default": "css" }, "mid_layer_asset": { "type": "text", "label": "Mid Layer Asset / Modifier", "default": "" }, "top_layer_mode": { "type": "dropdown", "label": "Top Layer Mode", "options": {"css": "CSS Class", "image": "Image"}, "default": "image" }, "top_layer_asset": { "type": "text", "label": "Top Layer Asset / Modifier", "default": "default.png" } } }) --}}
@php
    $rawOptions = $moduleSettings
        ?? $module?->pivot?->book_config
        ?? [];
    $options = is_string($rawOptions) ? (json_decode($rawOptions, true) ?: []) : (is_array($rawOptions) ? $rawOptions : []);

    $insigniaCatalogue = trim((string) ($options['insignia_catalogue'] ?? 'DefaultSet'));
    $baseLayer = trim((string) ($options['base_colour'] ?? '#1a1a1aFF'));
    $divisionColour = trim((string) ($options['division_colour'] ?? '#ffffffFF'));

    $midLayerMode = trim((string) ($options['mid_layer_mode'] ?? 'css'));
    $midLayerAsset = trim((string) ($options['mid_layer_asset'] ?? ''));

    $topLayerMode = trim((string) ($options['top_layer_mode'] ?? 'image'));
    $topLayerAsset = trim((string) ($options['top_layer_asset'] ?? 'default.png'));

    $skin = $activeSkin?->directory_name ?? ($skinSettings['active_skin'] ?? 'default');
@endphp

<x-tab type="panel">
    <div class="flex items-center justify-center p-2 w-full">
        <x-badge type="insignia"
                 :insigniaCatalogue="$insigniaCatalogue"
                 :baseLayer="$baseLayer"
                 :divisionColour="$divisionColour"
                 :midLayerMode="$midLayerMode"
                 :midLayerAsset="$midLayerMode === 'image' ? $midLayerAsset : null"
                 :midLayerModifier="$midLayerMode === 'css' ? $midLayerAsset : ''"
                 :topLayerMode="$topLayerMode"
                 :topLayerAsset="$topLayerMode === 'image' ? $topLayerAsset : null"
                 :topLayerModifier="$topLayerMode === 'css' ? $topLayerAsset : ''"
                 :skin="$skin"
                 :tooltip="lexicon('tooltip_common_CharacterRank', 'Persona Insignia')" />
    </div>
</x-tab>