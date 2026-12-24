<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(UpdatePasswordRequest $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();

        $user->update([
            'password' => Hash::make((string) $request->validated('password')),
        ]);

        if (method_exists($user, 'clearForcePasswordChange') && $user->requiresPasswordChange()) {
            $user->clearForcePasswordChange();
        }

        if ($request->expectsJson()) {
            return $this->jsonSuccess(
                lexicon('msg_auth_PasswordUpdated', 'Your password has been updated successfully.')
            );
        }

        return back()->with('status', 'password-updated');
    }
}
