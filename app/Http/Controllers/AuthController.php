<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Handles member authentication (login and logout) using the standardised
 * 4-key AJAX JSON contract with graceful non-AJAX fallback.
 */
class AuthController extends Controller
{
    /**
     * Authenticate an incoming user session and record login activity.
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

            // [FUTURE: 5.3A.2 | EmergencyAccessService] Claim break-glass webmaster bypass here in Sub-Batch 2B.

            $intendedUrl = redirect()->intended('/dashboard')->getTargetUrl();

            if ($request->expectsJson() || $request->ajax()) {
                return $this->jsonSuccess(
                    lexicon('msg_auth_LoginSuccess', 'Authenticated successfully.'),
                    $user,
                    $intendedUrl
                );
            }

            return redirect()->to($intendedUrl);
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
     * Terminate the current authenticated session and regenerate the CSRF token.
     */
    public function logout(Request $request): JsonResponse|RedirectResponse
    {
        // [FUTURE: 5.3A.2 | EmergencyAccessService] Clear any active emergency session state here in Sub-Batch 2B.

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
}