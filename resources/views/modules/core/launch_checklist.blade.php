{{--
@ModuleManifest({
    "module_title": "Launch Checklist",
    "description": "Zero-AI post-install checklist consuming PackBridgeService LaunchChecklistProvider items.",
    "fields": {
        "title": { "type": "text", "label": "Checklist Heading", "default": "Site Launch Checklist" }
    }
})
--}}
@php
    $checklistTitle = (string) ($moduleSettings['title'] ?? lexicon('heading_LaunchChecklist_Title', 'Site Launch Checklist'));
    $items = [
        [
            'title'     => lexicon('label_LaunchChecklist_Roles', 'Review Access Clearance Roles & Permissions'),
            'url'       => helper_url('/admin/access-clearance-roles'),
            'completed' => true,
        ],
        [
            'title'     => lexicon('label_LaunchChecklist_Config', 'Verify Global Configurations, Mail & L-S-V / R-S-V Ratings'),
            'url'       => helper_url('/admin/configurations'),
            'completed' => trim((string) setting('site_title', '')) !== '',
        ],
        [
            'title'     => lexicon('label_LaunchChecklist_Books', 'Customise Books, Grids & Table of Contents'),
            'url'       => helper_url('/admin/books'),
            'completed' => true,
        ],
    ];

    foreach (app(\App\Services\PackBridgeService::class)->getProviders('LaunchChecklistProvider') as $provider) {
        if (method_exists($provider, 'checklistItems')) {
            foreach ((array) $provider->checklistItems() as $packItem) {
                if (is_array($packItem) && ! empty($packItem['title'])) {
                    $items[] = $packItem;
                }
            }
        }
    }
@endphp

<x-tab type="accordion" :title="$checklistTitle" icon="bi-list-check" :open="true">
    <div class="stack-xs">
        @foreach($items as $item)
            <x-tab type="sub" layout="row">
                <div class="cluster-xs">
                    <i class="bi {{ ! empty($item['completed']) ? 'bi-check-circle-fill text-success' : 'bi-circle text-muted' }}" aria-hidden="true"></i>
                    @if(! empty($item['url']))
                        <x-link :href="$item['url']" class="text-sm font-bold text-h">{{ $item['title'] }}</x-link>
                    @else
                        <span class="text-sm font-bold text-h">{{ $item['title'] }}</span>
                    @endif
                </div>
                <x-badge type="pill" :variant="! empty($item['completed']) ? 'success' : 'warning'">
                    {{ ! empty($item['completed']) ? lexicon('status_common_Done', 'Done') : lexicon('status_common_Todo', 'To Do') }}
                </x-badge>
            </x-tab>
        @endforeach
    </div>
</x-tab>