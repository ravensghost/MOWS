<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces mandatory password rotation for accounts flagged with
 * `force_password_change` in `user_attributes` after a staff temporary password reset.
 */
class EnsurePasswordChanged
{
    /**
     * Route names permitted while a forced password change is pending.
     *
     * @var array<int, string>
     */
    private const ALLOWED_ROUTE_NAMES = [
        'dashboard',
        'password.update',
        'logout',
        'auth.emergency.end',
    ];

    /**
     * Handle an incoming request.
     *
     * @param Closure(Request): (Response) $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->requiresPasswordChange()) {
            return $next($request);
        }

        if ($request->routeIs(...self::ALLOWED_ROUTE_NAMES) || $request->is('dashboard', 'password', 'logout', 'emergency-session/end')) {
            return $next($request);
        }

        $message = lexicon(
            'msg_Auth_ForcePasswordChangeRequired',
            'You are signed in with a temporary password. Please set a new password on your Dashboard before continuing.'
        );

        $dashboardUrl = route('dashboard', absolute: false);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'error',
                'message' => $message,
                'data' => ['force_password_change' => true],
                'redirect' => $dashboardUrl,
            ], 403);
        }

        return redirect()->to($dashboardUrl)->with('error', $message);
    }
}