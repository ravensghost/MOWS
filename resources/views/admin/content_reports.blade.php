{{-- resources/views/admin/content_reports.blade.php --}}
@extends('layouts.app')

@section('title', lexicon('admin_label_ContentReports', 'Content Moderation & Reports'))

@section('content')
<div class="flex flex-col gap-lg"
    x-data="{
        reviewModal: {
            open: false,
            reportId: null,
            targetTypeLabel: '',
            targetId: null,
            reasonCategory: '',
            reporterName: '',
            reporterNotes: '',
            status: 'open',
            preview: null,
            resolutionNotes: '',
            notifyReporter: true,
            isLoading: false,
            isSubmitting: false
        },
        async openReportModal(reportId) {
            this.reviewModal.open = true;
            this.reviewModal.reportId = reportId;
            this.reviewModal.isLoading = true;
            this.reviewModal.preview = null;
            this.reviewModal.resolutionNotes = '';
            this.reviewModal.notifyReporter = true;

            try {
                const { ok, data } = await window.Fetch.get('/admin/content-reports/' + reportId, {
                    loading: false,
                    showError: true
                });

                if (ok && data?.data) {
                    const payload = data.data;
                    const report = payload.report || {};
                    this.reviewModal.targetTypeLabel = payload.target_type_label || '';
                    this.reviewModal.targetId = report.reportable_id || null;
                    this.reviewModal.reasonCategory = report.reason_category || '';
                    this.reviewModal.reporterName = report.reporter?.name || 'Member';
                    this.reviewModal.reporterNotes = report.reporter_notes || '';
                    this.reviewModal.status = report.report_status || 'open';
                    this.reviewModal.resolutionNotes = report.resolution_notes || '';
                    this.reviewModal.preview = payload.scoped_preview || null;
                } else {
                    this.closeReportModal();
                }
            } catch (error) {
                this.closeReportModal();
            } finally {
                this.reviewModal.isLoading = false;
            }
        },
        closeReportModal() {
            this.reviewModal.open = false;
            this.reviewModal.reportId = null;
            this.reviewModal.preview = null;
        },
        async runModeration(action) {
            if (!this.reviewModal.reportId || this.reviewModal.isSubmitting) {
                return;
            }

            this.reviewModal.isSubmitting = true;

            try {
                const { ok, data } = await window.Fetch.post(
                    '/admin/content-reports/' + this.reviewModal.reportId + '/moderate',
                    {
                        action: action,
                        resolution_notes: this.reviewModal.resolutionNotes,
                        notify_reporter: this.reviewModal.notifyReporter ? 1 : 0
                    },
                    {
                        loading: true,
                        loadingTitle: 'Applying Moderation Action...',
                        loadingHtml: 'Recording decision in audit trail...'
                    }
                );

                if (ok) {
                    if (window.Swal && typeof window.Swal.toast === 'function') {
                        window.Swal.toast('success', data?.message || 'Moderation action applied.');
                    }
                    this.closeReportModal();
                    if (typeof window.updateDOM === 'function') {
                        await window.updateDOM(this.$refs, ['contentReportsTableWrapper'], null, false);
                    }
                } else if (window.Swal && typeof window.Swal.error === 'function') {
                    window.Swal.error('Error', data?.message || 'Unable to apply moderation action.');
                }
            } finally {
                this.reviewModal.isSubmitting = false;
            }
        }
    }">

    <x-grid-wrapper :book="$systemBook">
        <x-slot:content>
            <x-page-header
                :title="lexicon('admin_label_ContentReports', 'Content Moderation & Reports')"
                :subtitle="lexicon('desc_admin_ContentReports', 'Review player-submitted safety reports with scoped correspondence access and audited one-click moderation actions.')"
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
                    <div class="grid grid-cols-1 md-grid-cols-2 gap-md">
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
                <div x-ref="contentReportsTableWrapper">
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
                            <tr class="border-b-table-row hover-bg-panel-hover transition-colors">
                                <td class="p-4 text-xs text-muted">
                                    {{ $report->created_at ? $report->created_at->format('d M Y H:i') : '—' }}
                                </td>

                                <td class="p-4">
                                    <span class="font-bold text-h block">
                                        {{ $report->targetTypeLabel() }} #{{ $report->reportable_id }}
                                    </span>
                                    @if(! $report->reportable)
                                        <span class="text-xs text-muted font-italic">
                                            {{ lexicon('label_Reports_TargetRemoved', 'Target removed') }}
                                        </span>
                                    @endif
                                </td>

                                <td class="p-4">
                                    <x-badge type="pill" variant="info">
                                        {{ $reasonLabel }}
                                    </x-badge>
                                </td>

                                <td class="p-4 text-sm text-p">
                                    {{ $report->reporter?->name ?? lexicon('label_common_UnknownUser', 'Unknown Member') }}
                                </td>

                                <td class="p-4">
                                    <x-badge type="pill" :variant="$statusVariant">
                                        {{ ucfirst($report->report_status) }}
                                    </x-badge>
                                    @if($report->resolution_action)
                                        <span class="block text-xs text-muted mt-1">
                                            {{ $report->resolution_action }}
                                        </span>
                                    @endif
                                </td>

                                <td class="p-4 text-right">
                                    <x-button type="button"
                                        variant="primary"
                                        size="sm"
                                        icon="bi-eye"
                                        :tooltip="lexicon('tooltip_Reports_Inspect', 'Inspect flagged content and apply moderation action')"
                                        @click="openReportModal({{ $report->id }})">
                                        {{ lexicon('btn_Reports_Inspect', 'Inspect') }}
                                    </x-button>
                                </td>
                            </tr>
                        @endforeach
                    </x-table>

                    @if(isset($reports) && $reports->hasPages())
                        <div class="pt-2 flex flex-row flex-wrap items-center justify-between gap-sm">
                            <span class="text-xs text-muted">
                                {{ lexicon('label_AuditLogs_ShowingPage', 'Page') }} {{ $reports->currentPage() }} / {{ $reports->lastPage() }}
                                ({{ $reports->total() }} {{ lexicon('label_AuditLogs_TotalRecords', 'records') }})
                            </span>

                            <div class="flex flex-row items-center gap-xs">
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

    {{-- MODAL: SCOPED INSPECTION & ONE-CLICK MODERATION ACTIONS --}}
    <x-modal show="reviewModal.open" onClose="closeReportModal()" maxWidth="4xl">
        <x-slot:top>
            <i class="bi bi-shield-exclamation text-accent" aria-hidden="true"></i>
            <span x-text="reviewModal.targetTypeLabel + ' #' + (reviewModal.targetId || '')"></span>
        </x-slot:top>

        <div class="flex flex-col gap-md">
            <template x-if="reviewModal.isLoading">
                <div class="bg-panel-sub border-panel border-rounded p-4 text-center">
                    <span class="text-sm text-muted font-italic">
                        {{ lexicon('msg_common_Loading', 'Loading flagged content...') }}
                    </span>
                </div>
            </template>

            <template x-if="!reviewModal.isLoading">
                <div class="flex flex-col gap-md">
                    <div class="bg-panel-sub border-panel border-rounded p-3 flex flex-col gap-xs">
                        <span class="text-xs font-bold text-muted uppercase text-wider">
                            {{ lexicon('label_Reports_ReporterDetails', 'Report Summary') }}
                        </span>
                        <span class="text-sm text-p">
                            <strong class="text-h">{{ lexicon('label_Reports_Reporter', 'Reporter:') }}</strong>
                            <span x-text="reviewModal.reporterName"></span>
                            —
                            <span class="text-accent" x-text="reviewModal.reasonCategory"></span>
                        </span>
                        <template x-if="reviewModal.reporterNotes">
                            <p class="text-sm text-p m-0 whitespace-pre-wrap" x-text="reviewModal.reporterNotes"></p>
                        </template>
                    </div>

                    {{-- Scoped Flagged Content Preview --}}
                    <template x-if="reviewModal.preview">
                        <div class="bg-panel-sub border-panel border-rounded p-3 flex flex-col gap-xs">
                            <span class="text-xs font-bold text-muted uppercase text-wider">
                                {{ lexicon('label_Reports_ScopedPreview', 'Flagged Content (Scoped Preview)') }}
                            </span>
                            <template x-if="reviewModal.preview.title">
                                <span class="font-bold text-h text-sm" x-text="reviewModal.preview.title"></span>
                            </template>
                            <template x-if="reviewModal.preview.thread_title">
                                <span class="font-bold text-h text-sm" x-text="reviewModal.preview.thread_title + ' (' + (reviewModal.preview.thread_mode || 'OOC') + ')'"></span>
                            </template>
                            <template x-if="reviewModal.preview.author_name">
                                <span class="text-xs text-muted">
                                    {{ lexicon('label_common_Author', 'Author:') }}
                                    <span x-text="reviewModal.preview.author_name"></span>
                                </span>
                            </template>
                            <template x-if="reviewModal.preview.excerpt">
                                <p class="text-sm text-p m-0 whitespace-pre-wrap" x-text="reviewModal.preview.excerpt"></p>
                            </template>

                            <template x-if="Array.isArray(reviewModal.preview.entries) && reviewModal.preview.entries.length > 0">
                                <div class="flex flex-col gap-xs pt-2">
                                    <template x-for="entry in reviewModal.preview.entries" :key="entry.id">
                                        <div class="bg-panel-body border-panel border-rounded p-2 flex flex-col gap-xs">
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

                    <x-metadata type="textarea"
                        name="resolution_notes"
                        id="moderation-resolution-notes"
                        xModel="reviewModal.resolutionNotes"
                        :label="lexicon('label_Reports_ResolutionNotes', 'Internal Staff Resolution Notes')"
                        :placeholder="lexicon('placeholder_Reports_ResolutionNotes', 'Record moderation rationale for the internal audit log (never shared with the reporter)...')"
                        :tooltip="lexicon('tooltip_Reports_ResolutionNotes', 'Private staff notes stored with the report')" />

                    <x-metadata type="checkbox"
                        name="notify_reporter"
                        id="moderation-notify-reporter"
                        xModel="reviewModal.notifyReporter"
                        :label="lexicon('label_Reports_NotifyReporter', 'Send generic closure notice to reporter (excludes internal notes and staff actions)')"
                        :tooltip="lexicon('tooltip_Reports_NotifyReporter', 'Send a privacy-safe closure confirmation when resolving or dismissing')" />
                </div>
            </template>
        </div>

        <x-slot:bottom>
            <div class="flex flex-row flex-wrap items-center justify-between gap-sm w-full">
                <div class="flex flex-row flex-wrap items-center gap-xs">
                    <x-button type="button"
                        variant="secondary"
                        size="sm"
                        icon="bi-hourglass-split"
                        :tooltip="lexicon('tooltip_Reports_MarkReviewing', 'Mark this report as actively under review')"
                        @click="runModeration('mark_reviewing')">
                        {{ lexicon('btn_Reports_MarkReviewing', 'Mark Reviewing') }}
                    </x-button>

                    <template x-if="reviewModal.preview && (reviewModal.preview.scope === 'folio' || reviewModal.preview.scope === 'encyclopedia_codex')">
                        <x-button type="button"
                            variant="warning"
                            size="sm"
                            icon="bi-eye-slash"
                            :tooltip="lexicon('tooltip_Reports_Quarantine', 'Revert folio to draft or hide codex entry from public view')"
                            @click="runModeration('quarantine')">
                            {{ lexicon('btn_Reports_Quarantine', 'Quarantine') }}
                        </x-button>
                    </template>

                    <template x-if="reviewModal.preview && reviewModal.preview.scope === 'persona'">
                        <x-button type="button"
                            variant="warning"
                            size="sm"
                            icon="bi-lock"
                            :tooltip="lexicon('tooltip_Reports_LockPersona', 'Hide and lock this persona pending moderation')"
                            @click="runModeration('lock_persona')">
                            {{ lexicon('btn_Reports_LockPersona', 'Lock Persona') }}
                        </x-button>
                    </template>

                    <template x-if="reviewModal.preview && (reviewModal.preview.scope === 'folio' || reviewModal.preview.scope === 'encyclopedia_codex' || reviewModal.preview.scope === 'reported_correspondence_entry')">
                        <x-button type="button"
                            variant="danger"
                            size="sm"
                            icon="bi-trash"
                            :tooltip="lexicon('tooltip_Reports_DeleteContent', 'Permanently delete the offending content')"
                            @click="runModeration('delete_content')">
                            {{ lexicon('btn_Reports_DeleteContent', 'Delete Content') }}
                        </x-button>
                    </template>

                    <template x-if="reviewModal.preview && reviewModal.preview.scope !== 'reported_correspondence_thread'">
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

                <div class="flex flex-row flex-wrap items-center gap-xs">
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
                        @click="closeReportModal()">
                        {{ lexicon('btn_common_Close', 'Close') }}
                    </x-button>
                </div>
            </div>
        </x-slot:bottom>
    </x-modal>
</div>
@endsection