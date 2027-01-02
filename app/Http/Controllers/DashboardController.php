<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Displays the modular 7-slot member dashboard Book (`/dashboard`)
 * and retains the self-service Leave of Absence (LOA) endpoint until
 * Track 2 `rpg_simming` extraction.
 */
class DashboardController extends Controller
{
    /**
     * Render the authenticated member dashboard as a standard 7-slot Book.
     */
    public function __invoke(): View
    {
        $user = auth()->user();
        $systemBook = $this->loadSystemBook('/dashboard');

        // [FUTURE: Track 2 | story_library] Hydrate draft folios via PackBridgeService::moduleHydrators.
        $draftChapters = collect();

        // [FUTURE: Track 2 | correspondence_studio] Hydrate unread correspondence via PackBridgeService::moduleHydrators.
        $unreadMessages = collect();

        return view('dashboard', compact('draftChapters', 'unreadMessages', 'systemBook', 'user'));
    }

    /**
     * Update the authenticated member's Leave of Absence (LOA / ELOA) status.
     *
     * [FUTURE: Track 2 | rpg_simming] Move into the `user_availability` package controller upon physical extraction.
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

        if ($request->wantsJson() || $request->expectsJson() || $request->ajax()) {
            return $this->jsonSuccess($message, [
                'is_on_loa' => $isOnLoa,
                'status_label' => $statusLabel,
                'loa_return_date' => $validated['loa_return_date'] ?? null,
            ]);
        }

        return back()->with('status', $message);
    }
}
