{{-- resources/views/admin/error_logs.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('admin_label_ErrorLogs', 'Error Log Viewer'))

@section('content')
<div class="stack-lg">
    <x-grid-wrapper :book="$systemBook">
        <x-slot:content>
            <x-page-header
                :title="lexicon('admin_label_ErrorLogs', 'Error Log Viewer')"
                :subtitle="lexicon('desc_admin_ErrorLogs', 'Inspect recent secret-redacted server and client error logs, filter by Error Reference ID or severity, and copy safe diagnostic summaries.')"
                icon="bi-bug">
                <x-slot:actions>
                    <x-badge type="pill"
                             variant="info"
                             icon="bi-hdd"
                             :tooltip="lexicon('tooltip_ErrorLogs_FileSize', 'Current active laravel.log size (rotates automatically above 5 MB)')">
                        {{ lexicon('label_ErrorLogs_LogSize', 'Active Log:') }} {{ $logSizeKb ?? '0.0 KB' }}
                    </x-badge>
                </x-slot:actions>
            </x-page-header>

            {{-- Filter Bar --}}
            <x-tab type="accordion"
                   :title="lexicon('label_ErrorLogs_FilterEntries', 'Filter Error Logs')"
                   icon="bi-funnel"
                   :open="true">
                <x-meta type="default"
                        :ajax="false"
                        action="{{ route('admin.error_logs.index') }}"
                        method="GET">
                    <div class="cols-2">
                        <x-metadata type="text"
                                    name="error_id"
                                    id="error-log-filter-id"
                                    :value="$filters['error_id'] ?? ''"
                                    :label="lexicon('label_ErrorLogs_ErrorId', 'Error Reference ID / Keyword')"
                                    :placeholder="lexicon('placeholder_ErrorLogs_ErrorId', 'e.g. ERR-20261215-A1B2')"
                                    :tooltip="lexicon('tooltip_ErrorLogs_FilterErrorId', 'Search by Error Reference ID or message keyword')" />

                        <x-metadata type="select"
                                    name="level"
                                    id="error-log-filter-level"
                                    :label="lexicon('label_ErrorLogs_Severity', 'Severity Level')"
                                    :tooltip="lexicon('tooltip_ErrorLogs_FilterSeverity', 'Filter entries by log severity level')">
                            <option value="">{{ lexicon('opt_ErrorLogs_AllLevels', 'All Severity Levels') }}</option>
                            @foreach($availableLevels ?? [] as $levelOption)
                                <option value="{{ $levelOption }}" @selected(($filters['level'] ?? '') === $levelOption)>
                                    {{ $levelOption }}
                                </option>
                            @endforeach
                        </x-metadata>
                    </div>

                    <div class="form-actions">
                        <x-button type="link"
                                  href="{{ route('admin.error_logs.index') }}"
                                  variant="secondary"
                                  size="sm"
                                  icon="bi-arrow-counterclockwise"
                                  :tooltip="lexicon('tooltip_ErrorLogs_ResetFilters', 'Clear all active filters')">
                            {{ lexicon('btn_common_Reset', 'Reset') }}
                        </x-button>

                        <x-button type="submit"
                                  variant="primary"
                                  size="sm"
                                  icon="bi-search"
                                  :tooltip="lexicon('tooltip_ErrorLogs_ApplyFilters', 'Apply selected error log filters')">
                            {{ lexicon('btn_ErrorLogs_Filter', 'Filter Logs') }}
                        </x-button>
                    </div>
                </x-meta>
            </x-tab>

            {{-- Redacted Error Log Entries Table --}}
            <x-tab type="accordion"
                   :title="lexicon('label_ErrorLogs_RecentEntries', 'Recent Redacted Error Log Entries')"
                   icon="bi-terminal"
                   :open="true">
                <x-table type="admin"
                         id="error-logs-table"
                         :headers="[
                             lexicon('label_ErrorLogs_Timestamp', 'Timestamp'),
                             lexicon('label_ErrorLogs_Severity', 'Severity'),
                             lexicon('label_ErrorLogs_ReferenceId', 'Error Ref ID'),
                             lexicon('label_ErrorLogs_Message', 'Redacted Message'),
                             lexicon('label_common_Actions', 'Actions')
                         ]"
                         :emptyText="lexicon('msg_ErrorLogs_NoEntries', 'No error log entries match the current filter.')">
                    @foreach($entries ?? [] as $entry)
                        @php
                            $levelVariant = match ($entry['level']) {
                                'EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR' => 'danger',
                                'WARNING' => 'warning',
                                default => 'info',
                            };
                        @endphp
                        <x-table type="row">
                            <td class="text-xs font-mono text-muted whitespace-nowrap">
                                {{ $entry['timestamp'] }}
                            </td>

                            <td>
                                <x-badge type="pill"
                                         :variant="$levelVariant"
                                         :tooltip="lexicon('tooltip_ErrorLogs_LevelBadge', 'Log entry severity level')">
                                    {{ $entry['level'] }}
                                </x-badge>
                            </td>

                            <td class="font-mono text-xs">
                                @if(!empty($entry['error_id']))
                                    <div class="cluster-xs">
                                        <x-badge type="pill"
                                                 variant="warning"
                                                 :tooltip="lexicon('tooltip_ErrorLogs_ErrorIdBadge', 'Unique Error Reference ID')">
                                            {{ $entry['error_id'] }}
                                        </x-badge>
                                        <x-button type="button"
                                                  variant="ghost"
                                                  size="sm"
                                                  icon="bi-clipboard"
                                                  :tooltip="lexicon('tooltip_ErrorLogs_CopyRefId', 'Copy Error Reference ID')"
                                                  x-clipboard="'{{ addslashes($entry['error_id']) }}'" />
                                    </div>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>

                            <td class="text-xs font-mono text-p">
                                {{ $entry['message'] }}
                            </td>

                            <x-slot:actions>
                                <x-button type="button"
                                                                          variant="secondary"
                                                                          size="sm"
                                                                          icon="bi-clipboard-check"
                                                                          :tooltip="lexicon('tooltip_ErrorLogs_CopyDiagnostic', 'Copy secret-redacted diagnostic summary to clipboard')"
                                                                          x-clipboard="{{ Js::from($entry['copy_payload']) }}">
                                                                    {{ lexicon('btn_ErrorLogs_CopyDiagnostic', 'Copy') }}
                                                                </x-button>
                            </x-slot:actions>
                        </x-table>
                    @endforeach
                </x-table>
            </x-tab>
        </x-slot:content>
    </x-grid-wrapper>
</div>
@endsection