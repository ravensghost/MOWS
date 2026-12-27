<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/**
 * Redirects guest GET auth routes to the landing page with the matching
 * authentication modal tab flashed to the session (route:cache safe).
 */
class AuthModalRedirectController extends Controller
{
    public function login(): RedirectResponse
    {
        return redirect('/')->with('open_auth_modal', 'login');
    }

    public function forgotPassword(): RedirectResponse
    {
        return redirect('/')->with('open_auth_modal', 'forgot');
    }
}
