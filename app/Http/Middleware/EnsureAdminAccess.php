<?php

namespace App\Http\Middleware;

use App\Models\Configuration;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminAccess
{
    /**
     * Gate all /admin/* routes behind authentication, active-account status,
     * and the canonical `access_admin` Spatie permission.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // 1. Authentication Check
        if (! $user) {
            $message = lexicon('msg_Admin_LoginRequired', 'Please log in to access the Command Centre.');

            return $this->deny($request, $message, 401, route('login'));
        }

        // 2. Active Account Check (not suspended or banned)
        if ($this->isAccountRestricted($request, $user)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = lexicon('msg_Admin_AccountRestricted', 'Your account is currently suspended or restricted from administrative access.');

            return $this->deny($request, $message, 403, url('/'));
        }

        // 3. Spatie Clearance Check (canonical `access_admin` permission, `webmaster` role, or staff permissions)
        if (! $this->hasAdminPrivileges($user)) {
            $message = lexicon('msg_Admin_Unauthorised', 'Unauthorised administrative access.');

            return $this->deny($request, $message, 403, url('/'));
        }

        return $next($request);
    }

    /**
     * Determine whether the user possesses webmaster role, access_admin permission, or any staff administrative permission.
     */
    private function hasAdminPrivileges(object $user): bool
    {
        if (method_exists($user, 'hasRole') && $user->hasRole('webmaster')) {
            return true;
        }

        if (method_exists($user, 'can') && $user->can('access_admin')) {
            return true;
        }

        if (method_exists($user, 'getAllPermissions')) {
            $nonAdminPermissions = [
                'edit_chapter',
                'content_shield',
                'publish_chapter',
                'edit_folio',
                'publish_folio',
            ];

            return $user->getAllPermissions()
                ->pluck('name')
                ->diff($nonAdminPermissions)
                ->isNotEmpty();
        }

        return false;
    }

    /**
     * Determine whether the authenticated user is suspended, banned, or blocked by IP/email.
     */
    private function isAccountRestricted(Request $request, object $user): bool
    {
        if (method_exists($user, 'getAttr')) {
            $accountStatus = strtolower(trim((string) ($user->getAttr('account_status') ?? '')));
            if (in_array($accountStatus, ['suspended', 'banned', 'inactive', 'locked'], true)) {
                return true;
            }

            $isBanned = filter_var($user->getAttr('is_banned') ?? false, FILTER_VALIDATE_BOOLEAN);
            $isSuspended = filter_var($user->getAttr('is_suspended') ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($isBanned || $isSuspended) {
                return true;
            }
        }

        try {
            $bannedEmailsRaw = (string) (Configuration::where('configuration_token', 'banned_emails')
                ->value('configuration_payload') ?? '');
            $bannedIpsRaw = (string) (Configuration::where('configuration_token', 'banned_ips')
                ->value('configuration_payload') ?? '');

            $email = strtolower(trim((string) ($user->email ?? '')));
            if ($email !== '' && $bannedEmailsRaw !== '') {
                $bannedEmails = array_filter(array_map('trim', preg_split('/[\r\n,]+/', strtolower($bannedEmailsRaw)) ?: []));
                if (in_array($email, $bannedEmails, true)) {
                    return true;
                }
            }

            $ip = (string) $request->ip();
            if ($ip !== '' && $bannedIpsRaw !== '') {
                $bannedIps = array_filter(array_map('trim', preg_split('/[\r\n,]+/', $bannedIpsRaw) ?: []));
                if (in_array($ip, $bannedIps, true)) {
                    return true;
                }
            }
        } catch (\Throwable) {
            // Gracefully skip configuration ban-list check if configurations table is unavailable
        }

        return false;
    }

    /**
     * Return a canonical 4-key AJAX JSON error or a browser redirect with an error flash alert.
     */
    private function deny(Request $request, string $message, int $status, string $redirectUrl): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'error',
                'message' => $message,
                'data' => null,
                'redirect' => $redirectUrl,
            ], $status);
        }

        if ($status === 403) {
            abort(403, $message);
        }

        return redirect($redirectUrl)->with('error', $message);
    }
}
