<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Configuration;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Handles new member registration with permission-gated registration lock
 * enforcement, zero-retention age-gate validation, and automatic Spatie
 * 'user' role assignment.
 */
class RegisteredUserController extends Controller
{
    /**
     * Handle GET /register, enforcing the registration lock before opening the auth modal.
     */
    public function create(Request $request): RedirectResponse|JsonResponse
    {
        if ($this->isRegistrationLocked()) {
            $lockedMessage = $this->registrationLockedMessage();

            if ($request->expectsJson() || $request->ajax()) {
                return $this->jsonError($lockedMessage, 403);
            }

            return redirect('/')->with('error', $lockedMessage);
        }

        return redirect('/')->with('open_auth_modal', 'register');
    }

    /**
     * Handle an incoming registration request with registration-lock and
     * zero-retention age-gate enforcement.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        if ($this->isRegistrationLocked()) {
            $lockedMessage = $this->registrationLockedMessage();

            if ($request->expectsJson() || $request->ajax()) {
                return $this->jsonError($lockedMessage, 403);
            }

            return redirect('/')->with('error', $lockedMessage);
        }

        $minimumAge = max(13, (int) (Configuration::where('configuration_token', 'minimum_joining_age')
            ->value('configuration_payload') ?? 13));

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'age_confirmed' => ['required', 'accepted'],
            'terms_accepted' => ['required', 'accepted'],
        ], [
            'age_confirmed.accepted' => lexicon(
                'msg_Auth_AgeGateRequired',
                "You must confirm that you are at least {$minimumAge} years old to register."
            ),
            'terms_accepted.accepted' => lexicon(
                'msg_Auth_TermsRequired',
                'You must accept the Terms of Service and Privacy Policy to register.'
            ),
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        // Automatically assign the baseline Spatie 'user' role on registration
        $userRole = Role::firstOrCreate([
            'name' => 'user',
            'guard_name' => 'web',
        ]);
        $user->assignRole($userRole);

        if (method_exists($user, 'setAttr')) {
            $now = now()->toDateTimeString();
            $user->setAttr('last_login_at', $now);
            $user->setAttr('age_confirmed_at', $now);
            $user->setAttr('terms_accepted_at', $now);
            $user->setAttr('minimum_joining_age_at_signup', (string) $minimumAge);
        }

        event(new Registered($user));

        Auth::login($user);

        $redirectUrl = route('dashboard', absolute: false);

        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonSuccess(
                lexicon('msg_auth_AccountCreated', 'Account created successfully.'),
                $user,
                $redirectUrl
            );
        }

        return redirect($redirectUrl);
    }

    /**
     * Determine whether public account registration is currently locked.
     */
    protected function isRegistrationLocked(): bool
    {
        $raw = (string) (Configuration::where('configuration_token', 'registration_locked')
            ->value('configuration_payload') ?? '0');

        return in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'enabled', 'on'], true);
    }

    /**
     * Return the localised error message shown when public registration is locked.
     */
    protected function registrationLockedMessage(): string
    {
        return lexicon(
            'msg_Auth_RegistrationLocked',
            'Public account registration is currently closed.'
        );
    }
}