<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModerateContentReportRequest;
use App\Models\ContentReport;
use App\Services\ContentModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Manages the staff Content Moderation & Reports queue, delegating inspection
 * previews and moderation actions to ContentModerationService.
 */
class ContentReportController extends Controller
{
    public function __construct(
        private readonly ContentModerationService $moderationService
    ) {}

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
     * Return a scoped, privacy-preserving inspection payload for a single ContentReport,
     * including its immutable Frozen Evidence Snapshot.
     */
    public function show(Request $request, ContentReport $contentReport): JsonResponse
    {
        $this->authoriseModeration();

        $scopedPreview = $this->moderationService->buildScopedPreview($contentReport, $request->user());

        return $this->jsonSuccess(
            lexicon('msg_Reports_DetailsLoaded', 'Report details retrieved.'),
            [
                'report' => $contentReport,
                'target_type_label' => $contentReport->targetTypeLabel(),
                'scoped_preview' => $scopedPreview,
                'evidence_snapshot' => $contentReport->evidence_snapshot,
                'evidence_captured_at' => $contentReport->evidence_captured_at?->toIso8601String(),
            ]
        );
    }

    /**
     * Execute an audited one-click staff moderation action on a ContentReport.
     */
    public function moderate(ModerateContentReportRequest $request, ContentReport $contentReport): JsonResponse
    {
        $validated = $request->validated();

        $action = (string) $validated['action'];
        $muteHours = (int) ($validated['mute_hours'] ?? 24);
        $notes = isset($validated['resolution_notes']) && $validated['resolution_notes'] !== ''
            ? (string) $validated['resolution_notes']
            : null;
        $notifyReporter = $request->boolean('notify_reporter', false);
        $staffUser = $request->user();

        $contentReport->loadMissing('reportable');

        $validationError = $this->moderationService->validateActionForTarget(
            $action,
            $contentReport->reportable,
            $contentReport,
            $staffUser
        );

        if ($validationError !== null) {
            return $this->jsonError($validationError['message'], $validationError['status']);
        }

        $updatedReport = $this->moderationService->applyModeration(
            $contentReport,
            $action,
            $muteHours,
            $notes,
            $notifyReporter,
            $staffUser
        );

        return $this->jsonSuccess(
            lexicon('msg_Reports_ActionApplied', 'Moderation action applied and logged.'),
            $updatedReport
        );
    }
}
