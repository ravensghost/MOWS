<?php

declare(strict_types=1);

use App\Http\Middleware\ApplySemanticLocale;
use App\Http\Middleware\EnsureAdminAccess;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureSystemInstalled;
use App\Http\Middleware\TrackBookHits;
use App\Services\ErrorDiagnosticsService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Http\Exceptions\HttpResponseException;
use App\Http\Middleware\SyncAdminDiagnosticsCookie;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: [
            ErrorDiagnosticsService::COOKIE_NAME,
        ]);

        $middleware->web(append: [
            EnsureSystemInstalled::class,
            ApplySemanticLocale::class,
            TrackBookHits::class,
            EnsurePasswordChanged::class,
            SyncAdminDiagnosticsCookie::class,
        ]);
        
        $middleware->alias([
            'admin.access' => EnsureAdminAccess::class,
        ]);
    })
    ->withMiddleware(function (Middleware $middleware): void {
    $middleware->trustProxies(at: [
        '127.0.0.1',
        '192.168.1.200',
    ]);
})
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Throwable $e, Request $request) {
            // 0. Pass pre-built HttpResponseException responses (e.g. custom 429 RateLimiter JSON) straight through
            if ($e instanceof HttpResponseException) {
                return $e->getResponse();
            }

            $isAjax = $request->expectsJson() || $request->ajax();

            // 1. Standardise ValidationException (422) onto the 4-key AJAX contract
            //    (retaining top-level `errors` for Laravel's assertJsonValidationErrors compatibility)
            if ($e instanceof ValidationException && $isAjax) {
                $errors = $e->errors();
                $firstMessage = collect($errors)->flatten()->first()
                    ?: 'The given data was invalid.';

                return response()->json([
                    'status' => 'error',
                    'message' => (string) $firstMessage,
                    'data' => ['errors' => $errors],
                    'errors' => $errors,
                    'redirect' => null,
                ], $e->status);
            }

            // 2. Standardise AuthenticationException (401) onto the 4-key AJAX contract
            if ($e instanceof AuthenticationException && $isAjax) {
                return response()->json([
                    'status' => 'error',
                    'message' => function_exists('lexicon')
                        ? lexicon('msg_common_Error401Message', 'Your session has expired or you are not signed in.')
                        : 'Your session has expired or you are not signed in.',
                    'data' => null,
                    'redirect' => url('/login'),
                ], 401);
            }

            $statusCode = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
            $diagnostics = app(ErrorDiagnosticsService::class);
            $diagnosticPayload = null;

            if ($statusCode >= 500) {
                $diagnosticPayload = $diagnostics->captureException($e, $request, $statusCode);
                $request->attributes->set('error_diagnostic', $diagnosticPayload);
            }

            // 3. Standardise all other AJAX / JSON HTTP and server exceptions onto the 4-key contract
            if ($isAjax) {
                $defaultMessages = [
                    401 => 'Unauthorised. Please sign in to continue.',
                    403 => 'You do not have permission to perform this action.',
                    404 => 'The requested resource could not be found.',
                    419 => 'Your session token has expired. Please refresh the page and try again.',
                    429 => 'Too many requests. Please wait a moment before trying again.',
                    500 => 'An unexpected server error occurred. Please quote the Error Reference ID when contacting staff.',
                    503 => 'The site is temporarily unavailable for maintenance. Please try again shortly.',
                ];

                $rawMessage = $e instanceof HttpExceptionInterface ? trim($e->getMessage()) : '';
                $message = ($statusCode < 500 && $rawMessage !== '')
                    ? $rawMessage
                    : ($defaultMessages[$statusCode] ?? $defaultMessages[500]);

                return response()->json([
                    'status' => 'error',
                    'message' => $message,
                    'data' => $diagnosticPayload ? ['error_id' => $diagnosticPayload['error_id']] : null,
                    'redirect' => $statusCode === 401 ? url('/login') : null,
                ], $statusCode);
            }

            // Let Laravel render our custom resources/views/errors/{code}.blade.php views for HTML requests
            return null;
        });
    })
    ->create();