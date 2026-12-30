{{--
@ModuleManifest({
    "module_title": "Site Stats Pulse",
    "description": "Cached public community pulse counter strip adapting automatically to active packages.",
    "fields": {
        "title": { "type": "text", "label": "Panel Heading", "default": "Community Pulse" }
    }
})
--}}
@php
    $stats = \Illuminate\Support\Facades\Cache::remember('site_stats_summary', 300, static function (): array {
        return [
            'members' => \App\Models\User::count(),
            'books'   => \App\Models\Book::where('is_published', true)->count(),
            'packs'   => \Illuminate\Support\Facades\Schema::hasTable('installed_packs')
                ? \App\Models\InstalledPack::where('is_enabled', true)->count()
                : 0,
        ];
    });
@endphp

<x-tab type="panel" :title="$moduleSettings['title'] ?? lexicon('heading_SiteStats_Title', 'Community Pulse')" icon="bi-bar-chart">
    <div class="cols-3">
        <x-tab type="sub">
            <span class="text-2xl font-bold text-accent">{{ number_format((int) ($stats['members'] ?? 0)) }}</span>
            <span class="text-xs text-muted uppercase text-wider">{{ lexicon('label_SiteStats_Members', 'Members') }}</span>
        </x-tab>

        <x-tab type="sub">
            <span class="text-2xl font-bold text-success">{{ number_format((int) ($stats['books'] ?? 0)) }}</span>
            <span class="text-xs text-muted uppercase text-wider">{{ lexicon('label_SiteStats_Books', 'Published Books') }}</span>
        </x-tab>

        <x-tab type="sub">
            <span class="text-2xl font-bold text-h">{{ number_format((int) ($stats['packs'] ?? 0)) }}</span>
            <span class="text-xs text-muted uppercase text-wider">{{ lexicon('label_SiteStats_Packs', 'Active Packs') }}</span>
        </x-tab>
    </div>
</x-tab>