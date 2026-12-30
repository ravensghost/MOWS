<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PasskeyLoginVerifyRequest;
use App\Http\Requests\PasskeyRegisterRequest;
use App\Models\User;
use App\Models\UserPasskey;
use App\Services\EmergencyAccessService;
use App\Services\ErrorDiagnosticsService;
use App\Services\PasskeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Handles AJAX WebAuthn passkey registration, removal, and passwordless sign-in
 * using the canonical 4-key JSON contract.
 */
class PasskeyController extends Controller
{
    public function __construct(
        protected PasskeyService $passkeyService,
        protected EmergencyAccessService $emergencyAccessService,
        protected ErrorDiagnosticsService $errorDiagnosticsService
    ) {}

    /**
     * Issue WebAuthn `navigator.credentials.create()` options for the authenticated member.
     */
    public function registerOptions(Request $request): JsonResponse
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
            $options = $this->passkeyService->beginRegistration($user, $request);
        } catch (RuntimeException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }

        return $this->jsonSuccess(
            lexicon('msg_Security_PasskeyChallengeReady', 'Passkey registration challenge ready.'),
            $options
        );
    }

    /**
     * Verify a browser WebAuthn attestation response and store the new passkey.
     */
    public function registerVerify(PasskeyRegisterRequest $request): JsonResponse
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
            $passkey = $this->passkeyService->completeRegistration($user, $request, $request->validated());
        } catch (RuntimeException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }

        return $this->jsonSuccess(
            lexicon('msg_Security_PasskeyRegistered', 'Passkey registered successfully.'),
            ['passkey' => $passkey->toSummaryArray()]
        );
    }

    /**
     * Remove a registered passkey owned by the authenticated member.
     */
    public function destroy(Request $request, UserPasskey $passkey): JsonResponse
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

        if ((int) $passkey->user_id !== (int) $user->id) {
            return $this->jsonError(
                lexicon('msg_Security_PasskeyUnauthorised', 'You do not have permission to remove this passkey.'),
                403
            );
        }

        try {
            $this->passkeyService->deletePasskey($user, $passkey, $request->ip());
        } catch (RuntimeException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }

        return $this->jsonSuccess(
            lexicon('msg_Security_PasskeyDeleted', 'Passkey removed from your account.'),
            ['deleted_id' => (int) $passkey->id]
        );
    }

    /**
     * Issue WebAuthn `navigator.credentials.get()` options for passwordless sign-in.
     */
    public function loginOptions(Request $request): JsonResponse
    {
        $email = is_string($request->input('email')) ? trim($request->input('email')) : null;

        try {
            $options = $this->passkeyService->beginLogin($request, $email);
        } catch (RuntimeException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }

        return $this->jsonSuccess(
            lexicon('msg_Security_PasskeyLoginReady', 'Passkey sign-in challenge ready.'),
            $options
        );
    }

    /**
     * Verify a browser WebAuthn assertion response and authenticate the member session.
     */
    public function loginVerify(PasskeyLoginVerifyRequest $request): JsonResponse
    {
        try {
            $user = $this->passkeyService->verifyLogin($request, $request->validated());
        } catch (RuntimeException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }

        $accountStatus = strtolower(trim((string) ($user->getAttr('account_status') ?? '')));
        $isRestricted = in_array($accountStatus, ['suspended', 'banned', 'inactive', 'locked'], true)
            || filter_var($user->getAttr('is_banned', false), FILTER_VALIDATE_BOOLEAN)
            || filter_var($user->getAttr('is_suspended', false), FILTER_VALIDATE_BOOLEAN);

        if ($isRestricted) {
            return $this->jsonError(
                lexicon('msg_Admin_AccountRestricted', 'Your account is currently suspended or restricted.'),
                403
            );
        }

        Auth::login($user, $request->boolean('remember'));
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
                : lexicon('msg_auth_PasskeyLoginSuccess', 'Signed in with your passkey.'));

        return $this->jsonSuccess($successMessage, $user, $intendedUrl);
    }
}
