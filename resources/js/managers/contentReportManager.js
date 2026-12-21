/**
 * resources/js/managers/contentReportManager.js
 *
 * Manages the Content Moderation & Reports staff queue, scoped inspection modal,
 * immutable Frozen Evidence Snapshot display, and audited moderation actions.
 */

export default function contentReportManager(i18n = {}) {
    return {
        // =========================================================================
        // 1. STATE PROPERTIES UPFRONT
        // =========================================================================
        i18n: {
            memberFallback: i18n.memberFallback || '',
            applyingTitle: i18n.applyingTitle || '',
            applyingHtml: i18n.applyingHtml || '',
            actionSuccess: i18n.actionSuccess || '',
            actionError: i18n.actionError || '',
            errorTitle: i18n.errorTitle || '',
        },

        modals: {
            report: {
                isOpen: false,
                report_id: null,
                target_type_label: '',
                reportable_id: null,
                reason_category: '',
                reporter_name: '',
                reporter_notes: '',
                report_status: 'open',
                scoped_preview: null,
                evidence_snapshot: null,
                evidence_captured_at: null,
                mute_hours: '24',
                resolution_notes: '',
                notify_reporter: true,
                isLoading: false,
                isSubmitting: false,
            },
        },

        // =========================================================================
        // 2. LIFECYCLE HOOK
        // =========================================================================
        init() {
            // Queue filtering is server-paginated via GET query parameters.
        },

        // =========================================================================
        // 3. SEARCH & FILTERING
        // =========================================================================
        isItemVisible() {
            return true;
        },

        // =========================================================================
        // 4. MODAL & ACTION HANDLERS
        // =========================================================================
        async openModal(reportId) {
            const modal = this.modals.report;

            modal.isOpen = true;
            modal.report_id = reportId;
            modal.isLoading = true;
            modal.scoped_preview = null;
            modal.evidence_snapshot = null;
            modal.evidence_captured_at = null;
            modal.mute_hours = '24';
            modal.resolution_notes = '';
            modal.notify_reporter = true;

            try {
                const { ok, data } = await window.Fetch.get(`/admin/content-reports/${reportId}`, {
                    loading: false,
                    showError: true,
                });

                if (ok && data?.data) {
                    const payload = data.data;
                    const report = payload.report || {};

                    modal.target_type_label = payload.target_type_label || '';
                    modal.reportable_id = report.reportable_id || null;
                    modal.reason_category = report.reason_category || '';
                    modal.reporter_name = report.reporter?.name || this.i18n.memberFallback;
                    modal.reporter_notes = report.reporter_notes || '';
                    modal.report_status = report.report_status || 'open';
                    modal.resolution_notes = report.resolution_notes || '';
                    modal.scoped_preview = payload.scoped_preview || null;
                    modal.evidence_snapshot = payload.evidence_snapshot || null;
                    modal.evidence_captured_at = payload.evidence_captured_at || null;
                } else {
                    this.closeModal();
                }
            } catch {
                this.closeModal();
            } finally {
                modal.isLoading = false;
            }
        },

        closeModal() {
            const modal = this.modals.report;

            modal.isOpen = false;
            modal.report_id = null;
            modal.scoped_preview = null;
            modal.evidence_snapshot = null;
            modal.evidence_captured_at = null;
        },

        async runModeration(action) {
            const modal = this.modals.report;

            if (!modal.report_id || modal.isSubmitting) {
                return;
            }

            modal.isSubmitting = true;

            try {
                const payload = {
                    action,
                    resolution_notes: modal.resolution_notes,
                    notify_reporter: modal.notify_reporter ? 1 : 0,
                };

                if (action === 'mute_user') {
                    payload.mute_hours = Number(modal.mute_hours || 24);
                }

                const { ok, data } = await window.Fetch.post(
                    `/admin/content-reports/${modal.report_id}/moderate`,
                    payload,
                    {
                        loading: true,
                        loadingTitle: this.i18n.applyingTitle,
                        loadingHtml: this.i18n.applyingHtml,
                    }
                );

                if (ok) {
                    if (window.Swal && typeof window.Swal.toast === 'function') {
                        window.Swal.toast('success', data?.message || this.i18n.actionSuccess);
                    }
                    this.closeModal();
                    await this.refreshDOM();
                } else if (window.Swal && typeof window.Swal.error === 'function') {
                    window.Swal.error(this.i18n.errorTitle, data?.message || this.i18n.actionError);
                }
            } finally {
                modal.isSubmitting = false;
            }
        },

        // =========================================================================
        // 5. DOM REFRESH HANDLER
        // =========================================================================
        async refreshDOM() {
            if (typeof window.updateDOM === 'function') {
                await window.updateDOM(this.$refs, ['contentReportsContent'], null, false);
            }
        },
    };
}