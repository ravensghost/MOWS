{{-- resources/views/components/grid-wrapper.blade.php --}}
@php
    $namedSlots = $extractNamedSlots(get_defined_vars());
    $codeSlot = $namedSlots->get('code');
@endphp

<div class="min-h-screen w-full {{ $isDockMode ? 'flex flex-col md:flex-row' : 'flex flex-col' }} {{ $bottomBarPaddingClass }}"
     data-layout-container="{{ $layoutFlags['container_width'] }}"
     data-nav-orientation="{{ $layoutFlags['nav_orientation'] }}"
     data-mobile-nav-mode="{{ $layoutFlags['mobile_nav_mode'] }}">

    @if($isDockMode && $layoutFlags['dock_edge'] === 'left')
        <aside class="layout-dock-track hidden md:flex md:w-16 md:shrink-0 md:sticky md:top-0 md:h-dvh border-e border-panel-border bg-panel-header z-30">
            @include('layouts.partials.table_of_contents', $navPartialProps)
        </aside>
    @endif

    <div {{ $attributes->merge(['class' => "{$containerClass} grid grid-cols-12 gap-4 auto-rows-min grow"]) }}>
        @foreach($gridModules as $gridModule)
            @php
                $slotKey = $normaliseSlotName((string) $gridModule->grid_module_title);
                if ($slotKey === 'code' || ($slotKey === 'nav' && $isDockMode)) {
                    continue;
                }

                $areaSlot = $namedSlots->get($slotKey);
                $assignedModules = $bookModules
                    ->where('pivot.grid_module_id', $gridModule->id)
                    ->sortBy('pivot.module_sort_order');
                $hasExplicitSlot = $areaSlot?->hasActualContent() ?? false;

                if (in_array($slotKey, ['pageheader', 'pageaction'], true) && ! $hasExplicitSlot && $assignedModules->isEmpty()) {
                    continue;
                }

                $cellTag = $slotKey === 'content' ? 'main' : 'div';
            @endphp

            <{{ $cellTag }}
                class="{{ $colSpanClass((int) ($gridModule->column_span ?? 12)) }} {{ $rowSpanClass((int) ($gridModule->row_span ?? 1)) }} min-w-0"
                data-grid-module-id="{{ $gridModule->id }}"
                data-grid-slot="{{ $slotKey }}">

                @if($hasExplicitSlot)
                    {{ $areaSlot }}
                @elseif($slotKey === 'header')
                    @include('layouts.partials.header')
                @elseif($slotKey === 'nav')
                    @include('layouts.partials.table_of_contents', $navPartialProps)
                @elseif($slotKey === 'footer')
                    @include('layouts.partials.footer')
                @endif

                @foreach($assignedModules as $module)
                    @if($resolved = $resolveModule($module))
                        @include($resolved['view'], [
                            'book' => $activeBook,
                            'module' => $module,
                            'moduleSettings' => $resolved['settings'],
                            'hydratedData' => $resolved['hydrated'],
                            'newsItems' => $newsItems,
                            'storyPosts' => $storyPosts,
                        ])
                    @endif
                @endforeach
            </{{ $cellTag }}>
        @endforeach
    </div>

    @if($isDockMode && $layoutFlags['dock_edge'] === 'right')
        <aside class="layout-dock-track hidden md:flex md:w-16 md:shrink-0 md:sticky md:top-0 md:h-dvh border-s border-panel-border bg-panel-header z-30">
            @include('layouts.partials.table_of_contents', $navPartialProps)
        </aside>
    @endif
</div>

@if($codeSlot?->hasActualContent())
    {{ $codeSlot }}
@endif