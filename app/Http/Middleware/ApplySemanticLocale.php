<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the resolved semantic Lexicon locale to the Laravel application container
 * on every incoming HTTP request.
 */
class ApplySemanticLocale
{
    /**
     * Handle an incoming request and apply the resolved semantic lexicon locale.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (function_exists('resolve_lexicon_locale')) {
            app()->setLocale(resolve_lexicon_locale());
        }

        return $next($request);
    }
}
