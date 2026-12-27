<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\ConfigurationService;
use App\Services\ErrorDiagnosticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Handles opt-in, rate-limited browser JavaScript error reports for the
 * Command Centre Error Log Viewer (route:cache safe).
 */
class ClientDiagnosticsController extends Controller
{
    public function store(
        Request $request,
        ConfigurationService $configurationService,
        ErrorDiagnosticsService $diagnostics
    ): JsonResponse {
        if (! $configurationService->isEnabled('client_error_reporting_enabled')) {
            return $this->jsonSuccess('Client error reporting is disabled.');
        }

        $validated = $request->validate([
            'message' => 'required|string|max:500',
            'source' => 'nullable|string|max:255',
            'line' => 'nullable|integer|min:0',
            'column' => 'nullable|integer|min:0',
        ]);

        $errorId = $diagnostics->generateErrorId();

        Log::warning("[{$errorId}] Client JS Error: ".$diagnostics->redactSecrets($validated['message']), [
            'error_id' => $errorId,
            'source' => $validated['source'] ?? null,
            'line' => $validated['line'] ?? 0,
            'column' => $validated['column'] ?? 0,
            'ip' => $request->ip(),
        ]);

        return $this->jsonSuccess('Client error logged.', ['error_id' => $errorId]);
    }
}
