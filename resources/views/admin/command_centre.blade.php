{{-- resources/views/admin/command_centre.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('admin_label_CommandCentre', 'Command Centre'))

@section('content')
<div x-data="userAvailabilityManager()"
     @ajax-success.window="refreshDOM()"
     x-ref="availabilityHubContent"
     class="stack-lg">

    <x-grid-wrapper :book="$systemBook">
        <x-slot:top>
            <x-page-header :title="lexicon('admin_label_CommandCentre', 'Command Centre')"
                           :subtitle="lexicon('desc_admin_AdminDashboard', 'Monitor roster readiness, leave of absence countdowns, player activity thresholds, and monthly writing metrics.')"
                           icon="bi-speedometer2">
                <x-slot:actions>
                    <x-metadata type="search"
                                name="availability_hub_search"
                                :bare="true"
                                xModel="searchQuery"
                                :placeholder="lexicon('placeholder_AdminDashboard_Search', 'Search player or persona...')"
                                :tooltip="lexicon('tooltip_AdminDashboard_Search', 'Filter players across LOA and activity tables')" />

                    <x-badge type="pill"
                             variant="primary"
                             icon="bi-shield-lock"
                             :tooltip="lexicon('tooltip_AdminDashboard_RoleContext', 'Your active system role and control panel scope')">
                        {{ ucfirst(auth()->user()->role ?? lexicon('label_common_AdminRole', 'Admin')) }} &mdash; {{ lexicon('label_AdminDashboard_MasterControlPanel', 'Master Control Panel') }}
                    </x-badge>
                    @canany(['manage_content_reports', 'access_admin'])
                        <x-button href="{{ route('admin.content_reports.index') }}"
                                  :variant="($openReportsCount ?? 0) > 0 ? 'warning' : 'secondary'"
                                  size="sm"
                                  icon="bi-flag"
                                  :tooltip="lexicon('tooltip_CommandCentre_ContentReports', 'Review flagged content and safety reports')">
                            {{ lexicon('btn_CommandCentre_ContentReports', 'Reports') }} ({{ $openReportsCount ?? 0 }})
                        </x-button>
                    @endcanany
                </x-slot:actions>
            </x-page-header>
        </x-slot:top>

        <x-slot:middle>
            {{-- Top Summary Metric Cards --}}
            <div class="grid grid-cols-1 md-grid-cols-3 lg-grid-cols-6 gap-md w-full mb-4">
                <x-tab type="sub" :tooltip="lexicon('tooltip_AdminDashboard_PendingApps', 'Candidate petitions awaiting review')">
                    <div class="flex flex-row items-center justify-between">
                        <span class="text-2xl font-bold text-accent">{{ $pendingApps ?? 0 }}</span>
                        <i class="bi bi-file-earmark-person text-accent text-xl" aria-hidden="true"></i>
                    </div>
                    <span class="text-xs text-muted uppercase text-wider">{{ lexicon('label_AdminDashboard_PendingApps', 'Pending Petitions') }}</span>
                </x-tab>

                <x-tab type="sub" :tooltip="lexicon('tooltip_AdminDashboard_ActiveUsers', 'Total registered user accounts')">
                    <div class="flex flex-row items-center justify-between">
                        <span class="text-2xl font-bold text-success">{{ $activeUsers ?? 0 }}</span>
                        <i class="bi bi-people text-success text-xl" aria-hidden="true"></i>
                    </div>
                    <span class="text-xs text-muted uppercase text-wider">{{ lexicon('label_AdminDashboard_ActiveUsers', 'Active Users') }}</span>
                </x-tab>

                <x-tab type="sub" :tooltip="lexicon('tooltip_AdminDashboard_Characters', 'Total active personae on the roster')">
                    <div class="flex flex-row items-center justify-between">
                        <span class="text-2xl font-bold text-accent">{{ $totalCharacters ?? 0 }}</span>
                        <i class="bi bi-person-badge text-accent text-xl" aria-hidden="true"></i>
                    </div>
                    <span class="text-xs text-muted uppercase text-wider">{{ lexicon('label_AdminDashboard_Characters', 'Personae') }}</span>
                </x-tab>

                <x-tab type="sub" :tooltip="lexicon('tooltip_AdminDashboard_OpenSlots', 'Available open assignment slots across all divisions')">
                    <div class="flex flex-row items-center justify-between">
                        <span class="text-2xl font-bold text-warning">{{ $openPositions ?? 0 }}</span>
                        <i class="bi bi-person-plus text-warning text-xl" aria-hidden="true"></i>
                    </div>
                    <span class="text-xs text-muted uppercase text-wider">{{ lexicon('label_AdminDashboard_OpenSlots', 'Open Assignments') }}</span>
                </x-tab>

                <x-tab type="sub" :tooltip="lexicon('tooltip_AdminDashboard_OnLoaCount', 'Total players currently on Leave of Absence or Extended Leave')">
                    <div class="flex flex-row items-center justify-between">
                        <span class="text-2xl font-bold text-warning">{{ $loaCount ?? 0 }}</span>
                        <i class="bi bi-calendar-range text-warning text-xl" aria-hidden="true"></i>
                    </div>
                    <span class="text-xs text-muted uppercase text-wider">{{ lexicon('label_AdminDashboard_OnLoaCount', 'Players on LOA / ELOA') }}</span>
                </x-tab>

                <x-tab type="sub" :tooltip="lexicon('tooltip_AdminDashboard_InactiveCount', 'Active players exceeding the login inactivity threshold')">
                    <div class="flex flex-row items-center justify-between">
                        <span class="text-2xl font-bold {{ ($flaggedInactiveCount ?? 0) > 0 ? 'text-danger' : 'text-success' }}">{{ $flaggedInactiveCount ?? 0 }}</span>
                        <i class="bi bi-exclamation-triangle {{ ($flaggedInactiveCount ?? 0) > 0 ? 'text-danger' : 'text-success' }} text-xl" aria-hidden="true"></i>
                    </div>
                    <span class="text-xs text-muted uppercase text-wider">
                        {{ lexicon('label_AdminDashboard_InactiveCount', 'Flagged Inactive') }} (&gt;{{ $inactivityThresholdDays ?? 30 }}d)
                    </span>
                </x-tab>
            </div>
        </x-slot:middle>

        <x-slot:bottom>
            <div x-ref="table-wrapper" class="stack-lg">
                {{-- PANEL 1: ACTIVE LOA / ELOA ROSTER & COUNTDOWN HUB --}}
                <x-tab type="accordion"
                       :title="lexicon('label_AdminDashboard_LoaHubTitle', 'Active LOA & ELOA Roster')"
                       icon="bi-calendar2-week"
                       :open="true">
                    <x-slot:top>
                        <x-badge type="pill" variant="warning">
                            {{ $loaCount ?? 0 }} {{ lexicon('label_Dashboard_OnLeave', 'On Leave (LOA / ELOA)') }}
                        </x-badge>
                    </x-slot:top>

                    <x-table type="admin"
                             :headers="[
                                 lexicon('label_common_Name', 'Player'),
                                 lexicon('label_AdminDashboard_Characters', 'Personae'),
                                 lexicon('label_common_Status', 'Leave Type'),
                                 lexicon('label_Dashboard_ExpectedReturnDate', 'Expected Return Date'),
                                 lexicon('label_AdminDashboard_DaysRemaining', 'Countdown'),
                                 lexicon('label_common_Actions', 'Actions')
                             ]"
                             :emptyText="lexicon('msg_AdminDashboard_NoActiveLoa', 'No players are currently on Leave of Absence.')">
                        @foreach($loaPlayers ?? [] as $loaUser)
                            <x-table type="row"
                                     data-search-item
                                     data-loa-user-item
                                     data-id="{{ $loaUser->id }}"
                                     data-name="{{ $loaUser->name }}"
                                     data-username="{{ $loaUser->name }}"
                                     x-show="isItemVisible({{ $loaUser->id }})">
                                <td class="font-bold text-h">{{ $loaUser->name }}</td>
                                <td class="text-muted">{{ $loaUser->persona_names }}</td>
                                <td>
                                    <x-badge type="pill" :variant="$loaUser->leave_type === 'ELOA' ? 'danger' : 'warning'">
                                        {{ $loaUser->leave_type }}
                                    </x-badge>
                                </td>
                                <td class="font-mono text-xs text-p">{{ $loaUser->return_display }}</td>
                                <td>
                                    @if($loaUser->days_remaining === null)
                                        <x-badge type="pill" variant="muted">{{ lexicon('status_Loa_Indefinite', 'Indefinite') }}</x-badge>
                                    @elseif($loaUser->is_expired)
                                        <x-badge type="pill" variant="danger" icon="bi-exclamation-octagon">
                                            {{ lexicon('status_Loa_OverdueBy', 'Overdue by') }} {{ abs($loaUser->days_remaining) }} {{ Str::plural('day', abs($loaUser->days_remaining)) }}
                                        </x-badge>
                                    @elseif($loaUser->days_remaining === 0)
                                        <x-badge type="pill" variant="info">{{ lexicon('status_Loa_DueBackToday', 'Due Back Today') }}</x-badge>
                                    @else
                                        <x-badge type="pill" variant="success">
                                            {{ $loaUser->days_remaining }} {{ Str::plural('day', $loaUser->days_remaining) }} {{ lexicon('status_Loa_Left', 'left') }}
                                        </x-badge>
                                    @endif
                                </td>
                                <x-slot:actions>
                                    <x-button type="button"
                                              variant="success"
                                              size="sm"
                                              icon="bi-check2-circle"
                                              :tooltip="lexicon('tooltip_AdminDashboard_ClearLoa', 'Clear LOA status and return player personae to Active Duty')"
                                              @click="quickClearLoa({{ $loaUser->id }}, '{{ addslashes($loaUser->name) }}')">
                                        {{ lexicon('btn_AdminDashboard_ClearLoa', 'Return to Duty') }}
                                    </x-button>

                                    <x-button type="button"
                                              variant="secondary"
                                              size="sm"
                                              icon="bi-calendar-plus"
                                              :tooltip="lexicon('tooltip_AdminDashboard_ExtendLoa', 'Modify or extend expected return date')"
                                              @click="openModal({{ $loaUser->id }}, '{{ addslashes($loaUser->name) }}', true, '{{ $loaUser->return_date ?? '' }}')">
                                        {{ lexicon('btn_AdminDashboard_ExtendLoa', 'Update / Extend') }}
                                    </x-button>

                                    <x-button type="button"
                                              variant="ghost"
                                              size="sm"
                                              icon="bi-bell"
                                              :tooltip="lexicon('tooltip_AdminDashboard_PingPlayer', 'Send an automated activity or LOA check-in alert via enabled channels')"
                                              @click="sendPlayerPing({{ $loaUser->id }}, '{{ addslashes($loaUser->name) }}', 'loa')">
                                        {{ lexicon('btn_AdminDashboard_PingPlayer', 'Ping Player') }}
                                    </x-button>
                                </x-slot:actions>
                            </x-table>
                        @endforeach
                    </x-table>
                </x-tab>

                {{-- PANEL 2: PLAYER ACTIVITY & INACTIVITY AUDIT --}}
                <x-tab type="accordion"
                       :title="lexicon('label_AdminDashboard_InactivityTitle', 'Player Activity & Inactivity Audit')"
                       icon="bi-activity"
                       :open="true">
                    <x-slot:top>
                        <x-badge type="pill" variant="info">
                            {{ lexicon('label_AdminDashboard_Threshold', 'Inactivity Threshold:') }} {{ $inactivityThresholdDays ?? 30 }} {{ lexicon('label_common_Days', 'days') }}
                        </x-badge>
                    </x-slot:top>

                    <x-table type="admin"
                             :headers="[
                                 lexicon('label_common_Name', 'Player'),
                                 lexicon('label_AdminDashboard_Characters', 'Personae'),
                                 lexicon('label_common_Status', 'Duty Status'),
                                 lexicon('label_AdminDashboard_LastLogin', 'Last Login'),
                                 lexicon('label_AdminDashboard_LastPost', 'Last Post'),
                                 lexicon('label_common_Actions', 'Actions')
                             ]"
                             :emptyText="lexicon('msg_AdminDashboard_NoPlayers', 'No registered players found.')">
                        @foreach($playerActivity ?? [] as $player)
                            <x-table type="row"
                                     data-search-item
                                     data-loa-user-item
                                     data-id="{{ $player->id }}"
                                     data-name="{{ $player->name }}"
                                     data-username="{{ $player->name }}"
                                     x-show="isItemVisible({{ $player->id }})">
                                <td>
                                    <div class="cluster-xs">
                                        <span class="font-bold text-h">{{ $player->name }}</span>
                                        <span class="text-xs text-muted">({{ ucfirst($player->role) }})</span>
                                    </div>
                                </td>
                                <td class="text-muted">{{ $player->persona_names }}</td>
                                <td>
                                    @if($player->is_inactive)
                                        <x-badge type="pill" variant="danger" icon="bi-exclamation-triangle">
                                            {{ lexicon('status_Users_Inactive', 'Inactive') }} ({{ $player->days_since_login }}d)
                                        </x-badge>
                                    @elseif($player->is_on_loa)
                                        <x-badge type="pill" :variant="$player->leave_type === 'ELOA' ? 'danger' : 'warning'">
                                            {{ $player->leave_type }}
                                        </x-badge>
                                    @else
                                        <x-badge type="pill" variant="success">{{ lexicon('status_Users_Active', 'Active') }}</x-badge>
                                    @endif
                                </td>
                                <td>
                                    <span class="{{ $player->is_inactive ? 'text-danger font-bold' : 'text-p' }}">
                                        {{ $player->last_login_human }}
                                    </span>
                                    <span class="block text-xs text-muted">{{ $player->last_login_date }}</span>
                                </td>
                                <td class="text-xs text-muted">{{ $player->last_post_human }}</td>
                                <x-slot:actions>
                                    <x-button type="button"
                                              variant="secondary"
                                              size="sm"
                                              icon="bi-calendar-event"
                                              :tooltip="lexicon('tooltip_Users_SelectLoaStatus', 'Set duty or leave status')"
                                              @click="openModal({{ $player->id }}, '{{ addslashes($player->name) }}', {{ $player->is_on_loa ? 'true' : 'false' }}, '{{ $player->return_date ?? '' }}')">
                                        {{ lexicon('label_Users_StatusLoa', 'LOA') }}
                                    </x-button>

                                    <x-button type="button"
                                              variant="ghost"
                                              size="sm"
                                              icon="bi-bell"
                                              :tooltip="lexicon('tooltip_AdminDashboard_PingPlayer', 'Send an automated activity or LOA check-in alert via enabled channels')"
                                              @click="sendPlayerPing({{ $player->id }}, '{{ addslashes($player->name) }}', 'inactivity')">
                                        {{ lexicon('btn_AdminDashboard_PingPlayer', 'Ping Player') }}
                                    </x-button>
                                </x-slot:actions>
                            </x-table>
                        @endforeach
                    </x-table>
                </x-tab>

                {{-- PANEL 3: MONTHLY WRITER METRICS SCOREBOARD --}}
                <x-tab type="accordion"
                       :title="lexicon('label_AdminDashboard_MonthlyWriting', 'Monthly Writing Activity') . ' (' . now()->format('F Y') . ')'"
                       icon="bi-bar-chart-fill"
                       :open="true">
                    <x-table type="admin"
                             :headers="[
                                 lexicon('col_Metrics_UserName', 'Player Name'),
                                 lexicon('col_Metrics_PersonaName', 'Persona Name'),
                                 lexicon('col_Metrics_PostsCount', 'Folios This Month'),
                                 lexicon('col_Metrics_WordsCount', 'Words This Month')
                             ]"
                             :emptyText="lexicon('msg_Metrics_Empty', 'No writing activity recorded for this month yet.')">
                        @foreach($currentMonthMetrics ?? [] as $metric)
                            <x-table type="row">
                                <td class="font-bold text-h">{{ $metric->user_name }}</td>
                                <td class="text-muted">{{ $metric->persona_name ?? lexicon('label_common_UnassignedOoc', 'Unassigned / OOC') }}</td>
                                <td>
                                    <x-badge type="pill" variant="primary">{{ $metric->post_count }}</x-badge>
                                </td>
                                <td class="text-right font-bold text-success">{{ number_format($metric->total_words) }}</td>
                            </x-table>
                        @endforeach
                    </x-table>
                </x-tab>

                {{-- PANEL 4: DATABASE SPACE & TABLE HEALTH (CACHED DAILY) --}}
                @php
                    $dbHealth = $databaseHealth ?? [];
                    $dbAvailable = (bool) ($dbHealth['available'] ?? false);
                    $dbStatus = (string) ($dbHealth['status'] ?? 'healthy');
                    $dbVariant = (string) ($dbHealth['badge_variant'] ?? 'success');
                    $dbUsedMb = number_format((float) ($dbHealth['used_mb'] ?? 0), 2);
                    $dbCapMb = (int) ($dbHealth['cap_mb'] ?? 512);
                    $dbPercent = number_format((float) ($dbHealth['usage_percent'] ?? 0), 1);
                @endphp
                <x-tab type="accordion"
                       :title="lexicon('label_AdminDashboard_DatabaseHealth', 'Database Space & Table Health')"
                       icon="bi-database-check"
                       :open="$dbStatus !== 'healthy'">
                    <x-slot:top>
                        <x-badge type="pill" :variant="$dbAvailable ? $dbVariant : 'muted'" icon="bi-hdd">
                            @if($dbAvailable)
                                {{ $dbUsedMb }} MB / {{ $dbCapMb }} MB ({{ $dbPercent }}%)
                            @else
                                {{ lexicon('label_AdminDashboard_DbHealthUnavailable', 'Metrics Unavailable') }}
                            @endif
                        </x-badge>
                    </x-slot:top>

                    <div class="stack-md">
                        @if($dbAvailable && $dbStatus === 'critical')
                            <x-alert type="danger"
                                     icon="bi-exclamation-octagon"
                                     :title="lexicon('label_AdminDashboard_DbCriticalTitle', 'Database Space Critical (90%+ of Cap)')">
                                {{ lexicon('msg_AdminDashboard_DbCriticalBody', 'Your database has reached 90% or more of its configured shared-hosting cap. Review pruning caps in Global Configurations or export and archive older records.') }}
                            </x-alert>
                        @elseif($dbAvailable && $dbStatus === 'warning')
                            <x-alert type="warning"
                                     icon="bi-exclamation-triangle"
                                     :title="lexicon('label_AdminDashboard_DbWarningTitle', 'Database Space Warning (80%+ of Cap)')">
                                {{ lexicon('msg_AdminDashboard_DbWarningBody', 'Your database has exceeded 80% of its configured shared-hosting cap. Consider tightening revision or AI conversation retention caps in Global Configurations.') }}
                            </x-alert>
                        @endif

                        <x-tab type="sub" layout="row">
                            <span class="text-xs font-bold text-muted uppercase text-wider">
                                {{ lexicon('label_AdminDashboard_RuntimeDrivers', 'Active Storage Drivers') }}
                            </span>
                            <div class="cluster-xs">
                                <x-badge type="pill" variant="info" icon="bi-database">
                                    DB: {{ strtoupper((string) ($dbHealth['driver'] ?? 'mysql')) }} ({{ (int) ($dbHealth['table_count'] ?? 0) }} {{ lexicon('label_AdminDashboard_Tables', 'tables') }})
                                </x-badge>
                                <x-badge type="pill" variant="muted" icon="bi-lightning">
                                    Cache: {{ strtoupper((string) ($dbHealth['cache_driver'] ?? 'database')) }}
                                </x-badge>
                                <x-badge type="pill" variant="muted" icon="bi-person-vcard">
                                    Sessions: {{ strtoupper((string) ($dbHealth['session_driver'] ?? 'database')) }}
                                </x-badge>
                            </div>
                        </x-tab>

                        @if($dbAvailable)
                                <x-table type="admin"
                                    :headers="[
                                        lexicon('col_DbHealth_TableName', 'Table Name'),
                                        lexicon('col_DbHealth_RowEstimate', 'Estimated Rows'),
                                        lexicon('col_DbHealth_SizeMb', 'Size (MB)')
                                    ]"
                                    :emptyText="lexicon('msg_DbHealth_NoTables', 'No database tables reported.')">
                                    @foreach($dbHealth['top_tables'] ?? [] as $tableRow)
                                        <x-table type="row">
                                            <td class="font-mono text-xs text-accent">{{ $tableRow['table_name'] }}</td>
                                            <td class="text-sm text-p">{{ number_format((int) ($tableRow['row_estimate'] ?? 0)) }}</td>
                                            <td class="text-right font-mono text-xs text-h">{{ number_format((float) ($tableRow['size_mb'] ?? 0), 2) }} MB</td>
                                        </x-table>
                                    @endforeach
                                </x-table>
                            @endif
                        </div>
                    </x-tab>

                    {{-- PANEL 5: LOCAL MEDIA STORAGE QUOTA GAUGE (MODULE 8) --}}
                    @php
                        $quota = $mediaQuota ?? [];
                        $quotaStatus = (string) ($quota['status'] ?? 'nominal');
                        $quotaVariant = match ($quotaStatus) {
                            'critical' => 'danger',
                            'warning'  => 'warning',
                            default    => 'success',
                        };
                        $quotaUsedMb = number_format((float) ($quota['used_mb'] ?? 0), 2);
                        $quotaCapMb = (int) ($quota['quota_mb'] ?? 500);
                        $quotaPercent = number_format((float) ($quota['percent_used'] ?? 0), 1);
                        $quotaFiles = number_format((int) ($quota['file_count'] ?? 0));
                    @endphp
                    <x-tab type="accordion"
                        :title="lexicon('label_AdminDashboard_MediaQuota', 'Local Media Storage Quota (Module 8)')"
                        icon="bi-hdd-stack"
                        :open="$quotaStatus !== 'nominal'">
                        <x-slot:top>
                            <x-badge type="pill" :variant="$quotaVariant" icon="bi-images">
                                {{ $quotaUsedMb }} MB / {{ $quotaCapMb }} MB ({{ $quotaPercent }}%)
                            </x-badge>
                        </x-slot:top>

                        <div class="stack-md">
                            @if($quotaStatus === 'critical')
                                <x-alert type="danger"
                                    icon="bi-exclamation-octagon"
                                    :title="lexicon('label_AdminDashboard_MediaCriticalTitle', 'Local Media Quota Critical (90%+ of Cap)')">
                                    {{ lexicon('msg_AdminDashboard_MediaCriticalBody', 'Your local media directories have reached 90% or more of the configured MB quota. Prune orphaned media, convert legacy images to WebP in Assets, or switch to S3-compatible object storage in Global Configurations.') }}
                                </x-alert>
                            @elseif($quotaStatus === 'warning')
                                <x-alert type="warning"
                                    icon="bi-exclamation-triangle"
                                    :title="lexicon('label_AdminDashboard_MediaWarningTitle', 'Local Media Quota Warning (80%+ of Cap)')">
                                    {{ lexicon('msg_AdminDashboard_MediaWarningBody', 'Your local media directories have exceeded 80% of the configured MB quota. Consider pruning orphaned media or running the WebP batch converter in Assets.') }}
                                </x-alert>
                            @endif

                            <x-tab type="sub" layout="row">
                                <span class="text-xs font-bold text-muted uppercase text-wider">
                                    {{ lexicon('label_AdminDashboard_MediaFootprint', 'Local Media Footprint') }}
                                </span>
                                <div class="cluster-xs">
                                    <x-badge type="pill" variant="info" icon="bi-files">
                                        {{ $quotaFiles }} {{ lexicon('label_AdminDashboard_MediaFiles', 'files') }}
                                    </x-badge>
                                    @canany(['manage_assets', 'access_admin'])
                                        <x-button href="{{ route('admin.assets.index') }}"
                                            variant="secondary"
                                            size="sm"
                                            icon="bi-tools"
                                            :tooltip="lexicon('tooltip_AdminDashboard_OpenAssets', 'Open Assets Hub to prune orphans or convert legacy images to WebP')">
                                            {{ lexicon('btn_AdminDashboard_ManageAssets', 'Manage Assets') }}
                                        </x-button>
                                    @endcanany
                                </div>
                            </x-tab>
                        </div>
                    </x-tab>
                </div>
            </x-slot:bottom>
    </x-grid-wrapper>

    {{-- MODAL: QUICK-ACTION LOA / ELOA UPDATE & EXTENSION MODAL --}}
    <x-modal show="modals.loa.open" onClose="closeModal()" maxWidth="max-w-lg">
        <x-slot:top>
            <span x-text="'{{ addslashes(lexicon('label_AdminDashboard_ManageLoaModal', 'Manage Player Leave of Absence')) }}: ' + modals.loa.userName"></span>
        </x-slot:top>

        <x-meta type="modal" xAction="modals.loa.action" xMethod="modals.loa.method">
            <x-metadata type="select"
                        name="is_on_loa"
                        id="hub-loa-status-select"
                        xModel="modals.loa.is_on_loa"
                        :label="lexicon('label_Dashboard_DutyAvailability', 'Duty Availability')"
                        :tooltip="lexicon('tooltip_Users_SelectLoaStatus', 'Set player duty or leave status')">
                <option value="0">{{ lexicon('label_ChronologicalRegisters_StatusActive', 'Active Duty') }}</option>
                <option value="1">{{ lexicon('label_Dashboard_OnLeave', 'On Leave (LOA / ELOA)') }}</option>
            </x-metadata>

            <div x-show="String(modals.loa.is_on_loa) === '1'" x-cloak class="stack-md">
                <x-metadata type="chronological"
                            name="loa_return_date"
                            id="hub-loa-return-date"
                            xModel="modals.loa.loa_return_date"
                            :label="lexicon('label_Dashboard_ExpectedReturnDate', 'Expected Return Date')"
                            :tooltip="lexicon('tooltip_Users_LoaReturnDate', 'Expected return date from leave (leave > 30 days automatically logs as ELOA)')" />

                <x-metadata type="text"
                            name="reason"
                            id="hub-loa-reason"
                            xModel="modals.loa.reason"
                            :label="lexicon('label_ChronologicalRegisters_ReasonJustification', 'Reason / Note (Optional)')"
                            :placeholder="lexicon('label_Dashboard_LoaReasonPlaceholder', 'e.g. Holiday, exams...')"
                            :tooltip="lexicon('tooltip_Dashboard_LoaReason', 'Optional note logged in the chronological service register')" />
            </div>

            <x-slot:bottom>
                <x-button type="button"
                          variant="secondary"
                          :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                          @click="closeModal()">
                    {{ lexicon('btn_common_Cancel', 'Cancel') }}
                </x-button>

                <x-button type="submit"
                          variant="primary"
                          icon="bi-save"
                          :tooltip="lexicon('tooltip_common_Save', 'Save LOA status changes')">
                    {{ lexicon('btn_common_Save', 'Save Changes') }}
                </x-button>
            </x-slot:bottom>
        </x-meta>
    </x-modal>
</div>
@endsection