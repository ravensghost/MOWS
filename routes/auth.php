<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AuthModalRedirectController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\MfaController;
use App\Http\Controllers\PasskeyController;
use App\Http\Middleware\CheckBannedIpOrEmail;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication & Account Security Routes
|--------------------------------------------------------------------------
|
| Guest GET routes redirect back to the landing page with a flashed session
| token so the unified authentication modal opens automatically on the
| requested tab (enforcing the permission-gated registration lock on /register).
|
*/

Route::middleware('guest')->group(function (): void {
    Route::get('login', [AuthModalRedirectController::class, 'login'])
        ->name('login');

    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    Route::get('forgot-password', [AuthModalRedirectController::class, 'forgotPassword'])
        ->name('password.request');

    Route::post('register', [RegisteredUserController::class, 'store'])
        ->middleware([CheckBannedIpOrEmail::class, 'throttle:auth-register-reset', 'antibot']);

    Route::post('login', [AuthController::class, 'authenticate'])
        ->middleware([CheckBannedIpOrEmail::class, 'throttle:auth-login']);

    // WebAuthn Passkey Sign-In (Pure-PHP lbuchs/webauthn)
    Route::post('login/passkey/options', [PasskeyController::class, 'loginOptions'])
        ->middleware([CheckBannedIpOrEmail::class, 'throttle:auth-login'])
        ->name('login.passkey.options');

    Route::post('login/passkey/verify', [PasskeyController::class, 'loginVerify'])
        ->middleware([CheckBannedIpOrEmail::class, 'throttle:auth-login'])
        ->name('login.passkey.verify');

    // TOTP / Backup Code Challenge Verification (RFC 6238)
    Route::post('login/mfa/verify', [MfaController::class, 'verifyChallenge'])
        ->middleware([CheckBannedIpOrEmail::class, 'throttle:auth-login'])
        ->name('login.mfa.verify');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware([CheckBannedIpOrEmail::class, 'throttle:auth-register-reset', 'antibot'])
        ->name('password.email');

    Route::post('forgot-password/discord', [PasswordResetLinkController::class, 'requestDiscordRecovery'])
        ->middleware([CheckBannedIpOrEmail::class, 'throttle:auth-register-reset', 'antibot'])
        ->name('password.discord_request');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:auth-register-reset')
        ->name('password.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('verify-email', [EmailVerificationPromptController::class, '__invoke'])
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:auth-register-reset')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])
        ->name('password.update');

    Route::post('emergency-session/end', [AuthController::class, 'endEmergencySession'])
        ->name('auth.emergency.end');

    Route::post('logout', [AuthController::class, 'logout'])
        ->name('logout');
});
