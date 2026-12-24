<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\DeleteAccountRequest;
use App\Services\AccountErasureService;
use App\Services\EmergencyAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

/**
 * Manages authenticated member profile updates and GDPR self-service account erasure
 * using the standardised 4-key AJAX JSON contract.
 */
class ProfileController extends Controller
{
    /**
     * Update the authenticated user's profile details, social links, and preferences.
     */
    public function update(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'twitter_handle' => ['nullable', 'string', 'max:255'],
            'facebook_handle' => ['nullable', 'string', 'max:255'],
            'discord_id' => ['nullable', 'string', 'max:64'],
            'content_shield_bypass' => ['nullable', 'boolean'],
        ]);

        if (array_key_exists('content_shield_bypass', $validated)) {
            $validated['content_shield_bypass'] = (bool) $validated['content_shield_bypass'];
        }

        $discordId = $validated['discord_id'] ?? null;
        unset($validated['discord_id']);

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($discordId !== null && method_exists($user, 'setAttr')) {
            $user->setAttr('discord_id', trim((string) $discordId));
        }

        $message = lexicon('msg_Dashboard_ProfileUpdated', 'Profile information updated successfully.');

        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonSuccess($message, $user);
        }

        return back()->with('status', $message);
    }

    /**
     * Permanently erase the authenticated user's account under GDPR after password confirmation.
     */
    public function destroy(
        DeleteAccountRequest $request,
        AccountErasureService $accountErasureService,
        EmergencyAccessService $emergencyAccessService
    ): JsonResponse|RedirectResponse {
        if ($emergencyAccessService->isDemoMode()) {
            $errorMessage = lexicon(
                'msg_Dashboard_DeleteDisabledDemo',
                'Account deletion is disabled in Demo Mode.'
            );

            if ($request->expectsJson() || $request->ajax()) {
                return $this->jsonError($errorMessage, 403);
            }

            return back()->with('error', $errorMessage);
        }

        $user = $request->user();

        if ($accountErasureService->isSoleWebmaster($user)) {
            $errorMessage = lexicon(
                'msg_Dashboard_CannotDeleteSoleWebmaster',
                'You cannot delete the sole remaining Webmaster account. Assign another Webmaster first.'
            );

            if ($request->expectsJson() || $request->ajax()) {
                return $this->jsonError($errorMessage, 422);
            }

            return back()->with('error', $errorMessage);
        }

        Auth::logout();
        Cookie::queue(Cookie::forget('admin_diag'));

        $result = $accountErasureService->eraseAccount($user, $request->ip());

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = lexicon('msg_Dashboard_AccountDeleted', 'Your account has been permanently deleted.');

        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonSuccess($message, $result, url('/'));
        }

        return redirect('/');
    }
}
