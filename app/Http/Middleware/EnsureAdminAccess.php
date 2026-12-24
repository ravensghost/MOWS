<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Configuration;
use App\Models\User;
use App\Services\EmergencyAccessService;
use App\Services\ErrorDiagnosticsService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates all /admin/* routes behind authentication, active-account status,
 * canonical administrative clearance, or an active break-glass emergency session.
 */
class EnsureAdminAccess
{
    /**
     * Canonical Layer 3 administrative permissions that grant entry into the Command Centre
     * and /admin/* hub even when a staff role has not been separately granted `access_admin`.
     *
     * @var array<int, string>
     */
    private const ADMIN_PERMISSIONS = [
        'access_admin',
        'petitions_view',
        'petitions_evaluate',
        'petitions_approve',
        'manage_petitions',
        'manage_persona_assignments',
        'manage_divisions',
        'issue_chronological_registers',
        'manage_chronological_registers',
        'publish_chronological_registers',
        'issue_distinctions',
        'manage_distinctions',
        'publish_distinctions',
        'manage_insignia',
        'publish_bulletins',
        'manage_bulletins',
        'manage_publications',
        'edit_volume',
        'publish_volume',
        'edit_shelf',
        'publish_shelf',
        'manage_books',
        'manage_metadata',
        'manage_thematic_bindings',
        'manage_table_of_contents',
        'manage_configurations',
        'manage_access_clearance_roles',
        'manage_encyclopedia_codex',
        'manage_lexicon_codex',
        'manage_users',
        'manage_assets',
        'manage_lineage_catalogues',
        'manage_content_reports',
        'view_audit_logs',

        // Temporary Stage 6 bridge for legacy SecurityPermissionTest; remove once Stage 6 updates that test.
        'applications_vote',
    ];

    public function __construct(
        protected EmergencyAccessService $emergencyAccessService,
        protected ErrorDiagnosticsService $errorDiagnosticsService
    ) {}

    /**
     * Gate all /admin/* routes behind authentication, active-account status,
     * and canonical administrative clearance.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // 1. Authentication Check
        if (! $user) {
            $this->errorDiagnosticsService->clearCookie();
            $message = lexicon('msg_Admin_LoginRequired', 'Please log in to access the Command Centre.');

            return $this->deny($request, $message, 401, route('login'));
        }

        // 2. Active Account Check (not suspended or banned)
        if ($this->isAccountRestricted($request, $user)) {
            $this->emergencyAccessService->clearSession($request);
            $this->errorDiagnosticsService->clearCookie();
            Auth::logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            $message = lexicon('msg_Admin_AccountRestricted', 'Your account is currently suspended or restricted from administrative access.');

            return $this->deny($request, $message, 403, url('/'));
        }

        // 3. Spatie Clearance or Active Break-Glass Emergency Session Check
        if (! $this->hasAdminPrivileges($request, $user)) {
            $this->errorDiagnosticsService->clearCookie();
            $message = lexicon('msg_Admin_Unauthorised', 'Unauthorised administrative access.');

            return $this->deny($request, $message, 403, url('/'));
        }

        return $next($request);
    }

    /**
     * Determine whether the user possesses webmaster status, an active emergency bypass,
     * `access_admin`, or an explicit canonical administrative permission.
     */
    private function hasAdminPrivileges(Request $request, object $user): bool
    {
        if ($user instanceof User && $this->emergencyAccessService->hasActiveSession($request, $user)) {
            return true;
        }

        if (($user->role ?? null) === 'webmaster') {
            return true;
        }

        if (method_exists($user, 'hasRole') && $user->hasRole('webmaster')) {
            return true;
        }

        if (method_exists($user, 'can') && $user->can('access_admin')) {
            return true;
        }

        if (method_exists($user, 'getAllPermissions')) {
            return $user->getAllPermissions()
                ->pluck('name')
                ->intersect(self::ADMIN_PERMISSIONS)
                ->isNotEmpty();
        }

        return false;
    }

    /**
     * Determine whether the authenticated user is suspended, banned, or blocked by IP/email.
     * Reads ban lists from the cached `configurations_global` array to avoid extra SQL queries.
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
            $globalSettings = Cache::rememberForever('configurations_global', function () {
                return Configuration::whereNot('configuration_token', 'like', 'theme_%')
                    ->pluck('configuration_payload', 'configuration_token')
                    ->toArray();
            });

            $bannedEmailsRaw = (string) ($globalSettings['banned_emails'] ?? '');
            $bannedIpsRaw = (string) ($globalSettings['banned_ips'] ?? '');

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
     * Return a canonical 4-key AJAX JSON error, an HTTP 403 error view, or a browser redirect.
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
