{{-- resources/views/layouts/partials/table_of_contents.blade.php --}}
@php
    $navOrientation = $navOrientation ?? 'horizontal';
    $dockEdge = $dockEdge ?? 'left';
    $mobileNavMode = $mobileNavMode ?? 'drawer';
    $drawerButtonPos = $drawerButtonPos ?? 'end';
    $drawerOpenEdge = $drawerOpenEdge ?? 'right';

    $isDock = $navOrientation === 'dock';
    $isVertical = $navOrientation === 'vertical';
    $axisClass = match ($navOrientation) {
        'vertical' => 'nav-axis-vertical',
        'dock' => 'nav-axis-dock',
        default => 'nav-axis-horizontal',
    };
    $drawerEdgeClass = match ($drawerOpenEdge) {
        'left' => 'drawer-edge-left',
        'top' => 'drawer-edge-top',
        'bottom' => 'drawer-edge-bottom',
        default => 'drawer-edge-right',
    };
    $drawerSlotClass = $drawerButtonPos === 'start' ? 'nav-slot-start' : 'nav-slot-end';

    $topLevelNav = isset($primaryNav)
        ? $primaryNav->filter(fn ($entry) => empty($entry->parent_entry_id))->values()
        : collect();
    $childNav = isset($primaryNav)
        ? $primaryNav->filter(fn ($entry) => ! empty($entry->parent_entry_id))->groupBy('parent_entry_id')
        : collect();
    $groupedDrawerNav = isset($drawerNav)
        ? $drawerNav->groupBy('group_title')
        : collect();

    $resolvedNavActions = is_array($navActions ?? null) ? $navActions : [];

    $formatEntryFallback = static function (string $token): string {
        $clean = preg_replace('/^(?:admin_label_|public_label_|nav_link_)/', '', $token) ?? $token;

        return \Illuminate\Support\Str::headline($clean);
    };

    $tocGroupLabelMap = $tocGroupLabelMap ?? [];
    $mobilePrimaryIcons = $topLevelNav->take(4);

    // Resolve per-user accordion/group default state once from eager-loaded user_attributes (zero extra SQL queries)
    $authUser = auth()->user();
    $tabDefaultState = ($authUser && method_exists($authUser, 'getAttr'))
        ? strtolower(trim((string) $authUser->getAttr('tab_default_state', 'default')))
        : 'default';
    $rememberNavState = $tabDefaultState === 'remember';
    $defaultGroupExpanded = $tabDefaultState === 'open' ? 'true' : 'false';
@endphp

<div x-data="{
        drawerOpen: false,
        activeDropdown: null,
        activeFlyout: null,
        flyoutTimer: null,
        supportsHover() {
            return window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;
        },
        openFlyout(id) {
            if (this.flyoutTimer) {
                clearTimeout(this.flyoutTimer);
                this.flyoutTimer = null;
            }
            this.activeFlyout = id;
        },
        scheduleCloseFlyout(id) {
            if (!this.supportsHover()) return;
            this.flyoutTimer = setTimeout(() => {
                if (this.activeFlyout === id) {
                    this.activeFlyout = null;
                }
            }, 120);
        },
        toggleFlyout(id) {
            this.activeFlyout = this.activeFlyout === id ? null : id;
        }
    }"
    @keydown.escape.window="drawerOpen = false; activeDropdown = null; activeFlyout = null"
    data-global-sync="navigation"
    data-nav-orientation="{{ $navOrientation }}"
    data-mobile-nav-mode="{{ $mobileNavMode }}"
    class="{{ $isDock ? 'h-full w-full' : 'w-full' }}">

    @if($isDock)
        {{-- Optional Desktop Side Dock Mode (3 vertical zones: top / scrollable middle / pinned bottom) --}}
        <nav class="nav-axis-dock" aria-label="{{ lexicon('label_nav_PrimaryDock', 'Primary Side Dock') }}">
            {{-- Zone 1: Top Brand / Home --}}
            <div class="dock-zone-top">
                <x-link href="/"
                    variant="nav"
                    class="dock-item"
                    :tooltip="lexicon('tooltip_common_ReturnHome', 'Return to Home Page')">
                    <i class="bi bi-house-door text-lg" aria-hidden="true"></i>
                </x-link>

                @if($drawerButtonPos === 'start')
                    <x-button type="button"
                        variant="ghost"
                        size="sm"
                        icon="bi-list"
                        class="dock-item"
                        :tooltip="lexicon('tooltip_nav_OpenMenu', 'Open Navigation Menu')"
                        @click="drawerOpen = true" />
                @endif
            </div>

            {{-- Zone 2: Scrollable Middle Primary Links + Fly-Out Submenus --}}
            <div data-global-nav="primary" class="dock-zone-middle">
                @foreach($topLevelNav as $entry)
                    @php
                        $children = $childNav->get($entry->id, collect());
                        $entryLabel = lexicon($entry->translation_code_key, $formatEntryFallback($entry->translation_code_key));
                        $entryIcon = ! empty($entry->icon) ? (string) $entry->icon : 'bi-link-45deg';
                    @endphp

                    @if($children->isNotEmpty())
                        <div class="relative hover-flyout-trigger"
                            @mouseenter="if (supportsHover()) openFlyout({{ $entry->id }})"
                            @mouseleave="scheduleCloseFlyout({{ $entry->id }})"
                            @click.outside="if (activeFlyout === {{ $entry->id }}) activeFlyout = null">
                            <button type="button"
                                class="dock-item bg-transparent border-none cursor-pointer"
                                @click="toggleFlyout({{ $entry->id }})"
                                :aria-expanded="activeFlyout === {{ $entry->id }}"
                                x-tooltip="'{{ addslashes($entryLabel) }}'"
                                title="{{ $entryLabel }}"
                                aria-label="{{ $entryLabel }}">
                                <i class="bi {{ $entryIcon }} text-lg" aria-hidden="true"></i>
                            </button>

                            <div x-show="activeFlyout === {{ $entry->id }}"
                                x-transition.opacity.duration.150ms
                                x-cloak
                                @mouseenter="if (supportsHover()) openFlyout({{ $entry->id }})"
                                @mouseleave="scheduleCloseFlyout({{ $entry->id }})"
                                class="dock-flyout stack-xs">
                                <x-link :href="$entry->destination_url"
                                    :target="$entry->window_target ?: null"
                                    variant="nav"
                                    class="p-1 border-b-panel block">
                                    {{ $entryLabel }}
                                </x-link>
                                @foreach($children as $child)
                                    <x-link :href="$child->destination_url"
                                        :target="$child->window_target ?: null"
                                        variant="muted"
                                        class="p-1 text-sm block hover-bg-panel-hover border-rounded-sm">
                                        {{ lexicon($child->translation_code_key, $formatEntryFallback($child->translation_code_key)) }}
                                    </x-link>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <x-link :href="$entry->destination_url"
                            :target="$entry->window_target ?: null"
                            variant="nav"
                            class="dock-item"
                            :tooltip="$entryLabel">
                            <i class="bi {{ $entryIcon }} text-lg" aria-hidden="true"></i>
                        </x-link>
                    @endif
                @endforeach
            </div>

            {{-- Zone 3: Pinned Bottom Actions, PackBridgeService::navActions, Profile & Drawer Toggle --}}
            <div class="dock-zone-bottom">
                @foreach($resolvedNavActions as $navAction)
                    <div class="nav-action-wrapper">
                        @if(! empty($navAction['href']))
                            <x-link :href="$navAction['href']"
                                variant="nav"
                                class="dock-item"
                                :tooltip="$navAction['tooltip']">
                                <i class="bi {{ $navAction['icon'] }} text-lg" aria-hidden="true"></i>
                            </x-link>
                        @else
                            <x-button type="button"
                                variant="ghost"
                                size="sm"
                                :icon="$navAction['icon']"
                                class="dock-item"
                                :tooltip="$navAction['tooltip']"
                                @click="{{ $navAction['click'] ?? '' }}" />
                        @endif

                        @if(! empty($navAction['badge_top_left']))
                            <span class="nav-badge-tl {{ $navAction['badge_top_left_variant'] ?? 'bg-primary text-h' }}">{{ $navAction['badge_top_left'] }}</span>
                        @endif
                        @if(! empty($navAction['badge_bottom_right']))
                            <span class="nav-badge-br {{ $navAction['badge_bottom_right_variant'] ?? 'bg-secondary text-accent' }}">{{ $navAction['badge_bottom_right'] }}</span>
                        @endif
                    </div>
                @endforeach

                @auth
                    <x-button type="button"
                        variant="ghost"
                        size="sm"
                        icon="bi-envelope"
                        class="dock-item"
                        :tooltip="lexicon('tooltip_nav_OpenCorrespondence', 'Open Correspondence')"
                        @click="$dispatch('open-messenger')" />

                    <x-button type="button"
                        variant="ghost"
                        size="sm"
                        icon="bi-journal-richtext"
                        class="dock-item"
                        :tooltip="lexicon('tooltip_nav_WriteFolio', 'Write a new story folio')"
                        @click="$dispatch('open-folio-modal')" />

                    <x-link href="{{ route('dashboard') }}"
                        variant="nav"
                        class="dock-item"
                        :tooltip="lexicon('public_label_Dashboard', 'Dashboard')">
                        <i class="bi bi-person-circle text-lg" aria-hidden="true"></i>
                    </x-link>

                    @can('access_admin')
                        <x-link href="/admin/command-centre"
                            variant="nav"
                            class="dock-item"
                            :tooltip="lexicon('admin_label_CommandCentre', 'Command Centre')">
                            <i class="bi bi-speedometer2 text-lg" aria-hidden="true"></i>
                        </x-link>
                    @endcan
                @endauth

                @if($drawerButtonPos !== 'start')
                    <x-button type="button"
                        variant="ghost"
                        size="sm"
                        icon="bi-list"
                        class="dock-item"
                        :tooltip="lexicon('tooltip_nav_OpenMenu', 'Open Navigation Menu')"
                        @click="drawerOpen = true" />
                @endif
            </div>
        </nav>
    @else
        {{-- Standard Horizontal Bar or Vertical Rail Navigation --}}
        <nav class="bg-panel-header border-b-panel shadow-panel w-full relative z-20 {{ $isVertical ? 'h-full' : '' }}"
            aria-label="{{ lexicon('label_nav_PrimaryNavigation', 'Primary Navigation') }}">
            <div class="w-full {{ $isVertical ? 'p-3 stack-md' : 'max-w-container mx-auto px-container p-2 gap-md' }} {{ $axisClass }}">

                @if($drawerButtonPos === 'start')
                    <div class="{{ $drawerSlotClass }} cluster-sm">
                        <x-button type="button"
                            variant="ghost"
                            size="sm"
                            icon="bi-list"
                            :tooltip="lexicon('tooltip_nav_OpenMenu', 'Open Navigation Menu')"
                            @click="drawerOpen = true" />
                    </div>
                @endif

                {{-- Primary Navigation Links --}}
                <div data-global-nav="primary"
                    class="{{ $isVertical ? 'stack-xs w-full' : 'flex flex-row flex-wrap items-center gap-md' }}">
                    @foreach($topLevelNav as $entry)
                        @php
                            $children = $childNav->get($entry->id, collect());
                            $entryLabel = lexicon($entry->translation_code_key, $formatEntryFallback($entry->translation_code_key));
                        @endphp

                        @if($children->isNotEmpty())
                            @if($isVertical)
                                @php
                                    $verticalGroupPersistKey = 'nav_state:vertical:'.$entry->id;
                                @endphp
                                {{-- Vertical Rail: Inline Collapsible Group (honours tab_default_state & @alpinejs/persist) --}}
                                <div class="stack-xs w-full"
                                    @if($rememberNavState)
                                        x-data="{ groupExpanded: $persist({{ $defaultGroupExpanded }}).as('{{ addslashes($verticalGroupPersistKey) }}') }"
                                    @else
                                        x-data="{ groupExpanded: {{ $defaultGroupExpanded }} }"
                                    @endif>
                                    <div class="bar-between w-full">
                                        <x-link :href="$entry->destination_url"
                                            :target="$entry->window_target ?: null"
                                            variant="nav">
                                            {{ $entryLabel }}
                                        </x-link>

                                        <button type="button"
                                            @click.stop="groupExpanded = !groupExpanded"
                                            class="bg-transparent text-muted border-none cursor-pointer flex items-center justify-center p-1"
                                            :aria-expanded="groupExpanded"
                                            x-tooltip="'{{ addslashes(lexicon('tooltip_nav_ToggleSubmenu', 'Toggle Submenu')) }}'"
                                            title="{{ lexicon('tooltip_nav_ToggleSubmenu', 'Toggle Submenu') }}"
                                            aria-label="{{ lexicon('tooltip_nav_ToggleSubmenu', 'Toggle Submenu') }}">
                                            <i class="bi bi-chevron-down text-xs" aria-hidden="true"></i>
                                        </button>
                                    </div>

                                    <div x-show="groupExpanded"
                                        x-collapse
                                        x-cloak
                                        class="pl-2 border-l-2 stack-xs">
                                        @foreach($children as $child)
                                            <x-link :href="$child->destination_url"
                                                :target="$child->window_target ?: null"
                                                variant="muted"
                                                class="p-1 text-sm block">
                                                {{ lexicon($child->translation_code_key, $formatEntryFallback($child->translation_code_key)) }}
                                            </x-link>
                                        @endforeach
                                    </div>
                                </div>
                            @else
                                {{-- Horizontal Bar: Dropdown Menu --}}
                                <div class="relative cluster-xs"
                                    @click.outside="if (activeDropdown === {{ $entry->id }}) activeDropdown = null">
                                    <x-link :href="$entry->destination_url"
                                        :target="$entry->window_target ?: null"
                                        variant="nav">
                                        {{ $entryLabel }}
                                    </x-link>

                                    <button type="button"
                                        @click.stop="activeDropdown = activeDropdown === {{ $entry->id }} ? null : {{ $entry->id }}"
                                        class="bg-transparent text-muted border-none cursor-pointer flex flex-row items-center justify-center p-1"
                                        :aria-expanded="activeDropdown === {{ $entry->id }}"
                                        x-tooltip="'{{ addslashes(lexicon('tooltip_nav_ToggleSubmenu', 'Toggle Submenu')) }}'"
                                        title="{{ lexicon('tooltip_nav_ToggleSubmenu', 'Toggle Submenu') }}"
                                        aria-label="{{ lexicon('tooltip_nav_ToggleSubmenu', 'Toggle Submenu') }}">
                                        <i class="bi bi-chevron-down text-xs" aria-hidden="true"></i>
                                    </button>

                                    <div x-show="activeDropdown === {{ $entry->id }}"
                                        x-transition.opacity.duration.200ms
                                        x-cloak
                                        class="bg-panel-body border-panel border-rounded shadow-panel flex flex-col absolute top-4 z-100 mt-4 w-48 overflow-hidden">
                                        @foreach($children as $child)
                                            <x-link :href="$child->destination_url"
                                                :target="$child->window_target ?: null"
                                                variant="muted"
                                                class="inline-block p-2 text-sm text-p border-b-table-row hover-bg-panel-hover hover-text-h">
                                                {{ lexicon($child->translation_code_key, $formatEntryFallback($child->translation_code_key)) }}
                                            </x-link>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @else
                            <x-link :href="$entry->destination_url"
                                :target="$entry->window_target ?: null"
                                variant="nav">
                                {{ $entryLabel }}
                            </x-link>
                        @endif
                    @endforeach
                </div>

                {{-- Action Triggers, PackBridgeService::navActions & End-Aligned Drawer Toggle --}}
                <div class="{{ $drawerSlotClass }} cluster-sm">
                    @foreach($resolvedNavActions as $navAction)
                        <div class="nav-action-wrapper">
                            @if(! empty($navAction['href']))
                                <x-link :href="$navAction['href']"
                                    variant="nav"
                                    class="p-1"
                                    :tooltip="$navAction['tooltip']">
                                    <i class="bi {{ $navAction['icon'] }}" aria-hidden="true"></i>
                                </x-link>
                            @else
                                <x-button type="button"
                                    variant="ghost"
                                    size="sm"
                                    :icon="$navAction['icon']"
                                    :tooltip="$navAction['tooltip']"
                                    @click="{{ $navAction['click'] ?? '' }}" />
                            @endif

                            @if(! empty($navAction['badge_top_left']))
                                <span class="nav-badge-tl {{ $navAction['badge_top_left_variant'] ?? 'bg-primary text-h' }}">{{ $navAction['badge_top_left'] }}</span>
                            @endif
                            @if(! empty($navAction['badge_bottom_right']))
                                <span class="nav-badge-br {{ $navAction['badge_bottom_right_variant'] ?? 'bg-secondary text-accent' }}">{{ $navAction['badge_bottom_right'] }}</span>
                            @endif
                        </div>
                    @endforeach

                    @auth
                        @php
                            $user = auth()->user();
                            $hasTwitter = ! empty($user->twitter_handle);
                            $hasFacebook = ! empty($user->facebook_handle);
                            $currentBookAddress = urlencode(request()->fullUrl());
                        @endphp

                        <x-button type="button"
                            variant="ghost"
                            size="sm"
                            icon="bi-envelope"
                            :tooltip="lexicon('tooltip_nav_OpenCorrespondence', 'Open Correspondence')"
                            @click="$dispatch('open-messenger')" />

                        <x-button type="button"
                            variant="ghost"
                            size="sm"
                            icon="bi-journal-richtext"
                            :tooltip="lexicon('tooltip_nav_WriteFolio', 'Write a new story folio')"
                            @click="$dispatch('open-folio-modal')" />

                        @if($hasTwitter || $hasFacebook)
                            <div class="hidden-mobile cluster-xs">
                                @if($hasTwitter)
                                    @php $cleanTwitter = ltrim((string) $user->twitter_handle, '@'); @endphp
                                    <x-link href="https://twitter.com/intent/tweet?text={{ $currentBookAddress }}&via={{ $cleanTwitter }}"
                                        variant="muted"
                                        :external="true"
                                        icon="bi-twitter-x"
                                        class="p-1"
                                        :tooltip="lexicon('tooltip_nav_ShareTwitter', 'Share on X (Twitter)')" />
                                @endif

                                @if($hasFacebook)
                                    <x-link href="https://www.facebook.com/sharer/sharer.php?u={{ $currentBookAddress }}"
                                        variant="muted"
                                        :external="true"
                                        icon="bi-facebook"
                                        class="p-1"
                                        :tooltip="lexicon('tooltip_nav_ShareFacebook', 'Share on Facebook')" />
                                @endif
                            </div>
                        @endif
                    @endauth

                    @if($drawerButtonPos !== 'start')
                        <x-button type="button"
                            variant="ghost"
                            size="sm"
                            icon="bi-list"
                            :tooltip="lexicon('tooltip_nav_OpenMenu', 'Open Navigation Menu')"
                            @click="drawerOpen = true" />
                    @endif
                </div>
            </div>
        </nav>
    @endif

    {{-- Dual Mobile Navigation Modes (<768px) --}}
    @if($mobileNavMode === 'bottom_bar')
        <nav class="mobile-nav-bottom_bar hidden" aria-label="{{ lexicon('label_nav_MobileBottomBar', 'Mobile Navigation Bar') }}">
            @foreach($mobilePrimaryIcons as $mobileEntry)
                @php
                    $mobileLabel = lexicon($mobileEntry->translation_code_key, $formatEntryFallback($mobileEntry->translation_code_key));
                    $mobileIcon = ! empty($mobileEntry->icon) ? (string) $mobileEntry->icon : 'bi-link-45deg';
                @endphp
                <x-link :href="$mobileEntry->destination_url"
                    variant="nav"
                    class="dock-item"
                    :tooltip="$mobileLabel">
                    <i class="bi {{ $mobileIcon }} text-lg" aria-hidden="true"></i>
                </x-link>
            @endforeach

            <button type="button"
                class="dock-item bg-transparent border-none cursor-pointer text-input-muted"
                @click="drawerOpen = true"
                aria-label="{{ lexicon('btn_nav_More', 'More') }}">
                <i class="bi bi-three-dots text-lg" aria-hidden="true"></i>
            </button>
        </nav>
    @else
        <div class="mobile-nav-drawer">
            <button type="button"
                class="mobile-drawer-fab hidden border-none cursor-pointer"
                @click="drawerOpen = true"
                aria-label="{{ lexicon('tooltip_nav_OpenMenu', 'Open Navigation Menu') }}">
                <i class="bi bi-list text-lg" aria-hidden="true"></i>
            </button>
        </div>
    @endif

    {{-- Co-Located Off-Canvas Context Drawer --}}
    <div class="fixed inset-0 z-100"
        x-show="drawerOpen"
        x-transition.opacity.duration.200ms
        x-trap.noscroll="drawerOpen"
        x-cloak>

        <button type="button"
            class="backdrop-bg backdrop-blur fixed inset-0 cursor-pointer border-none"
            @click="drawerOpen = false"
            aria-label="{{ lexicon('tooltip_nav_CloseMenu', 'Close Navigation Menu') }}"
            tabindex="-1">
        </button>

        <div class="drawer-panel {{ $drawerEdgeClass }} border-panel shadow-drawer flex flex-col p-panel-body overflow-y-auto"
            :class="{ 'drawer-open': drawerOpen }">
            <x-button type="button"
                variant="ghost"
                size="sm"
                icon="bi-x-lg"
                class="absolute top-4 right-4"
                :tooltip="lexicon('tooltip_nav_CloseMenu', 'Close Navigation Menu')"
                @click="drawerOpen = false" />

            <div data-global-nav="drawer" class="stack-md mt-lg">
                @guest
                    <x-button variant="success"
                        :tooltip="lexicon('tooltip_auth_OpenLoginModal', 'Log in or register an account')"
                        @click="drawerOpen = false; $dispatch('open-auth')">
                        {{ lexicon('btn_common_LoginRegister', 'Login / Register') }}
                    </x-button>
                @endguest

                @auth
                    <x-meta action="/logout" method="POST" :ajax="false">
                        <x-button type="submit"
                            variant="danger"
                            class="w-full"
                            :tooltip="lexicon('tooltip_auth_Logout', 'Sign out of your account')">
                            {{ lexicon('btn_common_Logout', 'Logout') }}
                        </x-button>
                    </x-meta>
                @endauth

                @foreach($groupedDrawerNav as $group => $entries)
                    @if($group)
                        @php
                            $drawerGroupSlug = \Illuminate\Support\Str::slug((string) $group) ?: 'group';
                            $drawerGroupPersistKey = 'nav_state:drawer:'.$drawerGroupSlug;
                            $groupLexiconKey = $tocGroupLabelMap[$group]
                                ?? ('label_TableOfContents_Group' . \Illuminate\Support\Str::studly($group));
                        @endphp
                        <div class="stack-sm mb-4"
                            @if($rememberNavState)
                                x-data="{ expanded: $persist({{ $defaultGroupExpanded }}).as('{{ addslashes($drawerGroupPersistKey) }}') }"
                            @else
                                x-data="{ expanded: {{ $defaultGroupExpanded }} }"
                            @endif>
                            <button type="button"
                                @click="expanded = !expanded"
                                :aria-expanded="expanded"
                                class="text-xs font-bold text-muted uppercase text-wider border-b-panel bg-transparent hover-text-h bar-between w-full p-2 cursor-pointer border-rounded-sm"
                                x-tooltip="'{{ addslashes(lexicon('tooltip_common_TogglePanel', 'Click to expand or collapse panel')) }}'"
                                title="{{ lexicon('tooltip_common_TogglePanel', 'Click to expand or collapse panel') }}">
                                <span>{{ lexicon($groupLexiconKey, $group) }}</span>
                                <span class="text-xs text-muted" x-text="expanded ? '▼' : '▶'"></span>
                            </button>

                            <div class="stack-xs" x-show="expanded" x-collapse x-cloak>
                                @foreach($entries as $entry)
                                    @php
                                        $drawerEntryLabel = lexicon($entry->translation_code_key, $formatEntryFallback($entry->translation_code_key));
                                    @endphp
                                    @if($entry->destination_url === '/folios/create')
                                        <button type="button"
                                            @click="drawerOpen = false; $dispatch('open-folio-modal')"
                                            class="font-bold text-sm text-input-muted border-b-table-row hover-text-accent p-2 block w-full text-left bg-transparent border-none cursor-pointer">
                                            {{ $drawerEntryLabel }}
                                        </button>
                                    @elseif($entry->destination_url === '/correspondence')
                                        <button type="button"
                                            @click="drawerOpen = false; $dispatch('open-messenger')"
                                            class="font-bold text-sm text-input-muted border-b-table-row hover-text-accent p-2 block w-full text-left bg-transparent border-none cursor-pointer">
                                            {{ $drawerEntryLabel }}
                                        </button>
                                    @else
                                        <x-link :href="$entry->destination_url"
                                            :target="$entry->window_target ?: null"
                                            variant="nav"
                                            class="border-b-table-row p-2 block">
                                            {{ $drawerEntryLabel }}
                                        </x-link>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @else
                        <div class="stack-xs mb-4">
                            @foreach($entries as $entry)
                                @php
                                    $drawerEntryLabel = lexicon($entry->translation_code_key, $formatEntryFallback($entry->translation_code_key));
                                @endphp
                                @if($entry->destination_url === '/folios/create')
                                    <button type="button"
                                        @click="drawerOpen = false; $dispatch('open-folio-modal')"
                                        class="font-bold text-sm text-input-muted border-b-table-row hover-text-accent p-2 block w-full text-left bg-transparent border-none cursor-pointer">
                                        {{ $drawerEntryLabel }}
                                    </button>
                                @elseif($entry->destination_url === '/correspondence')
                                    <button type="button"
                                        @click="drawerOpen = false; $dispatch('open-messenger')"
                                        class="font-bold text-sm text-input-muted border-b-table-row hover-text-accent p-2 block w-full text-left bg-transparent border-none cursor-pointer">
                                        {{ $drawerEntryLabel }}
                                    </button>
                                @else
                                    <x-link :href="$entry->destination_url"
                                        :target="$entry->window_target ?: null"
                                        variant="nav"
                                        class="border-b-table-row p-2 block">
                                        {{ $drawerEntryLabel }}
                                    </x-link>
                                @endif
                            @endforeach
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
</div>