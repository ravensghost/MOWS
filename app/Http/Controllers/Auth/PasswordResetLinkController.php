<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Handles password reset link requests with generic responses to prevent
 * account enumeration.
 */
class PasswordResetLinkController extends Controller
{
    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Dispatch the reset email when a matching account exists without
        // revealing account existence in the HTTP response.
        Password::sendResetLink($request->only('email'));

        $genericMessage = lexicon(
            'msg_auth_ResetLinkGenericSuccess',
            'If an account exists for that email address, a password reset link has been sent.'
        );

        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonSuccess($genericMessage);
        }

        return back()->with('status', $genericMessage);
    }
}