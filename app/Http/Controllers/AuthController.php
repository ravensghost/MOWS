<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmergencyAccessService;
use App\Services\ErrorDiagnosticsService;
use App\Services\TotpMfaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Handles member authentication (login, TOTP MFA challenge handoff, logout,
 * and break-glass emergency session termination) using the standardised 4-key
 * AJAX JSON contract with graceful non-AJAX fallback.
 */
class AuthController extends Controller
{
    public function __construct(
        protected EmergencyAccessService $emergencyAccessService,
        protected ErrorDiagnosticsService $errorDiagnosticsService,
        protected TotpMfaService $totpMfaService
    ) {}

    /**
     * Authenticate an incoming user session, stage a TOTP MFA challenge when active,
     * record login activity, and claim any pending break-glass Webmaster recovery flag.
     */
    public function authenticate(Request $request): JsonResponse|RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $normalisedEmail = strtolower(trim((string) $credentials['email']));
        $user = User::whereRaw('LOWER(email) = ?', [$normalisedEmail])->first();

        if (! $user instanceof User || ! Hash::check((string) $credentials['password'], (string) $user->password)) {
            $errorMessage = lexicon(
                'msg_auth_InvalidCredentials',
                'The provided credentials do not match our records.'
            );

            if ($request->expectsJson() || $request->ajax()) {
                return $this->jsonError($errorMessage, 422);
            }

            return back()->withErrors([
                'email' => $errorMessage,
            ])->onlyInput('email');
        }

        $remember = $request->boolean('remember');

        // Pause login and stage a 5-minute MFA challenge when TOTP is active on the account
        if ($this->totpMfaService->isEnabled() && $user->hasTotpEnabled()) {
            $this->totpMfaService->beginLoginChallenge($request, $user, $remember);

            $challengeMessage = lexicon(
                'msg_Security_MfaChallengeRequired',
                'Enter the 6-digit code from your authenticator app or a single-use backup code to finish signing in.'
            );

            if ($request->expectsJson() || $request->ajax()) {
                return $this->jsonSuccess($challengeMessage, [
                    'mfa_required' => true,
                    'mfa_method' => 'totp',
                ], null);
            }

            return redirect('/')
                ->with('open_auth_modal', 'mfa')
                ->with('status', $challengeMessage);
        }

        Auth::login($user, $remember);
        $request->session()->regenerate();

        // Record login timestamp in user_attributes for Player Activity Auditing
        $user->setAttr('last_login_at', now()->toDateTimeString());

        $claimedEmergency = $this->emergencyAccessService->attemptClaimOnLogin($request, $user);
        $this->errorDiagnosticsService->syncCookieForUser($user, $request);

        $requiresPasswordChange = ! $claimedEmergency && $user->requiresPasswordChange();

        $intendedUrl = $claimedEmergency
            ? route('admin.users.index', absolute: false)
            : ($requiresPasswordChange
                ? route('dashboard', absolute: false)
                : redirect()->intended('/dashboard')->getTargetUrl());

        $successMessage = $claimedEmergency
            ? lexicon(
                'msg_auth_EmergencyBypassClaimed',
                'Emergency Webmaster recovery session activated for 30 minutes. Redirecting to User Management.'
            )
            : ($requiresPasswordChange
                ? lexicon(
                    'msg_auth_TemporaryPasswordLogin',
                    'Signed in with a temporary password. Please update your password on your Dashboard now.'
                )
                : lexicon('msg_auth_LoginSuccess', 'Authenticated successfully.'));

        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonSuccess($successMessage, $user, $intendedUrl);
        }

        return redirect()->to($intendedUrl)->with('status', $successMessage);
    }

    /**
     * Terminate the current authenticated session and clear any active emergency bypass
     * or pending MFA challenge.
     */
    public function logout(Request $request): JsonResponse|RedirectResponse
    {
        $this->emergencyAccessService->clearSession($request);
        $this->totpMfaService->clearLoginChallenge($request);
        $this->errorDiagnosticsService->clearCookie();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonSuccess(
                lexicon('msg_auth_LogoutSuccess', 'You have been logged out.'),
                null,
                '/'
            );
        }

        return redirect('/');
    }

    /**
     * Manually end an active break-glass Webmaster session without logging the user out.
     */
    public function endEmergencySession(Request $request): JsonResponse|RedirectResponse
    {
        $this->emergencyAccessService->clearSession($request);
        $this->errorDiagnosticsService->syncCookieForUser($request->user(), $request);

        $message = lexicon(
            'msg_auth_EmergencySessionEnded',
            'Emergency Webmaster session ended. Standard role clearances are now in effect.'
        );

        $redirectUrl = route('dashboard', absolute: false);

        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonSuccess($message, null, $redirectUrl);
        }

        return redirect()->to($redirectUrl)->with('status', $message);
    }
}
