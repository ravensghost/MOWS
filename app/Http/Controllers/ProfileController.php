<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\DeleteAccountRequest;
use App\Http\Requests\ProfileUpdateRequest;
use App\Http\Requests\UpdateUserConfigurationsRequest;
use App\Models\User;
use App\Services\AccountErasureService;
use App\Services\ConfigurationService;
use App\Services\EmergencyAccessService;
use App\Services\GdprExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Manages authenticated member profile updates, normalised user_configurations
 * preferences, and GDPR self-service account erasure using the canonical
 * 4-key AJAX JSON contract.
 */
class ProfileController extends Controller
{
    /**
     * Update the authenticated user's profile details, social links, and content shield bypass.
     */
    public function update(ProfileUpdateRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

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
     * Persist per-user preferences (skin, locale, reading font, timezone,
     * accessibility display overrides, notification opt-ins, and tab default state)
     * into normalised `user_attributes`.
     */
    public function updateConfigurations(
        UpdateUserConfigurationsRequest $request,
        ConfigurationService $configurations
    ): JsonResponse|RedirectResponse {
        $user = $request->user();
        $validated = $request->validated();

        $themeGovernance = strtolower(trim((string) $configurations->get('theme_governance', 'user_choice')));

        $stringAttributeKeys = [
            'lexicon_version',
            'reading_font',
            'timezone',
            'ui_font_scale',
            'container_width_override',
            'tab_default_state',
            'shell_colour_mode',
        ];

        $booleanAttributeKeys = [
            'notifications_onsite_enabled',
            'notifications_email_enabled',
            'notifications_pbem_enabled',
            'disable_alert_tinting',
            'compact_chrome',
            'high_visibility_focus',
        ];

        $savedPreferences = [];

        if (array_key_exists('selected_skin', $validated) && $themeGovernance === 'user_choice') {
            $skinValue = $validated['selected_skin'] !== null ? basename((string) $validated['selected_skin']) : '';
            $user->setAttr('selected_skin', $skinValue);
            $savedPreferences['selected_skin'] = $skinValue;
        }

        foreach ($stringAttributeKeys as $key) {
            if (! array_key_exists($key, $validated)) {
                continue;
            }

            $value = $validated[$key] !== null ? (string) $validated[$key] : '';
            $user->setAttr($key, $value);
            $savedPreferences[$key] = $value;
        }

        foreach ($booleanAttributeKeys as $key) {
            if (! array_key_exists($key, $validated)) {
                continue;
            }

            $flag = (bool) $validated[$key] ? '1' : '0';
            $user->setAttr($key, $flag);
            $savedPreferences[$key] = $flag;
        }

        if (array_key_exists('content_shield_bypass', $validated)) {
            $canBypass = $user->can('bypass_content_shield');
            $bypassValue = $canBypass && (bool) $validated['content_shield_bypass'];
            $user->content_shield_bypass = $bypassValue;
            $user->save();
            $savedPreferences['content_shield_bypass'] = $bypassValue;
        }

        // [FUTURE: Track 1 | Sub-batch 3] Add GDPR export & Sanctum API token management actions on ProfileController.
        $message = lexicon('msg_UserConfig_Saved', 'Your preferences have been saved.');

        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonSuccess($message, $savedPreferences);
        }

        return back()->with('status', $message);
    }

    /**
     * Compile and stream a self-service GDPR "Export My Data & Stories" ZIP archive
     * for the authenticated member, deleting the temporary file immediately after send.
     */
    public function exportData(
        Request $request,
        GdprExportService $gdprExportService
    ): BinaryFileResponse|JsonResponse|RedirectResponse {
        $user = $request->user();
        if (! $user instanceof User) {
            if ($request->expectsJson() || $request->ajax()) {
                return $this->jsonError(
                    lexicon('msg_common_Error401Message', 'Your session has expired or you are not signed in.'),
                    401,
                    null,
                    url('/login')
                );
            }

            return redirect()->guest(route('login', absolute: false));
        }

        if (! $gdprExportService->isEnabled()) {
            $errorMessage = lexicon(
                'msg_UserConfig_GdprExportDemoDisabled',
                'Self-service data export is disabled in Demo Mode.'
            );

            if ($request->expectsJson() || $request->ajax()) {
                return $this->jsonError($errorMessage, 403);
            }

            return back()->with('error', $errorMessage);
        }

        try {
            $archive = $gdprExportService->buildArchiveForUser($user, $request->ip());
        } catch (RuntimeException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return $this->jsonError($e->getMessage(), 422);
            }

            return back()->with('error', $e->getMessage());
        }

        return response()
            ->download($archive['path'], $archive['filename'], [
                'Content-Type' => 'application/zip',
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
                'Pragma' => 'no-cache',
            ])
            ->deleteFileAfterSend(true);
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
