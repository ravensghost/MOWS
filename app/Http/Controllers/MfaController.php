<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MfaPasswordConfirmRequest;
use App\Http\Requests\TotpVerifyCodeRequest;
use App\Models\User;
use App\Services\EmergencyAccessService;
use App\Services\ErrorDiagnosticsService;
use App\Services\TotpMfaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Handles AJAX TOTP Multi-Factor Authentication enrolment, backup code
 * regeneration, disablement, and post-password login challenge verification
 * using the canonical 4-key JSON contract.
 */
class MfaController extends Controller
{
    public function __construct(
        protected TotpMfaService $totpMfaService,
        protected EmergencyAccessService $emergencyAccessService,
        protected ErrorDiagnosticsService $errorDiagnosticsService
    ) {}

    /**
     * Begin TOTP authenticator setup and return the manual secret, `otpauth://` URI,
     * and inline SVG QR code.
     */
    public function setup(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $this->jsonError(
                lexicon('msg_common_Error401Message', 'Your session has expired or you are not signed in.'),
                401,
                null,
                url('/login')
            );
        }

        try {
            $payload = $this->totpMfaService->beginEnrolment($user);
        } catch (RuntimeException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }

        return $this->jsonSuccess(
            lexicon('msg_Security_TotpSetupReady', 'Scan the QR code with your authenticator app and enter a 6-digit code to confirm.'),
            $payload
        );
    }

    /**
     * Confirm TOTP enrolment with a valid 6-digit code and return 8 one-time backup codes.
     */
    public function confirm(TotpVerifyCodeRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $this->jsonError(
                lexicon('msg_common_Error401Message', 'Your session has expired or you are not signed in.'),
                401,
                null,
                url('/login')
            );
        }

        try {
            $backupCodes = $this->totpMfaService->confirmEnrolment(
                $user,
                (string) $request->validated('code'),
                $request->ip()
            );
        } catch (RuntimeException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }

        return $this->jsonSuccess(
            lexicon('msg_Security_TotpEnabled', 'Authenticator app MFA is now active. Save your one-time backup codes in a safe place.'),
            [
                'totp_enabled' => true,
                'backup_codes' => $backupCodes,
                'remaining_backup_codes' => count($backupCodes),
            ]
        );
    }

    /**
     * Regenerate 8 fresh single-use backup codes after current password confirmation.
     */
    public function regenerateBackupCodes(MfaPasswordConfirmRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $this->jsonError(
                lexicon('msg_common_Error401Message', 'Your session has expired or you are not signed in.'),
                401,
                null,
                url('/login')
            );
        }

        try {
            $backupCodes = $this->totpMfaService->regenerateBackupCodes($user, $request->ip());
        } catch (RuntimeException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }

        return $this->jsonSuccess(
            lexicon('msg_Security_BackupCodesRegenerated', 'New backup codes generated. Previous backup codes are no longer valid.'),
            [
                'backup_codes' => $backupCodes,
                'remaining_backup_codes' => count($backupCodes),
            ]
        );
    }

    /**
     * Disable TOTP MFA and wipe all stored secrets and backup codes after password confirmation.
     */
    public function destroy(MfaPasswordConfirmRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $this->jsonError(
                lexicon('msg_common_Error401Message', 'Your session has expired or you are not signed in.'),
                401,
                null,
                url('/login')
            );
        }

        $this->totpMfaService->disable($user, $request->ip());

        return $this->jsonSuccess(
            lexicon('msg_Security_TotpDisabledSuccess', 'Authenticator app MFA has been disabled on your account.'),
            [
                'totp_enabled' => false,
                'remaining_backup_codes' => 0,
            ]
        );
    }

    /**
     * Verify a pending post-password TOTP or single-use backup code challenge
     * and complete member login.
     */
    public function verifyChallenge(TotpVerifyCodeRequest $request): JsonResponse
    {
        $challenge = $this->totpMfaService->resolvePendingLoginChallenge($request);

        if ($challenge === null) {
            return $this->jsonError(
                lexicon('msg_Security_MfaChallengeExpired', 'Your verification session has expired. Please sign in again.'),
                422
            );
        }

        $user = $challenge['user'];
        $remember = $challenge['remember'];

        $result = $this->totpMfaService->verifyCodeOrBackup(
            $user,
            (string) $request->validated('code'),
            $request->ip()
        );

        if (! $result['verified']) {
            return $this->jsonError(
                lexicon('msg_Security_TotpInvalidCode', 'The verification code is invalid or has expired. Please try again.'),
                422
            );
        }

        $this->totpMfaService->clearLoginChallenge($request);

        Auth::login($user, $remember);
        $request->session()->regenerate();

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
                : ($result['method'] === 'backup_code'
                    ? lexicon('msg_auth_MfaBackupLoginSuccess', 'Authenticated with a backup code.')
                    : lexicon('msg_auth_LoginSuccess', 'Authenticated successfully.')));

        return $this->jsonSuccess($successMessage, [
            'user' => $user,
            'mfa_method' => $result['method'],
            'remaining_backup_codes' => $result['remaining_backup_codes'],
        ], $intendedUrl);
    }
}
