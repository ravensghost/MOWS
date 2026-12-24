<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Http\Request;
use Spatie\Honeypot\SpamResponder\SpamResponder;
use Symfony\Component\HttpFoundation\Response;

/**
 * Custom Spatie Honeypot responder returning MOWS's canonical 4-key AJAX
 * JSON error envelope (422) or a standard redirect back with errors.
 */
class AntiBotSpamResponder implements SpamResponder
{
    public function respond(Request $request, Closure $next): Response
    {
        $honeypotField = (string) config('honeypot.name_field_name', 'antibot_website');
        $honeypotFilled = trim((string) $request->input($honeypotField, '')) !== '';

        $message = $honeypotFilled
            ? lexicon('msg_Security_AntiBotFailed', 'Your submission could not be verified. Please try again.')
            : lexicon('msg_Security_AntiBotTooFast', 'Form submitted too quickly. Please wait a moment and try again.');

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'error',
                'message' => $message,
                'data' => [
                    'errors' => [
                        'antibot' => [$message],
                    ],
                ],
                'redirect' => null,
            ], 422);
        }

        return back()
            ->withErrors(['antibot' => $message])
            ->withInput($request->except(['password', 'password_confirmation']));
    }
}
