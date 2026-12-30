<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\PackBridgeService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Symfony\Component\HttpFoundation\Response;

/**
 * Single Blank Core web-group pass-through middleware executing any middleware
 * registered by Track 2/3/4 packages via PackBridgeService::registerWebMiddleware(),
 * avoiding any edits to Core's bootstrap/app.php under Laravel 13.
 */
class RunPackMiddleware
{
    public function __construct(
        protected PackBridgeService $packBridge
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $pipes = $this->packBridge->webMiddleware();

        if ($pipes === []) {
            return $next($request);
        }

        /** @var Response $response */
        $response = app(Pipeline::class)
            ->send($request)
            ->through($pipes)
            ->then(static fn (Request $passable): Response => $next($passable));

        return $response;
    }
}
