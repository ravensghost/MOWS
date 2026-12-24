<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces timed Temporary Mute (Read-Only Suspension) on member write and
 * submission endpoints while allowing read-only browsing to continue.
 */
class EnsureNotMuted
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isMuted()) {
            return $next($request);
        }

        $mutedUntil = $user->mutedUntil();
        $formattedUntil = $mutedUntil?->format('d M Y H:i') ?? '';
        $reason = $user->muteReason();

        $message = $formattedUntil !== ''
            ? lexicon(
                'msg_Moderation_AccountMutedUntil',
                "Your account is temporarily muted (read-only) until {$formattedUntil}."
            )
            : lexicon(
                'msg_Moderation_AccountMuted',
                'Your account is currently muted (read-only) and cannot submit content.'
            );

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'error',
                'message' => $message,
                'data' => [
                    'muted_until' => $mutedUntil?->toIso8601String(),
                    'mute_reason' => $reason,
                ],
                'redirect' => null,
            ], 403);
        }

        return back()->with('error', $message);
    }
}
