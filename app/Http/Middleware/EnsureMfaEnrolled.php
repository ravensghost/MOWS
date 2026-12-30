<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\EmergencyAccessService;
use App\Services\TotpMfaService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces per-role Multi-Factor Authentication enrolment (TOTP or WebAuthn Passkey)
 * configured via `mfa_required_roles` in Global Configurations.
 *
 * Redirects unenrolled staff directly to their Dashboard MFA setup section whilst
 * permitting enrolment endpoints, logout, and active break-glass emergency sessions
 * so administrators can never be locked out.
 */
class EnsureMfaEnrolled
{
    /**
     * Route names permitted while mandatory MFA enrolment is pending.
     *
     * @var list<string>
     */
    private const ALLOWED_ROUTE_NAMES = [
        'dashboard',
        'password.update',
        'logout',
        'auth.emergency.end',
        'mfa.totp.setup',
        'mfa.totp.confirm',
        'passkeys.register.options',
        'passkeys.register.verify',
    ];

    public function __construct(
        protected TotpMfaService $totpMfaService,
        protected EmergencyAccessService $emergencyAccessService
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        // Never block an active break-glass Webmaster emergency recovery session
        if ($this->emergencyAccessService->hasActiveSession($request, $user)) {
            return $next($request);
        }

        if (! $this->totpMfaService->userRequiresMfaEnrolment($user)) {
            return $next($request);
        }

        if (
            $request->routeIs(...self::ALLOWED_ROUTE_NAMES)
            || $request->is('dashboard', 'logout', 'password', 'emergency-session/end', 'profile/mfa/*', 'profile/passkeys/*')
        ) {
            return $next($request);
        }

        $message = lexicon(
            'msg_Security_MfaEnrolmentRequired',
            'Your role requires Multi-Factor Authentication. Please enrol an authenticator app (TOTP) or a WebAuthn passkey on your Dashboard before continuing.'
        );

        $dashboardUrl = route('dashboard', absolute: false);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'error',
                'message' => $message,
                'data' => ['mfa_enrolment_required' => true],
                'redirect' => $dashboardUrl,
            ], 403);
        }

        return redirect()->to($dashboardUrl)->with('error', $message);
    }
}
