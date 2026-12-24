<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\CorrespondenceEntry;
use App\Models\Folio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Displays the member dashboard and handles self-service Leave of Absence (LOA) updates.
 */
class DashboardController extends Controller
{
    /**
     * Render the authenticated member dashboard.
     */
    public function __invoke(): View
    {
        $userId = auth()->id();

        $draftChapters = Folio::where('user_id', $userId)
            ->where('folio_status', 'draft')
            ->orderByDesc('updated_at')
            ->get();

        $unreadMessages = CorrespondenceEntry::query()
            ->where('user_id', '!=', $userId)
            ->whereExists(static function ($query) use ($userId): void {
                $query->selectRaw('1')
                    ->from('correspondence_participants')
                    ->whereColumn('correspondence_participants.correspondence_thread_id', 'correspondence_entries.correspondence_thread_id')
                    ->where('correspondence_participants.user_id', $userId)
                    ->whereNull('correspondence_participants.deleted_at');
            })
            ->with('thread:id,thread_mode,thread_title')
            ->orderByDesc('created_at')
            ->take(10)
            ->get();

        $systemBook = Book::forUrl('/dashboard')
            ->publishedWithLayout()
            ->first();

        $user = auth()->user();

        return view('dashboard', compact('draftChapters', 'unreadMessages', 'systemBook', 'user'));
    }

    /**
     * Update the authenticated member's Leave of Absence (LOA / ELOA) status.
     */
    public function updateLoa(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'is_on_loa' => 'required|boolean',
            'loa_return_date' => 'nullable|required_if:is_on_loa,1,true|date|after_or_equal:today',
            'reason' => 'nullable|string|max:255',
        ]);

        $user = auth()->user();
        $isOnLoa = (bool) $validated['is_on_loa'];

        $statusLabel = $user->syncLoaStatus(
            $isOnLoa,
            $validated['loa_return_date'] ?? null,
            $validated['reason'] ?? null,
            $user->id
        );

        $message = $isOnLoa
            ? lexicon('msg_Dashboard_LoaActive', "Leave of Absence active ({$statusLabel}). Your characters and chronological registers have been updated.")
            : lexicon('msg_Dashboard_LoaReturned', 'Welcome back! Your account and characters have been returned to Active Duty.');

        if ($request->wantsJson()) {
            return $this->jsonSuccess($message, [
                'is_on_loa' => $isOnLoa,
                'status_label' => $statusLabel,
                'loa_return_date' => $validated['loa_return_date'] ?? null,
            ]);
        }

        return back()->with('status', $message);
    }
}
