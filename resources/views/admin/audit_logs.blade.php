{{-- resources/views/admin/audit_logs.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('admin_label_AuditLogs', 'Administrative Audit Trail'))

@section('content')
<div class="flex flex-col gap-lg">
    <x-grid-wrapper :book="$systemBook">
        <x-slot:content>
            <x-page-header
                :title="lexicon('admin_label_AuditLogs', 'Administrative Audit Trail')"
                :subtitle="lexicon('desc_admin_AuditLogs', 'Immutable 28-day live record of privileged administrative actions with automated private archive rotation.')"
                icon="bi-shield-check">
                <x-slot:actions>
                    <x-badge type="pill"
                        variant="info"
                        icon="bi-clock-history"
                        :tooltip="lexicon('tooltip_AuditLogs_RetentionWindow', 'Records older than 28 days are rotated to private .txt archives automatically')">
                        {{ lexicon('label_AuditLogs_RetentionBadge', '28-Day Rolling Window') }}
                    </x-badge>
                </x-slot:actions>
            </x-page-header>

            {{-- Filter Bar --}}
            <x-tab type="accordion"
                :title="lexicon('label_AuditLogs_FilterRecords', 'Filter Audit Records')"
                icon="bi-funnel"
                :open="true">
                <x-meta type="default"
                    :ajax="false"
                    action="{{ route('admin.audit_logs.index') }}"
                    method="GET">
                    <div class="grid grid-cols-1 md-grid-cols-4 gap-md">
                        <x-metadata type="select"
                            name="action"
                            id="audit-filter-action"
                            :label="lexicon('label_AuditLogs_Action', 'Action')"
                            :tooltip="lexicon('tooltip_AuditLogs_FilterAction', 'Filter entries by specific administrative action')">
                            <option value="">{{ lexicon('opt_AuditLogs_AllActions', 'All Actions') }}</option>
                            @foreach($availableActions ?? [] as $actionOption)
                                <option value="{{ $actionOption }}" @selected(($filters['action'] ?? '') === $actionOption)>
                                    {{ $actionOption }}
                                </option>
                            @endforeach
                        </x-metadata>

                        <x-metadata type="select"
                            name="user_id"
                            id="audit-filter-actor"
                            :label="lexicon('label_AuditLogs_Actor', 'Staff Member')"
                            :tooltip="lexicon('tooltip_AuditLogs_FilterActor', 'Filter entries by the staff member who performed the action')">
                            <option value="">{{ lexicon('opt_AuditLogs_AllActors', 'All Staff Members') }}</option>
                            @foreach($actors ?? [] as $actor)
                                <option value="{{ $actor->id }}" @selected((string) ($filters['user_id'] ?? '') === (string) $actor->id)>
                                    {{ $actor->name }}
                                </option>
                            @endforeach
                        </x-metadata>

                        <x-metadata type="chronological"
                            name="date_from"
                            id="audit-filter-date-from"
                            :value="$filters['date_from'] ?? ''"
                            :label="lexicon('label_AuditLogs_DateFrom', 'From Date')"
                            :placeholder="lexicon('placeholder_AuditLogs_Date', 'YYYY-MM-DD')"
                            :tooltip="lexicon('tooltip_AuditLogs_DateFrom', 'Include records on or after this date')" />

                        <x-metadata type="chronological"
                            name="date_to"
                            id="audit-filter-date-to"
                            :value="$filters['date_to'] ?? ''"
                            :label="lexicon('label_AuditLogs_DateTo', 'To Date')"
                            :placeholder="lexicon('placeholder_AuditLogs_Date', 'YYYY-MM-DD')"
                            :tooltip="lexicon('tooltip_AuditLogs_DateTo', 'Include records on or before this date')" />
                    </div>

                    <div class="border-t-actions pt-4 mt-4 flex flex-row flex-wrap items-center justify-end gap-sm">
                        <x-button type="link"
                            href="{{ route('admin.audit_logs.index') }}"
                            variant="secondary"
                            size="sm"
                            icon="bi-arrow-counterclockwise"
                            :tooltip="lexicon('tooltip_AuditLogs_ResetFilters', 'Clear all active filters')">
                            {{ lexicon('btn_common_Reset', 'Reset') }}
                        </x-button>

                        <x-button type="submit"
                            variant="primary"
                            size="sm"
                            icon="bi-search"
                            :tooltip="lexicon('tooltip_AuditLogs_ApplyFilters', 'Apply selected audit log filters')">
                            {{ lexicon('btn_AuditLogs_Filter', 'Filter Logs') }}
                        </x-button>
                    </div>
                </x-meta>
            </x-tab>

            {{-- Live Read-Only Audit Trail Table --}}
            <x-tab type="accordion"
                :title="lexicon('label_AuditLogs_LiveEntries', 'Live Audit Log Entries')"
                icon="bi-journal-text"
                :open="true">
                <x-table type="admin"
                    id="audit-logs-table"
                    :headers="[
                        lexicon('label_AuditLogs_Timestamp', 'Timestamp'),
                        lexicon('label_AuditLogs_Actor', 'Staff Member'),
                        lexicon('label_AuditLogs_Action', 'Action'),
                        lexicon('label_AuditLogs_Target', 'Target'),
                        lexicon('label_AuditLogs_Summary', 'Change Summary'),
                        lexicon('label_AuditLogs_IpAddress', 'IP Address')
                    ]"
                    :emptyText="lexicon('msg_AuditLogs_NoEntries', 'No administrative audit entries match the current filter.')">
                    @foreach($logs ?? [] as $entry)
                        @php
                            $actionVariant = match (true) {
                                str_contains($entry->action, 'deleted') || str_contains($entry->action, 'rejected') => 'danger',
                                str_contains($entry->action, 'approved') || str_contains($entry->action, 'created') => 'success',
                                default => 'info',
                            };
                        @endphp
                        <tr class="border-b-table-row hover-bg-panel-hover transition-colors">
                            <td class="p-4 text-xs text-muted">
                                {{ $entry->created_at ? $entry->created_at->format('d M Y H:i:s') : '—' }}
                            </td>

                            <td class="p-4">
                                <span class="font-bold text-h block">
                                    {{ $entry->user?->name ?? lexicon('label_AuditLogs_SystemActor', 'System') }}
                                </span>
                                @if($entry->user?->email)
                                    <span class="text-xs text-muted">{{ $entry->user->email }}</span>
                                @endif
                            </td>

                            <td class="p-4">
                                <x-badge type="pill"
                                    :variant="$actionVariant"
                                    :tooltip="lexicon('tooltip_AuditLogs_ActionBadge', 'Recorded administrative action token')">
                                    {{ $entry->action }}
                                </x-badge>
                            </td>

                            <td class="p-4 text-xs text-p">
                                @if($entry->target_type)
                                    <span class="font-bold">{{ $entry->target_type }}</span>
                                    @if($entry->target_id)
                                        <span class="text-muted">#{{ $entry->target_id }}</span>
                                    @endif
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>

                            <td class="p-4 text-sm text-p">
                                {{ $entry->summary }}
                            </td>

                            <td class="p-4 text-xs text-muted">
                                {{ $entry->ip_address ?? '—' }}
                            </td>
                        </tr>
                    @endforeach
                </x-table>

                @if(isset($logs) && $logs->hasPages())
                    <div class="pt-4 flex flex-row flex-wrap items-center justify-between gap-sm">
                        <span class="text-xs text-muted">
                            {{ lexicon('label_AuditLogs_ShowingPage', 'Page') }} {{ $logs->currentPage() }} / {{ $logs->lastPage() }}
                            ({{ $logs->total() }} {{ lexicon('label_AuditLogs_TotalRecords', 'records') }})
                        </span>

                        <div class="flex flex-row items-center gap-xs">
                            @if($logs->previousPageUrl())
                                <x-button type="link"
                                    href="{{ $logs->previousPageUrl() }}"
                                    variant="secondary"
                                    size="sm"
                                    icon="bi-chevron-left"
                                    :tooltip="lexicon('tooltip_common_PreviousPage', 'Go to previous page')">
                                    {{ lexicon('btn_common_Previous', 'Previous') }}
                                </x-button>
                            @endif

                            @if($logs->nextPageUrl())
                                <x-button type="link"
                                    href="{{ $logs->nextPageUrl() }}"
                                    variant="secondary"
                                    size="sm"
                                    icon="bi-chevron-right"
                                    :tooltip="lexicon('tooltip_common_NextPage', 'Go to next page')">
                                    {{ lexicon('btn_common_Next', 'Next') }}
                                </x-button>
                            @endif
                        </div>
                    </div>
                @endif
            </x-tab>

            {{-- Webmaster-Only Private 28-Day Archives --}}
            @if(! empty($isWebmaster))
                <x-tab type="accordion"
                    :title="lexicon('label_AuditLogs_PrivateArchives', 'Rotated Private Archives (Webmaster Only)')"
                    icon="bi-file-earmark-lock"
                    :open="false">
                    <x-table type="admin"
                        id="audit-archives-table"
                        :headers="[
                            lexicon('label_AuditLogs_ArchiveFile', 'Archive File'),
                            lexicon('label_AuditLogs_ArchiveDate', 'Archived At'),
                            lexicon('label_AuditLogs_ArchiveSize', 'File Size'),
                            lexicon('label_common_Actions', 'Actions')
                        ]"
                        :emptyText="lexicon('msg_AuditLogs_NoArchives', 'No rotated 28-day archives have been generated yet.')">
                        @foreach($archives ?? [] as $archive)
                            <tr class="border-b-table-row hover-bg-panel-hover transition-colors">
                                <td class="p-4 font-bold text-h">{{ $archive['filename'] }}</td>
                                <td class="p-4 text-xs text-muted">{{ $archive['modified_at'] }}</td>
                                <td class="p-4 text-xs text-muted">{{ $archive['size_kb'] }}</td>
                                <td class="p-4 text-right">
                                    <x-button type="link"
                                        href="{{ route('admin.audit_logs.archives.download', ['filename' => $archive['filename']]) }}"
                                        variant="secondary"
                                        size="sm"
                                        icon="bi-download"
                                        :tooltip="lexicon('tooltip_AuditLogs_DownloadArchive', 'Download this private plain-text audit archive')">
                                        {{ lexicon('btn_common_Download', 'Download') }}
                                    </x-button>
                                </td>
                            </tr>
                        @endforeach
                    </x-table>
                </x-tab>
            @endif
        </x-slot:content>
    </x-grid-wrapper>
</div>
@endsection