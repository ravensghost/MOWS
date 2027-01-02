{{-- resources/views/layouts/partials/table_of_contents.blade.php --}}
@php
    $navOrientation = $navOrientation ?? 'horizontal';
    $dockEdge = $dockEdge ?? 'left';
    $mobileNavMode = $mobileNavMode ?? 'drawer';
    $drawerButtonPos = $drawerButtonPos ?? 'end';
    $drawerOpenEdge = $drawerOpenEdge ?? 'right';

    $isDock = $navOrientation === 'dock';
    $isVertical = $navOrientation === 'vertical';

    $drawerEdgeClasses = match ($drawerOpenEdge) {
        'left' => 'fixed inset-y-0 start-0 w-full max-w-sm h-dvh border-e border-panel-border',
        'top' => 'fixed inset-x-0 top-0 w-full max-h-[85dvh] border-b border-panel-border',
        'bottom' => 'fixed inset-x-0 bottom-0 w-full max-h-[85dvh] border-t border-panel-border',
        default => 'fixed inset-y-0 end-0 w-full max-w-sm h-dvh border-s border-panel-border',
    };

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

    $label = static fn (string $key, string $fallback): string => trans()->has($key) ? __($key) : $fallback;

    $tocGroupLabelMap = $tocGroupLabelMap ?? [];
    $mobilePrimaryIcons = $topLevelNav->take(4);

    // Resolve per-user accordion/group default state once (zero extra SQL queries)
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
        {{-- Desktop Side Dock Mode (3 vertical zones: top / scrollable middle / pinned bottom) --}}
        <nav class="flex flex-col items-center justify-between h-full w-full py-3 gap-2"
             aria-label="{{ $label('nav.primary_dock', 'Primary Side Dock') }}">
            {{-- Zone 1: Top Brand / Home --}}
            <div class="flex flex-col items-center gap-2 shrink-0">
                <x-link href="/"
                        variant="nav"
                        class="flex items-center justify-center size-10 rounded-md hover:bg-panel-hover"
                        :tooltip="$label('common.return_home', 'Return to Home Page')">
                    <i class="bi bi-house-door text-lg" aria-hidden="true"></i>
                </x-link>

                @if($drawerButtonPos === 'start')
                    <x-button type="button"
                              variant="ghost"
                              size="sm"
                              icon="bi-list"
                              class="size-10"
                              :tooltip="$label('nav.open_menu', 'Open Navigation Menu')"
                              @click="drawerOpen = true" />
                @endif
            </div>

            {{-- Zone 2: Scrollable Middle Primary Links + Fly-Out Submenus --}}
            <div data-global-nav="primary" class="flex flex-col items-center gap-2 overflow-y-auto grow py-2">
                @foreach($topLevelNav as $entry)
                    @php
                        $children = $childNav->get($entry->id, collect());
                        $entryLabel = $label($entry->translation_code_key, $formatEntryFallback($entry->translation_code_key));
                        $entryIcon = ! empty($entry->icon) ? (string) $entry->icon : 'bi-link-45deg';
                        $flyoutSideClass = $dockEdge === 'right' ? 'end-full me-2' : 'start-full ms-2';
                    @endphp

                    @if($children->isNotEmpty())
                        <div class="relative"
                             @mouseenter="if (supportsHover()) openFlyout({{ $entry->id }})"
                             @mouseleave="scheduleCloseFlyout({{ $entry->id }})"
                             @click.outside="if (activeFlyout === {{ $entry->id }}) activeFlyout = null">
                            <button type="button"
                                    class="flex items-center justify-center size-10 rounded-md bg-transparent border-0 text-text-muted hover:text-text-h hover:bg-panel-hover cursor-pointer transition-colors"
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
                                 class="absolute top-0 {{ $flyoutSideClass }} z-50 w-48 rounded-md border border-panel-border bg-panel-body shadow-lg p-2 flex flex-col gap-1">
                                <x-link :href="$entry->destination_url"
                                        :target="$entry->window_target ?: null"
                                        variant="nav"
                                        class="px-2 py-1 border-b border-panel-border block">
                                    {{ $entryLabel }}
                                </x-link>
                                @foreach($children as $child)
                                    <x-link :href="$child->destination_url"
                                            :target="$child->window_target ?: null"
                                            variant="muted"
                                            class="px-2 py-1 text-sm block rounded hover:bg-panel-hover">
                                        {{ $label($child->translation_code_key, $formatEntryFallback($child->translation_code_key)) }}
                                    </x-link>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <x-link :href="$entry->destination_url"
                                :target="$entry->window_target ?: null"
                                variant="nav"
                                class="flex items-center justify-center size-10 rounded-md hover:bg-panel-hover"
                                :tooltip="$entryLabel">
                            <i class="bi {{ $entryIcon }} text-lg" aria-hidden="true"></i>
                        </x-link>
                    @endif
                @endforeach
            </div>

            {{-- Zone 3: Pinned Bottom Actions, PackBridgeService::navActions, Profile & Drawer Toggle --}}
            <div class="flex flex-col items-center gap-2 shrink-0">
                @foreach($resolvedNavActions as $navAction)
                    <div class="relative inline-flex items-center justify-center">
                        @if(! empty($navAction['href']))
                            <x-link :href="$navAction['href']"
                                    variant="nav"
                                    class="flex items-center justify-center size-10 rounded-md hover:bg-panel-hover"
                                    :tooltip="$navAction['tooltip']">
                                <i class="bi {{ $navAction['icon'] }} text-lg" aria-hidden="true"></i>
                            </x-link>
                        @else
                            <x-button type="button"
                                      variant="ghost"
                                      size="sm"
                                      :icon="$navAction['icon']"
                                      class="size-10"
                                      :tooltip="$navAction['tooltip']"
                                      @click="{{ $navAction['click'] ?? '' }}" />
                        @endif

                        @if(! empty($navAction['badge_top_left']))
                            <span class="pointer-events-none absolute -top-1 -start-1 min-w-4 h-4 px-1 rounded-full text-[10px] font-bold leading-4 text-center {{ $navAction['badge_top_left_variant'] ?? 'bg-primary text-text-h' }}">{{ $navAction['badge_top_left'] }}</span>
                        @endif
                        @if(! empty($navAction['badge_bottom_right']))
                            <span class="pointer-events-none absolute -bottom-1 -end-1 min-w-4 h-4 px-1 rounded-full text-[10px] font-bold leading-4 text-center {{ $navAction['badge_bottom_right_variant'] ?? 'bg-secondary text-accent' }}">{{ $navAction['badge_bottom_right'] }}</span>
                        @endif
                    </div>
                @endforeach

                @auth
                    {{-- [FUTURE: Track 2 | correspondence_studio & story_library] Route quick-action icons via PackBridgeService::navActions --}}
                    <x-link href="{{ route('dashboard') }}"
                            variant="nav"
                            class="flex items-center justify-center size-10 rounded-md hover:bg-panel-hover"
                            :tooltip="$label('nav.dashboard', 'Dashboard')">
                        <i class="bi bi-person-circle text-lg" aria-hidden="true"></i>
                    </x-link>

                    @can('access_admin')
                        <x-link href="/admin"
                                variant="nav"
                                class="flex items-center justify-center size-10 rounded-md hover:bg-panel-hover"
                                :tooltip="$label('nav.command_centre', 'Command Centre')">
                            <i class="bi bi-speedometer2 text-lg" aria-hidden="true"></i>
                        </x-link>
                    @endcan
                @endauth

                @if($drawerButtonPos !== 'start')
                    <x-button type="button"
                              variant="ghost"
                              size="sm"
                              icon="bi-list"
                              class="size-10"
                              :tooltip="$label('nav.open_menu', 'Open Navigation Menu')"
                              @click="drawerOpen = true" />
                @endif
            </div>
        </nav>
    @else
        {{-- Standard Horizontal Bar or Vertical Rail Navigation --}}
        <nav class="bg-panel-header border-b border-panel-border shadow-sm w-full relative z-20 {{ $isVertical ? 'h-full rounded-md border' : '' }}"
             aria-label="{{ $label('nav.primary_navigation', 'Primary Navigation') }}">
            <div class="w-full {{ $isVertical ? 'p-3 flex flex-col gap-3' : 'max-w-site mx-auto px-4 py-2 flex flex-wrap items-center justify-between gap-4' }}">

                @if($drawerButtonPos === 'start')
                    <div class="flex items-center gap-2">
                        <x-button type="button"
                                  variant="ghost"
                                  size="sm"
                                  icon="bi-list"
                                  :tooltip="$label('nav.open_menu', 'Open Navigation Menu')"
                                  @click="drawerOpen = true" />
                    </div>
                @endif

                {{-- Primary Navigation Links --}}
                <div data-global-nav="primary"
                     class="{{ $isVertical ? 'flex flex-col gap-1 w-full' : 'flex flex-row flex-wrap items-center gap-4' }}">
                    @foreach($topLevelNav as $entry)
                        @php
                            $children = $childNav->get($entry->id, collect());
                            $entryLabel = $label($entry->translation_code_key, $formatEntryFallback($entry->translation_code_key));
                        @endphp

                        @if($children->isNotEmpty())
                            @if($isVertical)
                                @php
                                    $verticalGroupPersistKey = 'nav_state:vertical:'.$entry->id;
                                @endphp
                                {{-- Vertical Rail: Inline Collapsible Group --}}
                                <div class="flex flex-col gap-1 w-full"
                                     @if($rememberNavState)
                                         x-data="{ groupExpanded: $persist({{ $defaultGroupExpanded }}).as('{{ addslashes($verticalGroupPersistKey) }}') }"
                                     @else
                                         x-data="{ groupExpanded: {{ $defaultGroupExpanded }} }"
                                     @endif>
                                    <div class="flex items-center justify-between gap-2 w-full">
                                        <x-link :href="$entry->destination_url"
                                                :target="$entry->window_target ?: null"
                                                variant="nav">
                                            {{ $entryLabel }}
                                        </x-link>

                                        <button type="button"
                                                @click.stop="groupExpanded = !groupExpanded"
                                                class="bg-transparent text-text-muted hover:text-text-h border-0 cursor-pointer inline-flex items-center justify-center p-1"
                                                :aria-expanded="groupExpanded"
                                                x-tooltip="'{{ addslashes($label('nav.toggle_submenu', 'Toggle Submenu')) }}'"
                                                title="{{ $label('nav.toggle_submenu', 'Toggle Submenu') }}"
                                                aria-label="{{ $label('nav.toggle_submenu', 'Toggle Submenu') }}">
                                            <i class="bi bi-chevron-down text-xs transition-transform" :class="{ 'rotate-180': groupExpanded }" aria-hidden="true"></i>
                                        </button>
                                    </div>

                                    <div x-show="groupExpanded"
                                         x-collapse
                                         x-cloak
                                         class="ps-3 border-s-2 border-panel-border flex flex-col gap-1">
                                        @foreach($children as $child)
                                            <x-link :href="$child->destination_url"
                                                    :target="$child->window_target ?: null"
                                                    variant="muted"
                                                    class="py-1 text-sm block">
                                                {{ $label($child->translation_code_key, $formatEntryFallback($child->translation_code_key)) }}
                                            </x-link>
                                        @endforeach
                                    </div>
                                </div>
                            @else
                                {{-- Horizontal Bar: Dropdown Menu --}}
                                <div class="relative inline-flex items-center gap-1"
                                     @click.outside="if (activeDropdown === {{ $entry->id }}) activeDropdown = null">
                                    <x-link :href="$entry->destination_url"
                                            :target="$entry->window_target ?: null"
                                            variant="nav">
                                        {{ $entryLabel }}
                                    </x-link>

                                    <button type="button"
                                            @click.stop="activeDropdown = activeDropdown === {{ $entry->id }} ? null : {{ $entry->id }}"
                                            class="bg-transparent text-text-muted hover:text-text-h border-0 cursor-pointer inline-flex items-center justify-center p-1"
                                            :aria-expanded="activeDropdown === {{ $entry->id }}"
                                            x-tooltip="'{{ addslashes($label('nav.toggle_submenu', 'Toggle Submenu')) }}'"
                                            title="{{ $label('nav.toggle_submenu', 'Toggle Submenu') }}"
                                            aria-label="{{ $label('nav.toggle_submenu', 'Toggle Submenu') }}">
                                        <i class="bi bi-chevron-down text-xs" aria-hidden="true"></i>
                                    </button>

                                    <div x-show="activeDropdown === {{ $entry->id }}"
                                         x-transition.opacity.duration.200ms
                                         x-cloak
                                         class="bg-panel-body border border-panel-border rounded-md shadow-lg flex flex-col absolute top-full start-0 z-50 mt-2 w-48 overflow-hidden">
                                        @foreach($children as $child)
                                            <x-link :href="$child->destination_url"
                                                    :target="$child->window_target ?: null"
                                                    variant="muted"
                                                    class="block px-3 py-2 text-sm text-text-p border-b border-panel-border last:border-b-0 hover:bg-panel-hover hover:text-text-h">
                                                {{ $label($child->translation_code_key, $formatEntryFallback($child->translation_code_key)) }}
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
                <div class="flex flex-wrap items-center gap-2 {{ $isVertical ? 'pt-2 border-t border-panel-border' : '' }}">
                    @foreach($resolvedNavActions as $navAction)
                        <div class="relative inline-flex items-center justify-center">
                            @if(! empty($navAction['href']))
                                <x-link :href="$navAction['href']"
                                        variant="nav"
                                        class="p-1.5 rounded hover:bg-panel-hover"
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
                                <span class="pointer-events-none absolute -top-1 -start-1 min-w-4 h-4 px-1 rounded-full text-[10px] font-bold leading-4 text-center {{ $navAction['badge_top_left_variant'] ?? 'bg-primary text-text-h' }}">{{ $navAction['badge_top_left'] }}</span>
                            @endif
                            @if(! empty($navAction['badge_bottom_right']))
                                <span class="pointer-events-none absolute -bottom-1 -end-1 min-w-4 h-4 px-1 rounded-full text-[10px] font-bold leading-4 text-center {{ $navAction['badge_bottom_right_variant'] ?? 'bg-secondary text-accent' }}">{{ $navAction['badge_bottom_right'] }}</span>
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

                        @if($hasTwitter || $hasFacebook)
                            <div class="hidden md:inline-flex items-center gap-1">
                                @if($hasTwitter)
                                    @php $cleanTwitter = ltrim((string) $user->twitter_handle, '@'); @endphp
                                    <x-link href="https://twitter.com/intent/tweet?text={{ $currentBookAddress }}&via={{ $cleanTwitter }}"
                                            variant="muted"
                                            :external="true"
                                            icon="bi-twitter-x"
                                            class="p-1"
                                            :tooltip="$label('nav.share_twitter', 'Share on X (Twitter)')" />
                                @endif

                                @if($hasFacebook)
                                    <x-link href="https://www.facebook.com/sharer/sharer.php?u={{ $currentBookAddress }}"
                                            variant="muted"
                                            :external="true"
                                            icon="bi-facebook"
                                            class="p-1"
                                            :tooltip="$label('nav.share_facebook', 'Share on Facebook')" />
                                @endif
                            </div>
                        @endif
                    @endauth

                    @if($drawerButtonPos !== 'start')
                        <x-button type="button"
                                  variant="ghost"
                                  size="sm"
                                  icon="bi-list"
                                  :tooltip="$label('nav.open_menu', 'Open Navigation Menu')"
                                  @click="drawerOpen = true" />
                    @endif
                </div>
            </div>
        </nav>
    @endif

    {{-- Dual Mobile Navigation Modes (<768px) --}}
    @if($mobileNavMode === 'bottom_bar')
        <nav class="mobile-nav-bottom_bar fixed inset-x-0 bottom-0 z-40 flex md:hidden items-center justify-around bg-panel-header border-t border-panel-border px-2 pt-2 pb-[calc(0.5rem+env(safe-area-inset-bottom,0px))]"
             aria-label="{{ $label('nav.mobile_bottom_bar', 'Mobile Navigation Bar') }}">
            @foreach($mobilePrimaryIcons as $mobileEntry)
                @php
                    $mobileLabel = $label($mobileEntry->translation_code_key, $formatEntryFallback($mobileEntry->translation_code_key));
                    $mobileIcon = ! empty($mobileEntry->icon) ? (string) $mobileEntry->icon : 'bi-link-45deg';
                @endphp
                <x-link :href="$mobileEntry->destination_url"
                        variant="nav"
                        class="flex items-center justify-center size-10 rounded-md hover:bg-panel-hover"
                        :tooltip="$mobileLabel">
                    <i class="bi {{ $mobileIcon }} text-lg" aria-hidden="true"></i>
                </x-link>
            @endforeach

            <button type="button"
                    class="flex items-center justify-center size-10 rounded-md bg-transparent border-0 cursor-pointer text-text-muted hover:text-text-h"
                    @click="drawerOpen = true"
                    aria-label="{{ $label('nav.more', 'More') }}">
                <i class="bi bi-three-dots text-lg" aria-hidden="true"></i>
            </button>
        </nav>
    @else
        <div class="mobile-nav-drawer md:hidden">
            <button type="button"
                    class="mobile-drawer-fab fixed bottom-4 end-4 z-40 flex items-center justify-center size-12 rounded-full bg-primary text-text-h shadow-lg border border-accent cursor-pointer"
                    @click="drawerOpen = true"
                    aria-label="{{ $label('nav.open_menu', 'Open Navigation Menu') }}">
                <i class="bi bi-list text-xl" aria-hidden="true"></i>
            </button>
        </div>
    @endif

    {{-- Co-Located Off-Canvas Context Drawer --}}
    <div class="fixed inset-0 z-50"
         x-show="drawerOpen"
         x-transition.opacity.duration.200ms
         x-trap.noscroll="drawerOpen"
         x-cloak>

        <button type="button"
                class="bg-backdrop backdrop-blur-xs fixed inset-0 cursor-pointer border-0 w-full h-full"
                @click="drawerOpen = false"
                aria-label="{{ $label('nav.close_menu', 'Close Navigation Menu') }}"
                tabindex="-1">
        </button>

        <div class="drawer-panel {{ $drawerEdgeClasses }} bg-panel-body shadow-2xl flex flex-col p-6 overflow-y-auto z-10">
            <x-button type="button"
                      variant="ghost"
                      size="sm"
                      icon="bi-x-lg"
                      class="absolute top-4 end-4"
                      :tooltip="$label('nav.close_menu', 'Close Navigation Menu')"
                      @click="drawerOpen = false" />

            <div data-global-nav="drawer" class="flex flex-col gap-4 mt-8">
                @guest
                    <x-button variant="success"
                              :tooltip="$label('auth.open_login_modal', 'Log in or register an account')"
                              @click="drawerOpen = false; $dispatch('open-auth')">
                        {{ $label('auth.login_register', 'Login / Register') }}
                    </x-button>
                @endguest

                @auth
                    <form action="/logout" method="POST" class="w-full">
                        @csrf
                        <x-button type="submit"
                                  variant="danger"
                                  class="w-full"
                                  :tooltip="$label('auth.logout_tooltip', 'Sign out of your account')">
                            {{ $label('auth.logout', 'Logout') }}
                        </x-button>
                    </form>
                @endauth

                @foreach($groupedDrawerNav as $group => $entries)
                    @if($group)
                        @php
                            $drawerGroupSlug = \Illuminate\Support\Str::slug((string) $group) ?: 'group';
                            $drawerGroupPersistKey = 'nav_state:drawer:'.$drawerGroupSlug;
                            $groupLexiconKey = $tocGroupLabelMap[$group]
                                ?? ('label_TableOfContents_Group' . \Illuminate\Support\Str::studly($group));
                        @endphp
                        <div class="flex flex-col gap-2 mb-2"
                             @if($rememberNavState)
                                 x-data="{ expanded: $persist({{ $defaultGroupExpanded }}).as('{{ addslashes($drawerGroupPersistKey) }}') }"
                             @else
                                 x-data="{ expanded: {{ $defaultGroupExpanded }} }"
                             @endif>
                            <button type="button"
                                    @click="expanded = !expanded"
                                    :aria-expanded="expanded"
                                    class="text-xs font-bold text-text-muted uppercase tracking-wider border-b border-panel-border bg-transparent hover:text-text-h flex items-center justify-between w-full p-2 cursor-pointer rounded-sm"
                                    x-tooltip="'{{ addslashes($label('common.toggle_panel', 'Click to expand or collapse panel')) }}'"
                                    title="{{ $label('common.toggle_panel', 'Click to expand or collapse panel') }}">
                                <span>{{ $label($groupLexiconKey, $group) }}</span>
                                <span class="text-xs text-text-muted" x-text="expanded ? '▼' : '▶'"></span>
                            </button>

                            <div class="flex flex-col gap-1" x-show="expanded" x-collapse x-cloak>
                                @foreach($entries as $entry)
                                    @php
                                        $drawerEntryLabel = $label($entry->translation_code_key, $formatEntryFallback($entry->translation_code_key));
                                    @endphp
                                    <x-link :href="$entry->destination_url"
                                            :target="$entry->window_target ?: null"
                                            variant="nav"
                                            class="border-b border-panel-border/50 p-2 block text-start">
                                        {{ $drawerEntryLabel }}
                                    </x-link>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <div class="flex flex-col gap-1 mb-2">
                            @foreach($entries as $entry)
                                @php
                                    $drawerEntryLabel = $label($entry->translation_code_key, $formatEntryFallback($entry->translation_code_key));
                                @endphp
                                <x-link :href="$entry->destination_url"
                                        :target="$entry->window_target ?: null"
                                        variant="nav"
                                        class="border-b border-panel-border/50 p-2 block text-start">
                                    {{ $drawerEntryLabel }}
                                </x-link>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
</div>