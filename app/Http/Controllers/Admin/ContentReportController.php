<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentReport;
use App\Models\CorrespondenceEntry;
use App\Models\CorrespondenceThread;
use App\Models\EncyclopediaCodex;
use App\Models\Folio;
use App\Models\Persona;
use App\Models\PersonaMetadata;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\MultiChannelNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ContentReportController extends Controller
{
    private function authoriseModeration(): void
    {
        $this->authoriseAccess(
            ['manage_content_reports', 'access_admin', 'access-admin'],
            'msg_Reports_Unauthorised',
            'Unauthorised access to Content Moderation & Reports.'
        );
    }

    /**
     * Display the filterable staff moderation queue.
     */
    public function index(Request $request): View|JsonResponse
    {
        $this->authoriseModeration();

        $systemBook = $this->loadSystemBook('/admin/content-reports');

        $filters = [
            'status' => trim((string) $request->query('status', '')),
            'reason' => trim((string) $request->query('reason', '')),
        ];

        $query = ContentReport::with([
            'reporter:id,name,email',
            'resolver:id,name',
            'reportable',
        ])->orderByRaw("FIELD(report_status, 'open', 'reviewing', 'resolved', 'dismissed')")
            ->orderByDesc('created_at');

        if ($filters['status'] !== '' && in_array($filters['status'], ['open', 'reviewing', 'resolved', 'dismissed'], true)) {
            $query->where('report_status', $filters['status']);
        }

        if ($filters['reason'] !== '' && array_key_exists($filters['reason'], ContentReport::REASON_CATEGORIES)) {
            $query->where('reason_category', $filters['reason']);
        }

        $reports = $query->paginate(30)->withQueryString();
        $openCount = ContentReport::pending()->count();
        $reasonCategories = ContentReport::REASON_CATEGORIES;

        if ($request->wantsJson()) {
            return $this->jsonSuccess(
                lexicon('msg_Reports_Loaded', 'Content moderation reports retrieved successfully.'),
                [
                    'reports' => $reports,
                    'open_count' => $openCount,
                    'filters' => $filters,
                ]
            );
        }

        return view('admin.content_reports', compact(
            'systemBook',
            'reports',
            'openCount',
            'filters',
            'reasonCategories'
        ));
    }

    /**
     * Return a scoped, privacy-preserving inspection payload for a single ContentReport.
     */
    public function show(Request $request, ContentReport $contentReport, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseModeration();

        $contentReport->load(['reporter:id,name', 'resolver:id,name', 'reportable']);
        $target = $contentReport->reportable;

        $scopedPreview = null;

        if ($target instanceof CorrespondenceEntry) {
            $target->loadMissing(['user:id,name', 'persona:id,persona_name', 'thread:id,thread_mode,thread_title']);
            $scopedPreview = [
                'scope' => 'reported_correspondence_entry',
                'thread_title' => $target->thread?->thread_title ?: 'Direct Message',
                'thread_mode' => $target->thread?->thread_mode ?? 'OOC',
                'author_name' => $target->persona?->persona_name ?? $target->user?->name ?? 'Unknown',
                'excerpt' => (string) $target->correspondence_text,
                'sent_at' => $target->created_at?->format('d M Y H:i'),
            ];

            $auditLogService->record(
                $request->user(),
                'content_report.correspondence_viewed',
                $contentReport,
                "Viewed flagged CorrespondenceEntry #{$target->id} via ContentReport #{$contentReport->id}."
            );
        } elseif ($target instanceof CorrespondenceThread) {
            $target->loadMissing(['entries.user:id,name', 'entries.persona:id,persona_name']);
            $scopedPreview = [
                'scope' => 'reported_correspondence_thread',
                'thread_title' => $target->thread_title ?: 'Direct Message',
                'thread_mode' => $target->thread_mode ?? 'OOC',
                'entries' => $target->entries->map(fn (CorrespondenceEntry $entry): array => [
                    'id' => $entry->id,
                    'author_name' => $entry->persona?->persona_name ?? $entry->user?->name ?? 'Unknown',
                    'text' => (string) $entry->correspondence_text,
                    'sent_at' => $entry->created_at?->format('d M Y H:i'),
                ])->values()->all(),
            ];

            $auditLogService->record(
                $request->user(),
                'content_report.correspondence_viewed',
                $contentReport,
                "Viewed flagged CorrespondenceThread #{$target->id} via ContentReport #{$contentReport->id}."
            );
        } elseif ($target instanceof Folio) {
            $target->loadMissing(['author:id,name', 'activePersona:id,persona_name']);
            $scopedPreview = [
                'scope' => 'folio',
                'title' => $target->folio_title ?: ($target->scene_location ?: "Folio #{$target->id}"),
                'status' => $target->folio_status,
                'author_name' => $target->activePersona?->persona_name ?? $target->author?->name ?? 'Unknown',
                'excerpt' => strip_tags((string) $target->folio_text),
            ];
        } elseif ($target instanceof Persona) {
            $target->loadMissing(['user:id,name', 'attributes']);
            $isLocked = $target->attributes->firstWhere('attribute_key', 'moderation_locked')?->attribute_value === '1';
            $scopedPreview = [
                'scope' => 'persona',
                'title' => $target->persona_name,
                'status' => $isLocked ? 'locked' : $target->persona_status,
                'owner_name' => $target->user?->name ?? 'Unassigned',
            ];
        } elseif ($target instanceof EncyclopediaCodex) {
            $target->loadMissing('author:id,name');
            $scopedPreview = [
                'scope' => 'encyclopedia_codex',
                'title' => $target->article_title,
                'status' => $target->is_visible ? 'published' : 'hidden',
                'author_name' => $target->author?->name ?? 'Staff',
                'excerpt' => strip_tags((string) $target->article_text),
            ];
        }

        return $this->jsonSuccess(
            lexicon('msg_Reports_DetailsLoaded', 'Report details retrieved.'),
            [
                'report' => $contentReport,
                'target_type_label' => $contentReport->targetTypeLabel(),
                'scoped_preview' => $scopedPreview,
            ]
        );
    }

    /**
     * Execute an audited one-click staff moderation action on a ContentReport.
     */
    public function moderate(
        Request $request,
        ContentReport $contentReport,
        AuditLogService $auditLogService
    ): JsonResponse {
        $this->authoriseModeration();

        $validated = $request->validate([
            'action' => 'required|in:mark_reviewing,dismiss,quarantine,delete_content,lock_persona,suspend_user',
            'resolution_notes' => 'nullable|string|max:2000',
            'notify_reporter' => 'nullable|boolean',
        ]);

        $action = $validated['action'];
        $notes = isset($validated['resolution_notes']) && trim($validated['resolution_notes']) !== ''
            ? trim($validated['resolution_notes'])
            : null;
        $notifyReporter = $request->boolean('notify_reporter', false);
        $staffUser = $request->user();

        $contentReport->loadMissing('reportable');
        $target = $contentReport->reportable;

        // Validate action compatibility before mutating anything
        $errorResponse = $this->validateActionForTarget($action, $target, $staffUser);
        if ($errorResponse !== null) {
            return $errorResponse;
        }

        $outcomeSummary = DB::transaction(function () use (
            $action,
            $notes,
            $notifyReporter,
            $staffUser,
            $contentReport,
            $target
        ): string {
            $detail = match ($action) {
                'mark_reviewing' => $this->applyStatusOnly($contentReport, ContentReport::STATUS_REVIEWING, 'mark_reviewing', $notes, $staffUser),
                'dismiss' => $this->applyStatusOnly($contentReport, ContentReport::STATUS_DISMISSED, 'dismiss', $notes, $staffUser, false),
                'quarantine' => $this->applyQuarantine($contentReport, $target, $notes, $staffUser),
                'delete_content' => $this->applyDeleteContent($contentReport, $target, $notes, $staffUser),
                'lock_persona' => $this->applyLockPersona($contentReport, $target, $notes, $staffUser),
                'suspend_user' => $this->applySuspendUser($contentReport, $target, $notes, $staffUser),
            };

            if ($notifyReporter && in_array($contentReport->report_status, [ContentReport::STATUS_RESOLVED, ContentReport::STATUS_DISMISSED], true)) {
                $this->notifyReporterSafely($contentReport);
            }

            return $detail;
        });

        $auditLogService->record(
            $staffUser,
            'content_report.' . $action,
            $contentReport,
            $outcomeSummary
        );

        return $this->jsonSuccess(
            lexicon('msg_Reports_ActionApplied', 'Moderation action applied and logged.'),
            $contentReport->fresh(['reporter:id,name', 'resolver:id,name'])
        );
    }

    private function validateActionForTarget(string $action, mixed $target, ?User $staffUser): ?JsonResponse
    {
        if (in_array($action, ['mark_reviewing', 'dismiss'], true)) {
            return null;
        }

        if (! $target) {
            return $this->jsonError(
                lexicon('msg_Reports_TargetAlreadyRemoved', 'The flagged target no longer exists.'),
                404
            );
        }

        if ($action === 'quarantine' && ! ($target instanceof Folio || $target instanceof EncyclopediaCodex)) {
            return $this->jsonError(
                lexicon('msg_Reports_QuarantineUnsupported', 'Only Folios and Encyclopedia Codex entries can be quarantined.'),
                422
            );
        }

        if ($action === 'delete_content' && ! ($target instanceof Folio || $target instanceof EncyclopediaCodex || $target instanceof CorrespondenceEntry)) {
            return $this->jsonError(
                lexicon('msg_Reports_DeleteUnsupported', 'This target type cannot be deleted via one-click moderation.'),
                422
            );
        }

        if ($action === 'lock_persona' && ! ($target instanceof Persona)) {
            return $this->jsonError(
                lexicon('msg_Reports_LockPersonaOnly', 'Persona lock applies only to flagged Personae.'),
                422
            );
        }

        if ($action === 'suspend_user') {
            $offendingUser = $this->resolveOffendingUser($target);
            if (! $offendingUser) {
                return $this->jsonError(
                    lexicon('msg_Reports_NoOwningUser', 'No owning user account is associated with this reported item.'),
                    422
                );
            }

            if ($staffUser && (int) $offendingUser->id === (int) $staffUser->id) {
                return $this->jsonError(
                    lexicon('msg_Reports_CannotSuspendSelf', 'You cannot suspend your own account.'),
                    422
                );
            }

            if ($offendingUser->role === 'webmaster' || (method_exists($offendingUser, 'hasRole') && $offendingUser->hasRole('webmaster'))) {
                return $this->jsonError(
                    lexicon('msg_Reports_CannotSuspendWebmaster', 'Webmaster accounts cannot be suspended via content moderation.'),
                    422
                );
            }
        }

        return null;
    }

    private function applyStatusOnly(
        ContentReport $report,
        string $status,
        string $action,
        ?string $notes,
        ?User $staffUser,
        bool $clearResolution = true
    ): string {
        $report->update([
            'report_status' => $status,
            'resolved_by_user_id' => $clearResolution ? null : $staffUser?->id,
            'resolution_action' => $action,
            'resolution_notes' => $notes,
            'resolved_at' => $clearResolution ? null : now(),
        ]);

        return "Updated ContentReport #{$report->id} status to '{$status}'.";
    }

    private function applyQuarantine(ContentReport $report, mixed $target, ?string $notes, ?User $staffUser): string
    {
        if ($target instanceof Folio) {
            $target->update(['folio_status' => 'draft']);
            $targetDesc = "Quarantined Folio #{$target->id} back to draft.";
        } else {
            /** @var EncyclopediaCodex $target */
            $target->update(['is_visible' => false]);
            $targetDesc = "Quarantined EncyclopediaCodex #{$target->id} (hidden from public view).";
        }

        $report->update([
            'report_status' => ContentReport::STATUS_RESOLVED,
            'resolved_by_user_id' => $staffUser?->id,
            'resolution_action' => 'quarantine',
            'resolution_notes' => $notes,
            'resolved_at' => now(),
        ]);

        return "{$targetDesc} (ContentReport #{$report->id}).";
    }

    private function applyDeleteContent(ContentReport $report, mixed $target, ?string $notes, ?User $staffUser): string
    {
        $targetLabel = class_basename($target) . ' #' . $target->getKey();
        $target->delete();

        $report->update([
            'report_status' => ContentReport::STATUS_RESOLVED,
            'resolved_by_user_id' => $staffUser?->id,
            'resolution_action' => 'delete_content',
            'resolution_notes' => $notes,
            'resolved_at' => now(),
        ]);

        return "Deleted flagged {$targetLabel} (ContentReport #{$report->id}).";
    }

    private function applyLockPersona(ContentReport $report, Persona $persona, ?string $notes, ?User $staffUser): string
    {
        $persona->update(['assignment_id' => null]);

        PersonaMetadata::updateOrCreate(
            ['persona_id' => $persona->id, 'attribute_key' => 'moderation_locked'],
            ['attribute_value' => '1']
        );

        $this->forgetCaches([
            'module_personae_table_divisions',
            'module_division_synopses_divisions',
        ]);

        $report->update([
            'report_status' => ContentReport::STATUS_RESOLVED,
            'resolved_by_user_id' => $staffUser?->id,
            'resolution_action' => 'lock_persona',
            'resolution_notes' => $notes,
            'resolved_at' => now(),
        ]);

        return "Locked and hid Persona #{$persona->id} ('{$persona->persona_name}') via ContentReport #{$report->id}.";
    }

    private function applySuspendUser(ContentReport $report, mixed $target, ?string $notes, ?User $staffUser): string
    {
        $offendingUser = $this->resolveOffendingUser($target);
        if ($offendingUser) {
            $offendingUser->setAttr('account_status', 'suspended');
            $offendingUser->setAttr('is_suspended', '1');
        }

        $report->update([
            'report_status' => ContentReport::STATUS_RESOLVED,
            'resolved_by_user_id' => $staffUser?->id,
            'resolution_action' => 'suspend_user',
            'resolution_notes' => $notes,
            'resolved_at' => now(),
        ]);

        $userLabel = $offendingUser ? "User #{$offendingUser->id} ({$offendingUser->name})" : 'Unknown User';

        return "Suspended {$userLabel} via ContentReport #{$report->id}.";
    }

    private function resolveOffendingUser(mixed $target): ?User
    {
        $userId = match (true) {
            $target instanceof Folio => $target->user_id,
            $target instanceof Persona => $target->user_id,
            $target instanceof CorrespondenceEntry => $target->user_id,
            $target instanceof EncyclopediaCodex => $target->created_by_user_id,
            default => null,
        };

        return $userId ? User::find($userId) : null;
    }

    /**
     * Send a strictly generic closure alert to the reporter without exposing internal notes or disciplinary actions.
     */
    private function notifyReporterSafely(ContentReport $report): void
    {
        $reporter = $report->reporter;
        if (! $reporter || $report->reporter_notified) {
            return;
        }

        $subject = lexicon('msg_Reports_ClosureSubject', 'Content Report Reviewed');
        $body = lexicon(
            'msg_Reports_ClosureBody',
            "Your content report (#{$report->id}) has been reviewed and resolved by Staff. Thank you for helping keep the community safe."
        );

        MultiChannelNotificationService::sendPm(null, [$reporter], $body, $subject);

        if (! empty($reporter->email)) {
            MultiChannelNotificationService::sendEmail($reporter->email, $subject, 'emails.notification', [
                'title' => $subject,
                'content' => $body,
                'url' => url('/dashboard'),
            ]);
        }

        $report->update(['reporter_notified' => true]);
    }
}