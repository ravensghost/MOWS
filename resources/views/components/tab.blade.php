{{-- resources/views/components/tab.blade.php --}}
@props([
    'type' => 'accordion',
    'title' => '',
    'icon' => null,
    'layout' => 'col',
    'open' => false,
    'isOpen' => null,
    'expanded' => null,
    'activeTab' => null,
    'tabs' => [],
    'headerClass' => '',
    'tooltip' => null,
    'sortable' => false,
    'sortableUrl' => null,
    'sortField' => 'sort_order',
    'stateKey' => null,
    'lockState' => false,
])

@php
    $resolvedOpen = $isOpen !== null
        ? (bool) $isOpen
        : ($expanded !== null ? (bool) $expanded : (bool) $open);
    $resolvedType = $type ?: 'accordion';
    $isStateLocked = (bool) $lockState;
    $persistKey = null;

    if (! $isStateLocked && in_array($resolvedType, ['accordion', 'tabs'], true)) {
        $authUser = auth()->user();
        $tabDefaultState = ($authUser && method_exists($authUser, 'getAttr'))
            ? strtolower(trim((string) $authUser->getAttr('tab_default_state', 'default')))
            : 'default';

        if ($resolvedType === 'accordion') {
            if ($tabDefaultState === 'open') {
                $resolvedOpen = true;
            } elseif ($tabDefaultState === 'closed') {
                $resolvedOpen = false;
            }
        }

        if ($tabDefaultState === 'remember') {
            $explicitKey = trim((string) ($stateKey ?? ''));
            if ($explicitKey !== '') {
                $persistKey = 'tab_state:'.$explicitKey;
            } else {
                $pathSlug = '/'.ltrim((string) request()->path(), '/');
                $identitySource = $resolvedType === 'tabs'
                    ? implode('-', array_keys(is_array($tabs) ? $tabs : []))
                    : (string) $title;
                $titleSlug = \Illuminate\Support\Str::slug($identitySource) ?: $resolvedType;
                $persistKey = 'tab_state:'.$pathSlug.':'.$titleSlug;
            }
        }
    }
@endphp

@switch($resolvedType)
    @case('sub')
        <x-tab.sub
            :title="$title"
            :icon="$icon"
            :layout="$layout"
            :sortable="(bool) $sortable"
            :sortable-url="$sortableUrl"
            :sort-field="$sortField"
            {{ $attributes->except('headerClass') }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
        </x-tab.sub>
        @break

    @case('panel')
        <x-tab.panel
            :title="$title"
            :icon="$icon"
            :header-class="$headerClass"
            :sortable="(bool) $sortable"
            :sortable-url="$sortableUrl"
            :sort-field="$sortField"
            {{ $attributes->except('headerClass') }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
        </x-tab.panel>
        @break

    @case('tabs')
        <x-tab.tabs
            :active-tab="$activeTab"
            :tabs="$tabs"
            :header-class="$headerClass"
            :sortable="(bool) $sortable"
            :sortable-url="$sortableUrl"
            :sort-field="$sortField"
            :persist-key="$persistKey"
            {{ $attributes->except('headerClass') }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
        </x-tab.tabs>
        @break

    @case('accordion')
    @default
        <x-tab.accordion
            :title="$title"
            :icon="$icon"
            :is-open="$resolvedOpen"
            :header-class="$headerClass"
            :tooltip="$tooltip"
            :sortable="(bool) $sortable"
            :sortable-url="$sortableUrl"
            :sort-field="$sortField"
            :persist-key="$persistKey"
            {{ $attributes->except('headerClass') }}>
            @if(isset($top))
                <x-slot:top>{{ $top }}</x-slot:top>
            @endif
            {{ $slot }}
        </x-tab.accordion>
@endswitch