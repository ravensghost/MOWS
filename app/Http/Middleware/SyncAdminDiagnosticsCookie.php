<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\ErrorDiagnosticsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the HMAC-SHA256 signed `admin_diag` cookie aligned with the current
 * user's live administrative clearance so role promotions or demotions take
 * effect on the affected user's very next request.
 */
class SyncAdminDiagnosticsCookie
{
    public function __construct(
        protected ErrorDiagnosticsService $errorDiagnosticsService
    ) {}

    /**
     * Synchronise the `admin_diag` cookie state before completing the response.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $hasCookie = $request->cookies->has(ErrorDiagnosticsService::COOKIE_NAME);
        $hasValidCookie = $hasCookie && $this->errorDiagnosticsService->hasValidAdminDiagCookie($request);

        if ($user instanceof User && $this->errorDiagnosticsService->isUserEligibleForDiagnostics($user, $request)) {
            if (! $hasValidCookie) {
                $this->errorDiagnosticsService->syncCookieForUser($user, $request);
            }
        } elseif ($hasCookie) {
            $this->errorDiagnosticsService->clearCookie();
        }

        return $next($request);
    }
}
