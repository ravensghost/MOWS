{{-- resources/views/modules/user_account_summary.blade.php --}}
{{-- @ModuleManifest({ "name": "User Account & Status", "description": "Displays the owning account writer, OOC duty availability status (Active, LOA, or ELOA), and social channels. Adapts cleanly to sidebar, top, bottom, or main grid cells.", "icon": "bi-person-circle", "fields": { "title": { "type": "text", "label": "Module Title", "default": "Account & Status" } } }) --}}
@php
    $rawOptions = $moduleSettings
        ?? $module?->pivot?->book_config
        ?? $module?->pivot?->instance_options
        ?? $widget?->pivot?->instance_options
        ?? [];
    $options = is_string($rawOptions) ? (json_decode($rawOptions, true) ?: []) : (is_array($rawOptions) ? $rawOptions : []);

    $rawTitle = trim((string) ($options['title'] ?? ''));
    $title = $rawTitle !== '' ? $rawTitle : lexicon('label_Sidebar_DefaultTitle', 'Account & Status');

    $targetPersona = $persona ?? $character ?? null;
    $targetUser = $user ?? $targetPersona?->user ?? auth()->user();

    $divisionColour = trim((string) ($targetPersona?->assignment?->division?->division_base_colour ?? ''));
    $divisionStyle = $divisionColour !== ''
        ? "--division-colour: {$divisionColour}; --section-color: {$divisionColour};"
        : null;

    $isOnLoa = (bool) ($targetUser?->is_on_loa ?? false);
    $loaReturnDate = $targetUser?->loa_return_date ?? null;

    $dutyStatusKey = 'active';
    if ($isOnLoa) {
        if ($loaReturnDate) {
            $daysAway = now()->startOfDay()->diffInDays($loaReturnDate->copy()->startOfDay(), false);
            $dutyStatusKey = $daysAway > 30 ? 'eloa' : 'loa';
        } else {
            $dutyStatusKey = 'loa';
        }
    }

    $statusBadge = match($dutyStatusKey) {
        'active' => 'success',
        'loa' => 'warning',
        'eloa' => 'danger',
        default => 'primary',
    };

    $statusLabel = match($dutyStatusKey) {
        'active' => lexicon('label_ChronologicalRegisters_StatusActive', 'Active'),
        'loa' => lexicon('label_ChronologicalRegisters_StatusLoa', 'Leave of Absence (LOA)'),
        'eloa' => lexicon('label_ChronologicalRegisters_StatusEloa', 'Extended Leave of Absence (ELOA)'),
        default => strtoupper($dutyStatusKey),
    };

    $formattedReturnDate = $loaReturnDate
        ? (function_exists('world_date') ? world_date($loaReturnDate, 'd M Y') : $loaReturnDate->format('d M Y'))
        : null;

    $twitter = $targetUser?->twitter_handle ?? null;
    $facebook = $targetUser?->facebook_handle ?? null;
    $facebookUrl = $facebook && \Illuminate\Support\Str::startsWith($facebook, ['http://', 'https://'])
        ? $facebook
        : ($facebook ? 'https://facebook.com/' . ltrim($facebook, '/') : null);
@endphp

<x-tab type="accordion"
       :title="$title"
       icon="bi-person-circle"
       :open="true"
       :style="$divisionStyle"
       :class="$divisionColour !== '' ? 'border-divisions' : ''"
       :headerClass="$divisionColour !== '' ? 'border-l-divisions' : ''">
    @if($targetUser)
        <div class="flex flex-row flex-wrap gap-md w-full">
            {{-- Account Writer --}}
            <x-tab type="sub"
                   :title="lexicon('label_Sidebar_Writer', 'Account Writer')"
                   icon="bi-person-badge"
                   class="flex-grow">
                <span class="text-sm font-bold text-h">{{ $targetUser->user_handle ?? $targetUser->name }}</span>
            </x-tab>

            {{-- User OOC Duty Status --}}
            <x-tab type="sub"
                   :title="lexicon('label_Sidebar_DutyStatus', 'Duty Status')"
                   icon="bi-activity"
                   class="flex-grow">
                <div class="flex flex-row flex-wrap items-center gap-xs">
                    <x-badge type="pill"
                             :variant="$statusBadge"
                             :tooltip="lexicon('tooltip_Sidebar_CurrentDutyStatus', 'Current account duty availability')">
                        {{ $statusLabel }}
                    </x-badge>

                    @if($isOnLoa && $formattedReturnDate)
                        <span class="text-xs text-muted">
                            {{ lexicon('label_Dashboard_ExpectedReturnDate', 'Expected Return') }}: {{ $formattedReturnDate }}
                        </span>
                    @endif
                </div>
            </x-tab>

            {{-- Social Channels --}}
            @if($twitter || $facebookUrl)
                <x-tab type="sub"
                       :title="lexicon('label_Sidebar_Socials', 'Social Channels')"
                       icon="bi-share"
                       class="flex-grow">
                    <div class="flex flex-row flex-wrap gap-sm items-center">
                        @if($twitter)
                            <a href="https://twitter.com/{{ ltrim($twitter, '@') }}"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="text-xs text-accent hover-text-h flex flex-row items-center gap-xs no-underline transition-colors"
                               x-tooltip="'{{ addslashes(lexicon('tooltip_Sidebar_TwitterProfile', 'View writer on X (Twitter)')) }}'"
                               title="{{ lexicon('tooltip_Sidebar_TwitterProfile', 'View writer on X (Twitter)') }}"
                               aria-label="{{ lexicon('tooltip_Sidebar_TwitterProfile', 'View writer on X (Twitter)') }}">
                                <i class="bi bi-twitter-x" aria-hidden="true"></i>
                                <span>{{ '@' . ltrim($twitter, '@') }}</span>
                            </a>
                        @endif

                        @if($facebookUrl)
                            <a href="{{ $facebookUrl }}"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="text-xs text-accent hover-text-h flex flex-row items-center gap-xs no-underline transition-colors"
                               x-tooltip="'{{ addslashes(lexicon('tooltip_Sidebar_FacebookProfile', 'View writer on Facebook')) }}'"
                               title="{{ lexicon('tooltip_Sidebar_FacebookProfile', 'View writer on Facebook') }}"
                               aria-label="{{ lexicon('tooltip_Sidebar_FacebookProfile', 'View writer on Facebook') }}">
                                <i class="bi bi-facebook" aria-hidden="true"></i>
                                <span>{{ lexicon('label_Sidebar_FacebookLink', 'Facebook') }}</span>
                            </a>
                        @endif
                    </div>
                </x-tab>
            @endif
        </div>
    @else
        <div class="bg-panel-sub border-dashed-panel border-rounded p-panel-body text-center">
            <span class="text-sm text-muted font-italic">{{ lexicon('msg_common_NoData', 'No information provided.') }}</span>
        </div>
    @endif
</x-tab>