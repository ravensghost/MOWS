{{-- resources/views/components/grid-wrapper.blade.php --}}
@props([
    'book' => null,
    'volume' => null,
    'newsItems' => null,
    'storyPosts' => null,
    'containerWidth' => null,
    'navOrientation' => null,
    'dockEdge' => null,
    'mobileNavMode' => null,
    'drawerButtonPos' => null,
    'drawerOpenEdge' => null,
])

@php
    $activeBook = $book ?? $volume;

    if ($activeBook === null) {
        throw new \RuntimeException('Grid wrapper requires a Book instance with a configured Grid layout.');
    }

    $grid = $activeBook->grid ?? null;
    $gridModules = $grid && isset($grid->gridModules) ? $grid->gridModules : collect();

    if ($activeBook instanceof \App\Models\Book) {
        if (! $grid || $gridModules->isEmpty()) {
            throw new \RuntimeException("Book [{$activeBook->book_url}] has no configured Grid layout assigned.");
        }

        $layoutFlags = $activeBook->resolveLayoutFlags(strict: true);
    } else {
        // Lightweight stdClass test doubles (zero-DB unit tests) still enforce strict flag allowlists on explicit overrides
        $layoutFlags = \App\Models\Book::defaultLayoutAttributesForUrl((string) ($activeBook->book_url ?? '/'));
    }

    // Apply per-user container_width_override (full | boxed) unless the Book is width-locked or an explicit prop override is passed
    $bookUrlNormalised = strtolower(trim((string) ($activeBook->book_url ?? '')));
    $isContainerWidthLocked = ($activeBook instanceof \App\Models\Book && $activeBook->getAttr('container_width_locked', '0') === '1')
        || $bookUrlNormalised === '/admin/books-grid-builder';

    if (! $isContainerWidthLocked && ($containerWidth === null || trim((string) $containerWidth) === '')) {
        $authUser = auth()->user();
        if ($authUser && method_exists($authUser, 'getAttr')) {
            $userWidthOverride = strtolower(trim((string) $authUser->getAttr('container_width_override', 'default')));
            if ($userWidthOverride === 'full') {
                $layoutFlags['container_width'] = 'w-full';
            } elseif ($userWidthOverride === 'boxed') {
                $layoutFlags['container_width'] = 'max-w-container';
            }
        }
    }

    $propOverrides = [
        'container_width' => $containerWidth,
        'nav_orientation' => $navOrientation,
        'dock_edge' => $dockEdge,
        'mobile_nav_mode' => $mobileNavMode,
        'drawer_button_pos' => $drawerButtonPos,
        'drawer_open_edge' => $drawerOpenEdge,
    ];

    foreach ($propOverrides as $flagKey => $overrideValue) {
        if ($overrideValue === null || trim((string) $overrideValue) === '') {
            continue;
        }

        $trimmed = trim((string) $overrideValue);
        $permitted = \App\Models\Book::LAYOUT_FLAG_RULES[$flagKey] ?? [];

        if (! in_array($trimmed, $permitted, true)) {
            throw new \RuntimeException(
                "Invalid layout flag [{$flagKey}] value '{$trimmed}' passed to <x-grid-wrapper>. Permitted values: ".implode(', ', $permitted).'.'
            );
        }

        $layoutFlags[$flagKey] = $trimmed;
    }

    $bookModules = isset($activeBook->modules)
        ? $activeBook->modules->filter(fn ($m) => (bool) ($m->pivot->is_visible ?? true))
        : collect();

    $normaliseSlotName = static fn (string $name): string => strtolower(preg_replace('/[^a-z0-9]/i', '', $name) ?? '');

    $namedSlots = collect(get_defined_vars())
        ->filter(fn ($value, $name) => $name !== 'slot' && $value instanceof \Illuminate\View\ComponentSlot)
        ->mapWithKeys(fn ($value, $name) => [$normaliseSlotName($name) => $value]);

    $codeSlot = $namedSlots->get('code');

    $resolveColSpanClass = static fn (int $span): string => match ($span) {
        1 => 'col-span-1',
        2 => 'col-span-2',
        3 => 'col-span-3',
        4 => 'col-span-4',
        5 => 'col-span-5',
        6 => 'col-span-6',
        7 => 'col-span-7',
        8 => 'col-span-8',
        9 => 'col-span-9',
        10 => 'col-span-10',
        11 => 'col-span-11',
        default => 'col-span-12',
    };

    $resolveRowSpanClass = static fn (int $span): string => match ($span) {
        2 => 'row-span-2',
        3 => 'row-span-3',
        4 => 'row-span-4',
        5 => 'row-span-5',
        6 => 'row-span-6',
        7 => 'row-span-7',
        8 => 'row-span-8',
        9 => 'row-span-9',
        10 => 'row-span-10',
        11 => 'row-span-11',
        12 => 'row-span-12',
        default => 'row-span-1',
    };

    $containerClass = $layoutFlags['container_width'] === 'w-full'
        ? 'layout-container-full'
        : 'layout-container-boxed';

    $isDockMode = $layoutFlags['nav_orientation'] === 'dock';
    $dockEdgeClass = $layoutFlags['dock_edge'] === 'right'
        ? 'layout-shell-dock-right'
        : 'layout-shell-dock-left';
    $bottomBarPaddingClass = $layoutFlags['mobile_nav_mode'] === 'bottom_bar'
        ? 'layout-has-bottom-bar'
        : '';

    $navPartialProps = [
        'navOrientation' => $layoutFlags['nav_orientation'],
        'dockEdge' => $layoutFlags['dock_edge'],
        'mobileNavMode' => $layoutFlags['mobile_nav_mode'],
        'drawerButtonPos' => $layoutFlags['drawer_button_pos'],
        'drawerOpenEdge' => $layoutFlags['drawer_open_edge'],
    ];

    $moduleService = app(\App\Services\ModuleService::class);
    $hasRenderedDockNav = false;
@endphp

<div class="min-h-screen w-full {{ $isDockMode ? 'layout-shell-dock ' . $dockEdgeClass : 'flex flex-col' }} {{ $bottomBarPaddingClass }}"
    data-layout-container="{{ $layoutFlags['container_width'] }}"
    data-nav-orientation="{{ $layoutFlags['nav_orientation'] }}"
    data-mobile-nav-mode="{{ $layoutFlags['mobile_nav_mode'] }}">

    @if($isDockMode && $layoutFlags['dock_edge'] === 'left')
        <aside class="layout-dock-track">
            @include('layouts.partials.table_of_contents', $navPartialProps)
        </aside>
        @php $hasRenderedDockNav = true; @endphp
    @endif

    <div {{ $attributes->merge(['class' => "{$containerClass} grid grid-cols-12 gap-md auto-rows-min flex-grow"]) }}>
        @foreach($gridModules as $gridModule)
            @php
                $slotKey = $normaliseSlotName((string) $gridModule->grid_module_title);

                // Non-visual code slot is always rendered outside the CSS Grid
                if ($slotKey === 'code') {
                    continue;
                }

                // In Side Dock mode, navigation renders in .layout-dock-track beside the 12-column canvas
                if ($slotKey === 'nav' && $isDockMode) {
                    continue;
                }

                $colSpanClass = $resolveColSpanClass((int) ($gridModule->column_span ?? 12));
                $rowSpanClass = $resolveRowSpanClass((int) ($gridModule->row_span ?? 1));
                $areaSlot = $namedSlots->get($slotKey);
                $assignedModules = $bookModules
                    ->where('pivot.grid_module_id', $gridModule->id)
                    ->sortBy('pivot.module_sort_order');

                $isShellAutoSlot = in_array($slotKey, ['header', 'nav', 'footer'], true);
                $hasExplicitSlotContent = $areaSlot?->hasActualContent() ?? false;

                // Omit empty optional chrome cells (page_header / page_action) so they never create blank gaps
                if (in_array($slotKey, ['pageheader', 'pageaction'], true) && ! $hasExplicitSlotContent && $assignedModules->isEmpty()) {
                    continue;
                }

                $cellTag = $slotKey === 'content' ? 'main' : 'div';
            @endphp

            <{{ $cellTag }} class="{{ $colSpanClass }} {{ $rowSpanClass }}"
                data-grid-module-id="{{ $gridModule->id }}"
                data-grid-slot="{{ $slotKey }}">
                @if($hasExplicitSlotContent)
                    {{ $areaSlot }}
                @elseif($isShellAutoSlot)
                    @if($slotKey === 'header')
                        @include('layouts.partials.header')
                    @elseif($slotKey === 'nav')
                        @include('layouts.partials.table_of_contents', $navPartialProps)
                    @elseif($slotKey === 'footer')
                        @include('layouts.partials.footer')
                    @endif
                @endif

                @foreach($assignedModules as $module)
                    @php $resolved = $moduleService->resolveForRender($module); @endphp
                    @if($resolved)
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

    @if($isDockMode && $layoutFlags['dock_edge'] === 'right' && ! $hasRenderedDockNav)
        <aside class="layout-dock-track">
            @include('layouts.partials.table_of_contents', $navPartialProps)
        </aside>
    @endif
</div>

{{-- Non-Visual Code Slot: rendered outside the visible 12-column CSS Grid inside the page Alpine scope --}}
@if($codeSlot?->hasActualContent())
    {{ $codeSlot }}
@endif