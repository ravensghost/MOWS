<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\UserAttribute;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Manages zero-SSH Break-Glass Webmaster recovery via a single-use,
 * database-only `user_attributes` flag and a 30-minute session-only bypass.
 */
class EmergencyAccessService
{
    public const ATTRIBUTE_KEY = 'emergency_webmaster_bypass';

    public const SESSION_USER_ID_KEY = 'emergency_webmaster_user_id';

    public const SESSION_EXPIRES_AT_KEY = 'emergency_webmaster_expires_at';

    public const SESSION_TTL_MINUTES = 30;

    public function __construct(
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Determine whether Demo Mode is active (break-glass bypass is always disabled in Demo Mode).
     */
    public function isDemoMode(): bool
    {
        $configured = config('app.demo_mode');

        if ($configured !== null) {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return filter_var(env('APP_DEMO_MODE', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Atomically check and claim a pending break-glass bypass flag on valid login.
     *
     * Resets `emergency_webmaster_bypass` to '0' immediately, grants a 30-minute
     * session-only Webmaster bypass, logs to `audit_logs`, and dispatches an
     * optional Discord / email security alert.
     */
    public function attemptClaimOnLogin(Request $request, User $user): bool
    {
        if ($this->isDemoMode()) {
            return false;
        }

        // Atomic single-statement claim prevents double-claim race conditions
        $affected = UserAttribute::query()
            ->where('user_id', $user->id)
            ->where('attribute_key', self::ATTRIBUTE_KEY)
            ->where('attribute_value', '1')
            ->update([
                'attribute_value' => '0',
                'updated_at' => now(),
            ]);

        if ($affected < 1) {
            return false;
        }

        // Refresh eager-loaded attributes so in-memory state reflects '0'
        if ($user->relationLoaded('attributes')) {
            $user->load('attributes');
        }

        $expiresAt = now()->addMinutes(self::SESSION_TTL_MINUTES);

        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_USER_ID_KEY, (int) $user->id);
            $request->session()->put(self::SESSION_EXPIRES_AT_KEY, $expiresAt->timestamp);
        }

        $this->recordClaimAudit($user, $request);
        $this->dispatchSecurityAlerts($user, $request, $expiresAt->toIso8601String());

        return true;
    }

    /**
     * Verify whether the current session holds an active, unexpired emergency Webmaster bypass.
     */
    public function hasActiveSession(?Request $request = null, ?User $user = null): bool
    {
        if ($this->isDemoMode()) {
            return false;
        }

        $resolvedUser = $user ?? Auth::user();
        if (! $resolvedUser instanceof User) {
            return false;
        }

        $session = $this->resolveSession($request);
        if ($session === null) {
            return false;
        }

        $sessionUserId = (int) $session->get(self::SESSION_USER_ID_KEY, 0);
        $expiresAt = (int) $session->get(self::SESSION_EXPIRES_AT_KEY, 0);

        if ($sessionUserId <= 0 || $expiresAt <= 0) {
            return false;
        }

        if ($sessionUserId !== (int) $resolvedUser->id || $expiresAt <= now()->timestamp) {
            $this->clearSession($request);

            return false;
        }

        return true;
    }

    /**
     * Return the remaining whole minutes for an active emergency session (minimum 1 while active).
     */
    public function remainingMinutes(?Request $request = null): int
    {
        $session = $this->resolveSession($request);
        if ($session === null) {
            return 0;
        }

        $expiresAt = (int) $session->get(self::SESSION_EXPIRES_AT_KEY, 0);
        $secondsLeft = $expiresAt - now()->timestamp;

        if ($secondsLeft <= 0) {
            return 0;
        }

        return max(1, (int) ceil($secondsLeft / 60));
    }

    /**
     * Immediately terminate any active emergency Webmaster bypass stored in the session.
     */
    public function clearSession(?Request $request = null): void
    {
        $session = $this->resolveSession($request);
        if ($session === null) {
            return;
        }

        $session->forget([
            self::SESSION_USER_ID_KEY,
            self::SESSION_EXPIRES_AT_KEY,
        ]);
    }

    /**
     * Resolve the active Laravel session store safely (handles console / stateless contexts).
     */
    protected function resolveSession(?Request $request = null): ?Session
    {
        if ($request !== null && $request->hasSession()) {
            return $request->session();
        }

        if (app()->bound('request')) {
            $currentRequest = request();
            if ($currentRequest instanceof Request && $currentRequest->hasSession()) {
                return $currentRequest->session();
            }
        }

        return null;
    }

    /**
     * Record the break-glass claim in the immutable administrative audit trail.
     */
    protected function recordClaimAudit(User $user, Request $request): void
    {
        try {
            $this->auditLogService->record(
                $user,
                'webmaster.emergency_bypass_claimed',
                $user,
                [
                    'email' => $user->email,
                    'ttl_minutes' => self::SESSION_TTL_MINUTES,
                    'user_agent' => mb_substr((string) $request->userAgent(), 0, 180),
                ],
                $request->ip()
            );
        } catch (Throwable) {
            // Never block emergency Webmaster recovery if audit logging fails
        }
    }

    /**
     * Dispatch optional Discord and email alerts when break-glass access is claimed.
     */
    protected function dispatchSecurityAlerts(User $user, Request $request, string $expiresAtIso): void
    {
        $ip = (string) ($request->ip() ?? 'unknown');
        $subject = 'Security Alert: Emergency Webmaster Bypass Claimed';
        $body = sprintf(
            'Break-glass Webmaster access was claimed by %s (%s) from IP %s. The temporary session expires at %s.',
            $user->name,
            $user->email,
            $ip,
            $expiresAtIso
        );

        try {
            MultiChannelNotificationService::sendDiscord(
                'alerts',
                "**[SECURITY ALERT]** {$body}"
            );
        } catch (Throwable) {
            // Non-blocking alert
        }

        try {
            if (! empty($user->email)) {
                MultiChannelNotificationService::sendEmail(
                    $user->email,
                    $subject,
                    'emails.notification',
                    [
                        'title' => $subject,
                        'body' => $body,
                        'actionUrl' => url('/admin/users'),
                        'actionText' => 'Open User Management',
                    ]
                );
            }
        } catch (Throwable) {
            // Non-blocking alert
        }
    }
}
