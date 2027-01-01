<?php

declare(strict_types=1);

use App\Exceptions\DomainHttpException;
use App\Http\Middleware\ApplySemanticLocale;
use App\Http\Middleware\EnforceRouteAliasPolicy;
use App\Http\Middleware\EnsureAdminAccess;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureMfaEnrolled;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureSystemInstalled;
use App\Http\Middleware\RewriteAliasedRoute;
use App\Http\Middleware\RunPackMiddleware;
use App\Http\Middleware\SyncAdminDiagnosticsCookie;
use App\Http\Middleware\TrackBookHits;
use App\Http\Middleware\VerifySignedPayload;
use App\Services\ErrorDiagnosticsService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RewriteAliasedRoute::class);

        $middleware->prependToPriorityList(
            AuthenticatesRequests::class,
            EnforceRouteAliasPolicy::class
        );

        $middleware->encryptCookies(except: [
            ErrorDiagnosticsService::COOKIE_NAME,
        ]);

        $middleware->web(append: [
            EnsureSystemInstalled::class,
            EnforceRouteAliasPolicy::class,
            ApplySemanticLocale::class,
            TrackBookHits::class,
            EnsurePasswordChanged::class,
            EnsureMfaEnrolled::class,
            SyncAdminDiagnosticsCookie::class,
            RunPackMiddleware::class,
        ]);

        $middleware->alias([
            'admin.access' => EnsureAdminAccess::class,
            'feature' => EnsureFeatureEnabled::class,
            'mfa.enrolled' => EnsureMfaEnrolled::class,
            'signed.payload' => VerifySignedPayload::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($e instanceof HttpResponseException) {
                return $e->getResponse();
            }

            if ($e instanceof DomainHttpException) {
                return $e->render($request);
            }

            $isAjax = $request->expectsJson() || $request->ajax();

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

            return null;
        });
    })
    ->create();
