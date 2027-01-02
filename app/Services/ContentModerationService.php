<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ContentReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Orchestrates privacy-preserving ContentReport inspection, Frozen Evidence
 * Snapshot fallbacks, validated one-click moderation actions, and generic
 * reporter closure notifications.
 */
class ContentModerationService
{
    public function __construct(
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Build a scoped, privacy-preserving inspection preview for a ContentReport,
     * falling back to its immutable Frozen Evidence Snapshot if the target was removed.
     *
     * @return array<string, mixed>|null
     */
    public function buildScopedPreview(ContentReport $contentReport, ?User $actor): ?array
    {
        $contentReport->loadMissing(['reporter:id,name', 'resolver:id,name']);

        // [FUTURE: Track 2 | PackBridgeService] Delegate live target preview hydration
        // (Folio, Persona, Correspondence, EncyclopediaCodex) to ReportableContentProvider.
        if ($contentReport->hasEvidenceSnapshot()) {
            if ($contentReport->isCorrespondenceTarget()) {
                $this->auditLogService->record(
                    $actor,
                    'content_report.correspondence_viewed',
                    $contentReport,
                    "Viewed frozen correspondence evidence snapshot via ContentReport #{$contentReport->id}."
                );
            }

            /** @var array<string, mixed> $snapshot */
            $snapshot = (array) $contentReport->evidence_snapshot;
            $snapshot['from_frozen_snapshot'] = true;

            return $snapshot;
        }

        return null;
    }

    /**
     * Validate whether a moderation action is permitted against the target,
     * returning `['status' => int, 'message' => string]` on error or `null` when valid.
     *
     * @return array{status: int, message: string}|null
     */
    public function validateActionForTarget(
        string $action,
        mixed $target,
        ContentReport $contentReport,
        ?User $staffUser
    ): ?array {
        if (in_array($action, ['mark_reviewing', 'dismiss'], true)) {
            return null;
        }

        if (in_array($action, ['mute_user', 'suspend_user'], true)) {
            $offendingUser = $this->resolveOffendingUser($target, $contentReport);
            if (! $offendingUser) {
                return [
                    'status' => 422,
                    'message' => lexicon('msg_Reports_NoOwningUser', 'No owning user account is associated with this reported item.'),
                ];
            }

            if ($staffUser && (int) $offendingUser->id === (int) $staffUser->id) {
                $msgKey = $action === 'mute_user'
                    ? 'msg_Reports_CannotMuteSelf'
                    : 'msg_Reports_CannotSuspendSelf';
                $fallback = $action === 'mute_user'
                    ? 'You cannot mute your own account.'
                    : 'You cannot suspend your own account.';

                return ['status' => 422, 'message' => lexicon($msgKey, $fallback)];
            }

            if ($offendingUser->hasRole('webmaster')) {
                $msgKey = $action === 'mute_user'
                    ? 'msg_Reports_CannotMuteWebmaster'
                    : 'msg_Reports_CannotSuspendWebmaster';
                $fallback = $action === 'mute_user'
                    ? 'Webmaster accounts cannot be muted via content moderation.'
                    : 'Webmaster accounts cannot be suspended via content moderation.';

                return ['status' => 422, 'message' => lexicon($msgKey, $fallback)];
            }

            return null;
        }

        if (! $target instanceof Model) {
            return [
                'status' => 404,
                'message' => lexicon('msg_Reports_TargetAlreadyRemoved', 'The flagged target no longer exists.'),
            ];
        }

        // [FUTURE: Track 2 | PackBridgeService] Delegate target-type checks for quarantine,
        // delete_content, and lock_persona to ReportableContentProvider.
        if (in_array($action, ['quarantine', 'lock_persona'], true)) {
            return [
                'status' => 422,
                'message' => lexicon('msg_Reports_ActionRequiresPack', 'This moderation action requires the owning feature pack to be installed.'),
            ];
        }

        return null;
    }

    /**
     * Execute a validated moderation action inside a transaction, notify the reporter
     * if requested, and record an immutable audit trail entry.
     */
    public function applyModeration(
        ContentReport $contentReport,
        string $action,
        int $muteHours,
        ?string $notes,
        bool $notifyReporter,
        ?User $staffUser
    ): ContentReport {
        $target = class_exists((string) $contentReport->reportable_type)
            ? $contentReport->loadMissing('reportable')->reportable
            : null;

        $outcomeSummary = DB::transaction(function () use (
            $action,
            $muteHours,
            $notes,
            $notifyReporter,
            $staffUser,
            $contentReport,
            $target
        ): string {
            $detail = match ($action) {
                'mark_reviewing' => $this->applyStatusOnly($contentReport, ContentReport::STATUS_REVIEWING, 'mark_reviewing', $notes, $staffUser),
                'dismiss' => $this->applyStatusOnly($contentReport, ContentReport::STATUS_DISMISSED, 'dismiss', $notes, $staffUser, false),
                'delete_content' => $this->applyDeleteContent($contentReport, $target, $notes, $staffUser),
                'mute_user' => $this->applyMuteUser($contentReport, $target, $muteHours, $notes, $staffUser),
                'suspend_user' => $this->applySuspendUser($contentReport, $target, $notes, $staffUser),
                // [FUTURE: Track 2 | PackBridgeService] Route quarantine & lock_persona via ReportableContentProvider.
                default => throw new InvalidArgumentException("Unsupported moderation action: {$action}"),
            };

            if ($notifyReporter && in_array($contentReport->report_status, [ContentReport::STATUS_RESOLVED, ContentReport::STATUS_DISMISSED], true)) {
                $this->notifyReporterSafely($contentReport);
            }

            return $detail;
        });

        $this->auditLogService->record(
            $staffUser,
            'content_report.'.$action,
            $contentReport,
            $outcomeSummary
        );

        return $contentReport->fresh(['reporter:id,name', 'resolver:id,name']);
    }

    protected function applyStatusOnly(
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

    protected function applyDeleteContent(ContentReport $report, mixed $target, ?string $notes, ?User $staffUser): string
    {
        if (! $target instanceof Model) {
            throw new InvalidArgumentException('Cannot delete a missing moderation target.');
        }

        $targetLabel = class_basename($target).' #'.$target->getKey();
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

    protected function applyMuteUser(
        ContentReport $report,
        mixed $target,
        int $muteHours,
        ?string $notes,
        ?User $staffUser
    ): string {
        $offendingUser = $this->resolveOffendingUser($target, $report);
        $expiresAt = $offendingUser?->applyTemporaryMute($muteHours, $notes);

        $report->update([
            'report_status' => ContentReport::STATUS_RESOLVED,
            'resolved_by_user_id' => $staffUser?->id,
            'resolution_action' => 'mute_user',
            'resolution_notes' => $notes,
            'resolved_at' => now(),
        ]);

        $userLabel = $offendingUser ? "User #{$offendingUser->id} ({$offendingUser->name})" : 'Unknown User';
        $untilLabel = $expiresAt ? $expiresAt->toIso8601String() : 'unspecified';

        return "Temporarily muted {$userLabel} for {$muteHours} hour(s) (until {$untilLabel}) via ContentReport #{$report->id}.";
    }

    protected function applySuspendUser(ContentReport $report, mixed $target, ?string $notes, ?User $staffUser): string
    {
        $offendingUser = $this->resolveOffendingUser($target, $report);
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

    public function resolveOffendingUser(mixed $target, ?ContentReport $report = null): ?User
    {
        $userId = null;

        if ($target instanceof Model) {
            $userId = $target->getAttribute('user_id') ?? $target->getAttribute('created_by_user_id');
        }

        if (! $userId && $report?->hasEvidenceSnapshot()) {
            /** @var array<string, mixed> $snapshot */
            $snapshot = (array) $report->evidence_snapshot;
            $userId = $snapshot['author_user_id'] ?? $snapshot['owner_user_id'] ?? null;
        }

        return $userId ? User::find($userId) : null;
    }

    /**
     * Send a strictly generic closure alert to the reporter without exposing internal notes or disciplinary actions.
     */
    protected function notifyReporterSafely(ContentReport $report): void
    {
        $reporter = $report->reporter;
        if (! $reporter instanceof User || $report->reporter_notified) {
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
