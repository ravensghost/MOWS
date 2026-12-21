{{-- resources/views/admin/content_reports.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('admin_label_ContentReports', 'Content Moderation & Reports'))

@section('content')
@php
    $managerI18n = [
        'memberFallback' => lexicon('label_common_Member', 'Member'),
        'applyingTitle' => lexicon('msg_Reports_ApplyingTitle', 'Applying Moderation Action...'),
        'applyingHtml' => lexicon('msg_Reports_ApplyingHtml', 'Recording decision in audit trail...'),
        'actionSuccess' => lexicon('msg_Reports_ActionApplied', 'Moderation action applied and logged.'),
        'actionError' => lexicon('msg_Reports_ActionFailed', 'Unable to apply moderation action.'),
        'errorTitle' => lexicon('label_common_Error', 'Error'),
    ];
@endphp

<div class="stack-lg"
     x-data="contentReportManager({{ Js::from($managerI18n) }})"
     @ajax-success.window="refreshDOM()">

    <x-grid-wrapper :book="$systemBook">
        <x-slot:content>
            <x-page-header
                :title="lexicon('admin_label_ContentReports', 'Content Moderation & Reports')"
                :subtitle="lexicon('desc_admin_ContentReports', 'Review player-submitted safety reports with scoped correspondence access, frozen evidence snapshots, and audited one-click moderation actions.')"
                icon="bi-flag">
                <x-slot:actions>
                    <x-badge type="pill"
                             :variant="($openCount ?? 0) > 0 ? 'warning' : 'success'"
                             icon="bi-exclamation-circle"
                             :tooltip="lexicon('tooltip_Reports_PendingCount', 'Reports currently awaiting staff review')">
                        {{ $openCount ?? 0 }} {{ lexicon('label_Reports_Pending', 'Pending') }}
                    </x-badge>
                </x-slot:actions>
            </x-page-header>

            {{-- Filter Bar --}}
            <x-tab type="accordion"
                   :title="lexicon('label_Reports_FilterQueue', 'Filter Moderation Queue')"
                   icon="bi-funnel"
                   :open="true">
                <x-meta type="default"
                        :ajax="false"
                        action="{{ route('admin.content_reports.index') }}"
                        method="GET">
                    <div class="cols-2">
                        <x-metadata type="select"
                                    name="status"
                                    id="report-filter-status"
                                    :label="lexicon('label_common_Status', 'Report Status')"
                                    :tooltip="lexicon('tooltip_Reports_FilterStatus', 'Filter reports by workflow status')">
                            <option value="">{{ lexicon('opt_Reports_AllStatuses', 'All Statuses') }}</option>
                            <option value="open" @selected(($filters['status'] ?? '') === 'open')>{{ lexicon('status_Reports_Open', 'Open') }}</option>
                            <option value="reviewing" @selected(($filters['status'] ?? '') === 'reviewing')>{{ lexicon('status_Reports_Reviewing', 'Reviewing') }}</option>
                            <option value="resolved" @selected(($filters['status'] ?? '') === 'resolved')>{{ lexicon('status_Reports_Resolved', 'Resolved') }}</option>
                            <option value="dismissed" @selected(($filters['status'] ?? '') === 'dismissed')>{{ lexicon('status_Reports_Dismissed', 'Dismissed') }}</option>
                        </x-metadata>

                        <x-metadata type="select"
                                    name="reason"
                                    id="report-filter-reason"
                                    :label="lexicon('label_Reports_ReasonCategory', 'Reason Category')"
                                    :tooltip="lexicon('tooltip_Reports_FilterReason', 'Filter reports by safety or policy category')">
                            <option value="">{{ lexicon('opt_Reports_AllReasons', 'All Categories') }}</option>
                            @foreach($reasonCategories ?? [] as $reasonKey => $reasonLabel)
                                <option value="{{ $reasonKey }}" @selected(($filters['reason'] ?? '') === $reasonKey)>
                                    {{ $reasonLabel }}
                                </option>
                            @endforeach
                        </x-metadata>
                    </div>

                    <div class="border-t-actions pt-2 mt-4 flex flex-row flex-wrap items-center justify-end gap-sm">
                        <x-button href="{{ route('admin.content_reports.index') }}"
                                  variant="secondary"
                                  size="sm"
                                  icon="bi-arrow-counterclockwise"
                                  :tooltip="lexicon('tooltip_Reports_ResetFilters', 'Clear all moderation filters')">
                            {{ lexicon('btn_common_Reset', 'Reset') }}
                        </x-button>

                        <x-button type="submit"
                                  variant="primary"
                                  size="sm"
                                  icon="bi-search"
                                  :tooltip="lexicon('tooltip_Reports_ApplyFilters', 'Apply moderation queue filters')">
                            {{ lexicon('btn_Reports_Filter', 'Filter Queue') }}
                        </x-button>
                    </div>
                </x-meta>
            </x-tab>

            {{-- Moderation Queue Table --}}
            <x-tab type="accordion"
                   :title="lexicon('label_Reports_QueueTable', 'Submitted Content Reports')"
                   icon="bi-shield-exclamation"
                   :open="true">
                <div x-ref="contentReportsContent">
                    <x-table type="admin"
                             id="content-reports-table"
                             :headers="[
                                 lexicon('label_Reports_SubmittedAt', 'Submitted'),
                                 lexicon('label_Reports_Target', 'Flagged Item'),
                                 lexicon('label_Reports_ReasonCategory', 'Reason'),
                                 lexicon('label_Reports_Reporter', 'Reporter'),
                                 lexicon('label_common_Status', 'Status'),
                                 lexicon('label_common_Actions', 'Actions')
                             ]"
                             :emptyText="lexicon('msg_Reports_NoEntries', 'No content reports match the current filter.')">
                        @foreach($reports ?? [] as $report)
                            @php
                                $statusVariant = match ($report->report_status) {
                                    'open' => 'danger',
                                    'reviewing' => 'warning',
                                    'resolved' => 'success',
                                    default => 'muted',
                                };
                                $reasonLabel = $reasonCategories[$report->reason_category] ?? $report->reason_category;
                            @endphp
                            <x-table type="row">
                                <td class="text-xs text-muted">
                                    {{ $report->created_at ? $report->created_at->format('d M Y H:i') : '—' }}
                                </td>

                                <td>
                                    <span class="font-bold text-h block">
                                        {{ $report->targetTypeLabel() }} #{{ $report->reportable_id }}
                                    </span>
                                    @if(! $report->reportable)
                                        <span class="text-xs text-muted font-italic">
                                            {{ lexicon('label_Reports_TargetRemoved', 'Target removed') }}
                                            @if($report->hasEvidenceSnapshot())
                                                ({{ lexicon('label_Reports_SnapshotPreserved', 'Evidence snapshot preserved') }})
                                            @endif
                                        </span>
                                    @endif
                                </td>

                                <td>
                                    <x-badge type="pill" variant="info">
                                        {{ $reasonLabel }}
                                    </x-badge>
                                </td>

                                <td class="text-sm text-p">
                                    {{ $report->reporter?->name ?? lexicon('label_common_UnknownUser', 'Unknown Member') }}
                                </td>

                                <td>
                                    <x-badge type="pill" :variant="$statusVariant">
                                        {{ ucfirst($report->report_status) }}
                                    </x-badge>
                                    @if($report->resolution_action)
                                        <span class="block text-xs text-muted mt-1">
                                            {{ $report->resolution_action }}
                                        </span>
                                    @endif
                                </td>

                                <x-slot:actions>
                                    <x-button type="button"
                                              variant="primary"
                                              size="sm"
                                              icon="bi-eye"
                                              :tooltip="lexicon('tooltip_Reports_Inspect', 'Inspect flagged content and apply moderation action')"
                                              @click="openModal({{ $report->id }})">
                                        {{ lexicon('btn_Reports_Inspect', 'Inspect') }}
                                    </x-button>
                                </x-slot:actions>
                            </x-table>
                        @endforeach
                    </x-table>

                    @if(isset($reports) && $reports->hasPages())
                        <div class="pt-2 bar-between">
                            <span class="text-xs text-muted">
                                {{ lexicon('label_AuditLogs_ShowingPage', 'Page') }} {{ $reports->currentPage() }} / {{ $reports->lastPage() }}
                                ({{ $reports->total() }} {{ lexicon('label_AuditLogs_TotalRecords', 'records') }})
                            </span>

                            <div class="cluster-xs">
                                @if($reports->previousPageUrl())
                                    <x-button href="{{ $reports->previousPageUrl() }}"
                                              variant="secondary"
                                              size="sm"
                                              icon="bi-chevron-left"
                                              :tooltip="lexicon('tooltip_common_PreviousPage', 'Go to previous page')">
                                        {{ lexicon('btn_common_Previous', 'Previous') }}
                                    </x-button>
                                @endif

                                @if($reports->nextPageUrl())
                                    <x-button href="{{ $reports->nextPageUrl() }}"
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
                </div>
            </x-tab>
        </x-slot:content>
    </x-grid-wrapper>

    {{-- MODAL: SCOPED INSPECTION, FROZEN EVIDENCE SNAPSHOT & ONE-CLICK MODERATION ACTIONS --}}
    <x-modal show="modals.report.isOpen" onClose="closeModal()" maxWidth="4xl">
        <x-slot:top>
            <i class="bi bi-shield-exclamation text-accent" aria-hidden="true"></i>
            <span x-text="modals.report.target_type_label + ' #' + (modals.report.reportable_id || '')"></span>
        </x-slot:top>

        <div class="stack-md">
            <template x-if="modals.report.isLoading">
                <div class="bg-panel-sub border-panel border-rounded p-4 text-center">
                    <span class="text-sm text-muted font-italic">
                        {{ lexicon('msg_common_Loading', 'Loading flagged content...') }}
                    </span>
                </div>
            </template>

            <template x-if="!modals.report.isLoading">
                <div class="stack-md">
                    <div class="bg-panel-sub border-panel border-rounded p-3 stack-xs">
                        <span class="text-xs font-bold text-muted uppercase text-wider">
                            {{ lexicon('label_Reports_ReporterDetails', 'Report Summary') }}
                        </span>
                        <span class="text-sm text-p">
                            <strong class="text-h">{{ lexicon('label_Reports_Reporter', 'Reporter:') }}</strong>
                            <span x-text="modals.report.reporter_name"></span>
                            —
                            <span class="text-accent" x-text="modals.report.reason_category"></span>
                        </span>
                        <template x-if="modals.report.reporter_notes">
                            <p class="text-sm text-p m-0 whitespace-pre-wrap" x-text="modals.report.reporter_notes"></p>
                        </template>
                    </div>

                    {{-- Scoped Flagged Content Preview --}}
                    <template x-if="modals.report.scoped_preview">
                        <div class="bg-panel-sub border-panel border-rounded p-3 stack-xs">
                            <div class="bar-between">
                                <span class="text-xs font-bold text-muted uppercase text-wider">
                                    {{ lexicon('label_Reports_ScopedPreview', 'Flagged Content (Scoped Preview)') }}
                                </span>
                                <template x-if="modals.report.scoped_preview.from_frozen_snapshot">
                                    <x-badge type="pill" variant="info" icon="bi-camera">
                                        {{ lexicon('badge_Reports_FromSnapshot', 'From Frozen Snapshot') }}
                                    </x-badge>
                                </template>
                            </div>
                            <template x-if="modals.report.scoped_preview.title">
                                <span class="font-bold text-h text-sm" x-text="modals.report.scoped_preview.title"></span>
                            </template>
                            <template x-if="modals.report.scoped_preview.thread_title">
                                <span class="font-bold text-h text-sm" x-text="modals.report.scoped_preview.thread_title + ' (' + (modals.report.scoped_preview.thread_mode || 'OOC') + ')'"></span>
                            </template>
                            <template x-if="modals.report.scoped_preview.author_name">
                                <span class="text-xs text-muted">
                                    {{ lexicon('label_common_Author', 'Author:') }}
                                    <span x-text="modals.report.scoped_preview.author_name"></span>
                                </span>
                            </template>
                            <template x-if="modals.report.scoped_preview.excerpt">
                                <p class="text-sm text-p m-0 whitespace-pre-wrap" x-text="modals.report.scoped_preview.excerpt"></p>
                            </template>

                            <template x-if="Array.isArray(modals.report.scoped_preview.entries) && modals.report.scoped_preview.entries.length > 0">
                                <div class="stack-xs pt-2">
                                    <template x-for="entry in modals.report.scoped_preview.entries" :key="entry.id">
                                        <div class="bg-panel-body border-panel border-rounded p-2 stack-xs">
                                            <span class="text-xs text-muted">
                                                <strong class="text-h" x-text="entry.author_name"></strong>
                                                — <span x-text="entry.sent_at"></span>
                                            </span>
                                            <span class="text-sm text-p whitespace-pre-wrap" x-text="entry.text"></span>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </template>

                    {{-- Immutable Frozen Evidence Snapshot (captured at report submission) --}}
                    <template x-if="modals.report.evidence_snapshot">
                        <div class="bg-panel-sub border-panel border-rounded p-3 stack-xs">
                            <div class="bar-between">
                                <span class="text-xs font-bold text-muted uppercase text-wider">
                                    <i class="bi bi-lock-fill text-accent" aria-hidden="true"></i>
                                    {{ lexicon('label_Reports_FrozenSnapshot', 'Immutable Frozen Evidence Snapshot') }}
                                </span>
                                <span class="font-mono text-xs text-muted" x-show="modals.report.evidence_captured_at" x-text="modals.report.evidence_captured_at"></span>
                            </div>
                            <template x-if="modals.report.evidence_snapshot.title">
                                <span class="font-bold text-h text-xs" x-text="modals.report.evidence_snapshot.title"></span>
                            </template>
                            <template x-if="modals.report.evidence_snapshot.excerpt">
                                <p class="text-xs text-p m-0 whitespace-pre-wrap" x-text="modals.report.evidence_snapshot.excerpt"></p>
                            </template>
                        </div>
                    </template>

                    {{-- Timed Temporary Mute Duration Selector --}}
                    <div class="cols-2">
                        <x-metadata type="select"
                                    name="mute_hours"
                                    id="moderation-mute-hours"
                                    xModel="modals.report.mute_hours"
                                    :label="lexicon('label_Reports_MuteDuration', 'Temporary Mute Duration (Read-Only Suspension)')"
                                    :tooltip="lexicon('tooltip_Reports_MuteDuration', 'Duration applied when clicking Temporary Mute')">
                            <option value="1">{{ lexicon('opt_Reports_Mute1h', '1 Hour') }}</option>
                            <option value="6">{{ lexicon('opt_Reports_Mute6h', '6 Hours') }}</option>
                            <option value="24">{{ lexicon('opt_Reports_Mute24h', '24 Hours') }}</option>
                            <option value="72">{{ lexicon('opt_Reports_Mute72h', '72 Hours (3 Days)') }}</option>
                            <option value="168">{{ lexicon('opt_Reports_Mute7d', '7 Days') }}</option>
                            <option value="720">{{ lexicon('opt_Reports_Mute30d', '30 Days') }}</option>
                        </x-metadata>
                    </div>

                    <x-metadata type="textarea"
                                name="resolution_notes"
                                id="moderation-resolution-notes"
                                xModel="modals.report.resolution_notes"
                                :label="lexicon('label_Reports_ResolutionNotes', 'Internal Staff Resolution Notes')"
                                :placeholder="lexicon('placeholder_Reports_ResolutionNotes', 'Record moderation rationale for the internal audit log (never shared with the reporter)...')"
                                :tooltip="lexicon('tooltip_Reports_ResolutionNotes', 'Private staff notes stored with the report')" />

                    <x-metadata type="checkbox"
                                name="notify_reporter"
                                id="moderation-notify-reporter"
                                xModel="modals.report.notify_reporter"
                                :label="lexicon('label_Reports_NotifyReporter', 'Send generic closure notice to reporter (excludes internal notes and staff actions)')"
                                :tooltip="lexicon('tooltip_Reports_NotifyReporter', 'Send a privacy-safe closure confirmation when resolving or dismissing')" />
                </div>
            </template>
        </div>

        <x-slot:bottom>
            <div class="bar-between w-full">
                <div class="cluster-xs">
                    <x-button type="button"
                              variant="secondary"
                              size="sm"
                              icon="bi-hourglass-split"
                              :tooltip="lexicon('tooltip_Reports_MarkReviewing', 'Mark this report as actively under review')"
                              @click="runModeration('mark_reviewing')">
                        {{ lexicon('btn_Reports_MarkReviewing', 'Mark Reviewing') }}
                    </x-button>

                    <template x-if="modals.report.scoped_preview && (modals.report.scoped_preview.scope === 'folio' || modals.report.scoped_preview.scope === 'encyclopedia_codex')">
                        <x-button type="button"
                                  variant="warning"
                                  size="sm"
                                  icon="bi-eye-slash"
                                  :tooltip="lexicon('tooltip_Reports_Quarantine', 'Revert folio to draft or hide codex entry from public view')"
                                  @click="runModeration('quarantine')">
                            {{ lexicon('btn_Reports_Quarantine', 'Quarantine') }}
                        </x-button>
                    </template>

                    <template x-if="modals.report.scoped_preview && modals.report.scoped_preview.scope === 'persona'">
                        <x-button type="button"
                                  variant="warning"
                                  size="sm"
                                  icon="bi-lock"
                                  :tooltip="lexicon('tooltip_Reports_LockPersona', 'Hide and lock this persona pending moderation')"
                                  @click="runModeration('lock_persona')">
                            {{ lexicon('btn_Reports_LockPersona', 'Lock Persona') }}
                        </x-button>
                    </template>

                    <template x-if="modals.report.scoped_preview && (modals.report.scoped_preview.scope === 'folio' || modals.report.scoped_preview.scope === 'encyclopedia_codex' || modals.report.scoped_preview.scope === 'reported_correspondence_entry')">
                        <x-button type="button"
                                  variant="danger"
                                  size="sm"
                                  icon="bi-trash"
                                  :tooltip="lexicon('tooltip_Reports_DeleteContent', 'Permanently delete the offending content')"
                                  @click="runModeration('delete_content')">
                            {{ lexicon('btn_Reports_DeleteContent', 'Delete Content') }}
                        </x-button>
                    </template>

                    <template x-if="modals.report.scoped_preview && modals.report.scoped_preview.scope !== 'reported_correspondence_thread'">
                        <x-button type="button"
                                  variant="warning"
                                  size="sm"
                                  icon="bi-volume-mute"
                                  :tooltip="lexicon('tooltip_Reports_MuteUser', 'Place the offending user under a timed Temporary Mute (Read-Only Suspension)')"
                                  @click="runModeration('mute_user')">
                            {{ lexicon('btn_Reports_MuteUser', 'Temporary Mute') }}
                        </x-button>
                    </template>

                    <template x-if="modals.report.scoped_preview && modals.report.scoped_preview.scope !== 'reported_correspondence_thread'">
                        <x-button type="button"
                                  variant="danger"
                                  size="sm"
                                  icon="bi-person-slash"
                                  :tooltip="lexicon('tooltip_Reports_SuspendUser', 'Suspend the offending user account')"
                                  @click="runModeration('suspend_user')">
                            {{ lexicon('btn_Reports_SuspendUser', 'Suspend User') }}
                        </x-button>
                    </template>
                </div>

                <div class="cluster-xs">
                    <x-button type="button"
                              variant="ghost"
                              size="sm"
                              icon="bi-x-circle"
                              :tooltip="lexicon('tooltip_Reports_Dismiss', 'Dismiss this report with no content action')"
                              @click="runModeration('dismiss')">
                        {{ lexicon('btn_Reports_Dismiss', 'Dismiss') }}
                    </x-button>

                    <x-button type="button"
                              variant="secondary"
                              size="sm"
                              :tooltip="lexicon('tooltip_common_CloseModal', 'Close Modal')"
                              @click="closeModal()">
                        {{ lexicon('btn_common_Close', 'Close') }}
                    </x-button>
                </div>
            </div>
        </x-slot:bottom>
    </x-modal>
</div>
@endsection