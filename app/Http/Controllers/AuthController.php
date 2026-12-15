<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmergencyAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\ErrorDiagnosticsService;

/**
 * Handles member authentication (login, logout, and break-glass emergency session
 * termination) using the standardised 4-key AJAX JSON contract with graceful
 * non-AJAX fallback.
 */
class AuthController extends Controller
{
    public function __construct(
        protected EmergencyAccessService $emergencyAccessService,
        protected ErrorDiagnosticsService $errorDiagnosticsService
    ) {}

    /**
     * Authenticate an incoming user session, record login activity, and claim any
     * pending break-glass Webmaster recovery flag.
     */
    public function authenticate(Request $request): JsonResponse|RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            // Record login timestamp in user_attributes for Player Activity Auditing
            $user = Auth::user();
            if ($user && method_exists($user, 'setAttr')) {
                $user->setAttr('last_login_at', now()->toDateTimeString());
            }

            $claimedEmergency = $user instanceof User
                && $this->emergencyAccessService->attemptClaimOnLogin($request, $user);
            if ($user instanceof User) {
                $this->errorDiagnosticsService->syncCookieForUser($user, $request);
            }

            $requiresPasswordChange = ! $claimedEmergency
                && $user instanceof User
                && $user->requiresPasswordChange();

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

    /**
     * Terminate the current authenticated session and clear any active emergency bypass.
     */
    public function logout(Request $request): JsonResponse|RedirectResponse
    {
        $this->emergencyAccessService->clearSession($request);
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