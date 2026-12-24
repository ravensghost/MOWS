<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ContentReport;
use App\Models\CorrespondenceEntry;
use App\Models\CorrespondenceParticipant;
use App\Models\CorrespondenceThread;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContentReportSubmissionController extends Controller
{
    /**
     * Store a player-submitted content or safety report against a supported record,
     * capturing an immutable Frozen Evidence Snapshot at submission time.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'reportable_type' => ['required', 'string', 'max:100'],
            'reportable_id' => ['required', 'integer', 'min:1'],
            'reason_category' => ['required', 'string', Rule::in(array_keys(ContentReport::REASON_CATEGORIES))],
            'reporter_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $modelClass = ContentReport::resolveReportableClass($validated['reportable_type']);
        if ($modelClass === null) {
            return $this->respondError(
                $request,
                lexicon('msg_Reports_UnsupportedTarget', 'The selected item type cannot be reported.'),
                422
            );
        }

        $target = $modelClass::find($validated['reportable_id']);
        if (! $target) {
            return $this->respondError(
                $request,
                lexicon('msg_Reports_TargetNotFound', 'The reported item could not be found.'),
                404
            );
        }

        $userId = (int) auth()->id();

        // Privacy guard: only verified participants may report a private correspondence entry or thread
        if ($target instanceof CorrespondenceEntry || $target instanceof CorrespondenceThread) {
            $threadId = $target instanceof CorrespondenceEntry
                ? (int) $target->correspondence_thread_id
                : (int) $target->id;

            $isParticipant = CorrespondenceParticipant::where('correspondence_thread_id', $threadId)
                ->where('user_id', $userId)
                ->exists();

            if (! $isParticipant) {
                return $this->respondError(
                    $request,
                    lexicon('msg_Reports_CorrespondenceUnauthorised', 'You may only report correspondence threads you participate in.'),
                    403
                );
            }
        }

        // Prevent duplicate open/reviewing reports by the same reporter on the same item
        $alreadyOpen = ContentReport::query()
            ->where('reporter_user_id', $userId)
            ->where('reportable_type', $modelClass)
            ->where('reportable_id', $target->getKey())
            ->whereIn('report_status', [ContentReport::STATUS_OPEN, ContentReport::STATUS_REVIEWING])
            ->exists();

        if ($alreadyOpen) {
            return $this->respondError(
                $request,
                lexicon('msg_Reports_DuplicateOpen', 'You already have an open report pending review for this item.'),
                422
            );
        }

        $report = ContentReport::create([
            'reporter_user_id' => $userId,
            'reportable_type' => $modelClass,
            'reportable_id' => $target->getKey(),
            'reason_category' => $validated['reason_category'],
            'reporter_notes' => isset($validated['reporter_notes']) && trim($validated['reporter_notes']) !== ''
                ? trim($validated['reporter_notes'])
                : null,
            'evidence_snapshot' => ContentReport::captureEvidenceSnapshot($target),
            'evidence_captured_at' => now(),
            'report_status' => ContentReport::STATUS_OPEN,
        ]);

        $message = lexicon(
            'msg_Reports_Submitted',
            'Thank you. Your report has been logged for staff review.'
        );

        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonSuccess($message, $report);
        }

        return back()->with('status', $message);
    }

    private function respondError(Request $request, string $message, int $statusCode): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonError($message, $statusCode);
        }

        return back()->with('error', $message);
    }
}
